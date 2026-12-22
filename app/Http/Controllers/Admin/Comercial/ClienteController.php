<?php

namespace App\Http\Controllers\Admin\Comercial;

use App\Actions\Comercial\GestionarClientes;
use App\Enums\DireccionPago;
use App\Enums\EstadoPago;
use App\Enums\NaturalezaDocumento;
use App\Enums\TipoPago;
use App\Enums\TipoPersona;
use App\Http\Controllers\Admin\Finanzas\Concerns\PresentaRegistros;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Comercial\GuardarClienteRequest;
use App\Models\Cliente;
use App\Models\DocumentoSaldo;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\User;
use App\Support\Formato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ClienteController extends Controller
{
    use PresentaRegistros;

    public function __construct(private readonly GestionarClientes $clientes) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Cliente::class);
        $filtros = $request->validate(['buscar' => ['nullable', 'string', 'max:80']]);

        $clientes = Cliente::query()
            ->withCount('pedidos')
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $buscar) => $q->where(fn (Builder $q) => $q
                ->where('nombre', 'like', "%{$buscar}%")
                ->orWhere('correo', 'like', "%{$buscar}%")
                ->orWhere('telefono', 'like', "%{$buscar}%")
                ->orWhere('rfc', 'like', '%'.mb_strtoupper($buscar).'%')))
            ->orderBy('nombre')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Cliente $c): array => [
                'id' => $c->id,
                'nombre' => $c->nombre,
                'correo' => $c->correo,
                'telefono' => $c->telefono,
                'tipo_persona' => $c->tipo_persona->etiqueta(),
                'con_cuenta' => $c->usuario_id !== null,
                'pedidos' => (int) $c->getAttribute('pedidos_count'),
                'activo' => $c->activo,
            ]);

        return Inertia::render('admin/comercial/clientes/Index', [
            'clientes' => $clientes,
            'filtros' => ['buscar' => $filtros['buscar'] ?? ''],
            'puedeCrear' => $request->user()?->can('create', Cliente::class) ?? false,
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Cliente::class);

        return Inertia::render('admin/comercial/clientes/Formulario', ['cliente' => null, 'tiposPersona' => TipoPersona::opciones()]);
    }

    public function store(GuardarClienteRequest $request): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $cliente = $this->clientes->crear($request->datos(), $usuario);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Cliente {$cliente->nombre} registrado."]);

        return to_route('admin.comercial.clientes.show', $cliente);
    }

    public function show(Request $request, Cliente $cliente): Response
    {
        Gate::authorize('view', $cliente);

        $documentos = DocumentoSaldo::query()
            ->with('categoria:id,nombre')
            ->where('naturaleza', NaturalezaDocumento::PorCobrar)
            ->where('contraparte_type', $cliente->getMorphClass())
            ->where('contraparte_id', $cliente->id)
            ->where('saldo_centavos', '!=', 0)
            ->orderBy('fecha_documento')
            ->get();

        $anticipos = (int) Pago::query()
            ->where('tipo', TipoPago::CobroCliente)
            ->where('direccion', DireccionPago::Entrada)
            ->where('estado', EstadoPago::Registrado)
            ->where(fn (Builder $q) => $q->whereIn('pedido_id', Pedido::query()->select('id')->where('cliente_id', $cliente->id))
                ->orWhere(fn (Builder $q) => $q->where('contraparte_type', $cliente->getMorphClass())->where('contraparte_id', $cliente->id)))
            ->sum('saldo_no_aplicado_centavos');

        return Inertia::render('admin/comercial/clientes/Detalle', [
            'cliente' => [
                ...$cliente->only(['id', 'nombre', 'correo', 'telefono', 'rfc', 'razon_social', 'regimen_fiscal', 'codigo_postal_fiscal', 'uso_cfdi', 'notas', 'activo']),
                'tipo_persona' => $cliente->tipo_persona->etiqueta(),
                'con_cuenta' => $cliente->usuario_id !== null,
                'registrado' => Formato::fechaHora($cliente->created_at),
            ],
            'pedidos' => $cliente->pedidos()->orderByDesc('id')->limit(50)->get()->map(fn (Pedido $p): array => [
                'id' => $p->id,
                'folio' => $p->folio,
                'fecha' => Formato::fechaHora($p->created_at),
                'estado_etiqueta' => $p->estado->etiqueta(),
                'estado' => $p->estado->value,
                'estado_pago_etiqueta' => $p->estado_pago->etiqueta(),
                'total_centavos' => $p->total_centavos,
            ]),
            'documentos' => $documentos->map(fn (DocumentoSaldo $d): array => $this->documentoFila($d)),
            'saldos' => [
                'por_cobrar_centavos' => (int) $documentos->sum('saldo_centavos'),
                'anticipos_centavos' => $anticipos,
            ],
            'puedeEditar' => $request->user()?->can('update', $cliente) ?? false,
        ]);
    }

    public function edit(Cliente $cliente): Response
    {
        Gate::authorize('update', $cliente);

        return Inertia::render('admin/comercial/clientes/Formulario', [
            'cliente' => [...$cliente->only(['id', 'nombre', 'correo', 'telefono', 'rfc', 'razon_social', 'regimen_fiscal', 'codigo_postal_fiscal', 'uso_cfdi', 'notas', 'activo']), 'tipo_persona' => $cliente->tipo_persona->value],
            'tiposPersona' => TipoPersona::opciones(),
        ]);
    }

    public function update(GuardarClienteRequest $request, Cliente $cliente): RedirectResponse
    {
        $this->clientes->actualizar($cliente, $request->datos());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cliente actualizado.']);

        return to_route('admin.comercial.clientes.show', $cliente);
    }
}

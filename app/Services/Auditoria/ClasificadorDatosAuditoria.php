<?php

namespace App\Services\Auditoria;

use App\Enums\CategoriaDatoAuditoria;
use App\Models\User;
use App\Support\Permisos\VisibilidadPreciosCompra;
use Illuminate\Support\Str;

/**
 * Clasificador único de datos sensibles de la bitácora de auditoría.
 *
 * Lo usan `RegistradorAuditoria` (al guardar: secretos, datos personales y sueldos se guardan como `[OCULTO]`) y
 * `AuditoriaController` (al mostrar: costos y precios de compra solo con el permiso correspondiente).
 *
 * La clasificación es declarativa: `COLUMNAS` asigna una categoría a cada columna por módulo de auditoría
 * (`*` aplica a todos). Una columna nueva con nombre sensible en un modelo `Auditable` debe declararse aquí o
 * excluirse de la auditoría; `ClasificadorDatosAuditoriaTest` falla si no. Como red de seguridad, las claves no
 * declaradas que contengan un fragmento de secreto se ocultan siempre y las que parezcan costos se restringen.
 */
final class ClasificadorDatosAuditoria
{
    public const string VALOR_RESTRINGIDO = '[Restringido: requiere permiso de costos]';

    /**
     * Declaración por módulo de auditoría y nombre de columna/clave.
     *
     * @var array<string, array<string, CategoriaDatoAuditoria>>
     */
    private const array COLUMNAS = [
        '*' => [
            'password' => CategoriaDatoAuditoria::Secreto,
            'remember_token' => CategoriaDatoAuditoria::Secreto,
            'two_factor_secret' => CategoriaDatoAuditoria::Secreto,
            'two_factor_recovery_codes' => CategoriaDatoAuditoria::Secreto,
            'curp' => CategoriaDatoAuditoria::DatoPersonal,
            'rfc' => CategoriaDatoAuditoria::DatoPersonal,
            'nss' => CategoriaDatoAuditoria::DatoPersonal,
            'fecha_nacimiento' => CategoriaDatoAuditoria::DatoPersonal,
            'domicilio' => CategoriaDatoAuditoria::DatoPersonal,
            'contacto_emergencia_nombre' => CategoriaDatoAuditoria::DatoPersonal,
            'contacto_emergencia_telefono' => CategoriaDatoAuditoria::DatoPersonal,
            'contacto_emergencia_parentesco' => CategoriaDatoAuditoria::DatoPersonal,
            'sueldo_base_centavos' => CategoriaDatoAuditoria::Sueldo,
            'costo_estimado_centavos' => CategoriaDatoAuditoria::Costo,
            'costo_unitario_centavos' => CategoriaDatoAuditoria::Costo,
            'costo_promedio_centavos' => CategoriaDatoAuditoria::Costo,
            'margen_centavos' => CategoriaDatoAuditoria::Costo,
            'margen_porcentaje' => CategoriaDatoAuditoria::Costo,
        ],
        'configuracion' => [
            // RFC de la propia empresa (datos fiscales que se imprimen en comprobantes).
            'rfc' => CategoriaDatoAuditoria::Publico,
        ],
        'catalogo' => [
            // Sobreprecio de venta de una opción de personalización: lo paga el cliente y es público.
            'costo_adicional_centavos' => CategoriaDatoAuditoria::Publico,
        ],
        'tienda' => [
            // Costo de envío cobrado al cliente (envíos y tarifas de envío): precio público, no costo interno.
            'costo_centavos' => CategoriaDatoAuditoria::Publico,
        ],
        'punto_venta' => [
            // Cuenta financiera donde se depositan los cobros con tarjeta; no es un dato de tarjeta.
            'cuenta_tarjeta_id' => CategoriaDatoAuditoria::Publico,
        ],
        'compras' => [
            'subtotal_centavos' => CategoriaDatoAuditoria::PrecioCompra,
            'impuestos_centavos' => CategoriaDatoAuditoria::PrecioCompra,
            'total_centavos' => CategoriaDatoAuditoria::PrecioCompra,
            'precio_unitario_centavos' => CategoriaDatoAuditoria::PrecioCompra,
            'costo_referencia_centavos' => CategoriaDatoAuditoria::PrecioCompra,
        ],
        'maquinaria' => [
            'costo_adquisicion_centavos' => CategoriaDatoAuditoria::Costo,
            'valor_residual_centavos' => CategoriaDatoAuditoria::Costo,
            'costo_operativo_centavos_por_hora' => CategoriaDatoAuditoria::Costo,
            'costo_refacciones_centavos' => CategoriaDatoAuditoria::Costo,
            'costo_servicio_centavos' => CategoriaDatoAuditoria::Costo,
        ],
        'produccion' => [
            // Valor de una tarifa de costeo (mano de obra, energía, indirectos).
            'valor' => CategoriaDatoAuditoria::Costo,
        ],
    ];

    /**
     * Fragmentos de clave que se tratan siempre como secreto aunque no estén declarados.
     *
     * @var list<string>
     */
    private const array FRAGMENTOS_SECRETO = [
        'password', 'contrasena', 'token', 'secret', 'secreto', 'llave', 'private_key',
        'two_factor', 'recovery_code', 'cvv', 'cvc', 'numero_tarjeta', 'card_number', 'api_key',
    ];

    /**
     * Fragmentos que, sin declaración, se restringen como costo al mostrarse.
     *
     * @var list<string>
     */
    private const array FRAGMENTOS_COSTO = ['costo', 'margen', 'utilidad'];

    /**
     * Permisos que dan acceso a costos internos en cualquier módulo.
     *
     * @var list<string>
     */
    private const array PERMISOS_COSTOS = [
        'catalogo.productos.consultar_costos',
        'inventario.costos.consultar',
        'produccion.costos.consultar',
        'comercial.costos.consultar',
    ];

    /**
     * Permisos adicionales que dan acceso a costos dentro de un módulo.
     *
     * @var array<string, list<string>>
     */
    private const array PERMISOS_COSTOS_POR_MODULO = [
        'compras' => [VisibilidadPreciosCompra::PERMISO],
        'maquinaria' => ['maquinaria.maquinas.administrar'],
        'comercial' => ['comercial.margenes.consultar'],
    ];

    /**
     * Categoría declarada explícitamente para la clave (sin heurísticas).
     */
    public function declarada(string $modulo, string $clave): ?CategoriaDatoAuditoria
    {
        $clave = Str::lower($clave);

        return self::COLUMNAS[$modulo][$clave] ?? self::COLUMNAS['*'][$clave] ?? null;
    }

    /**
     * Categoría efectiva: la declarada o, en su defecto, la deducida del nombre (red de seguridad).
     */
    public function clasificar(string $modulo, string $clave): ?CategoriaDatoAuditoria
    {
        $declarada = $this->declarada($modulo, $clave);

        if ($declarada !== null) {
            return $declarada;
        }

        $clave = Str::lower($clave);

        if (Str::contains($clave, self::FRAGMENTOS_SECRETO)) {
            return CategoriaDatoAuditoria::Secreto;
        }

        if (Str::contains($clave, self::FRAGMENTOS_COSTO)) {
            return CategoriaDatoAuditoria::Costo;
        }

        return null;
    }

    /**
     * Sanea valores antes de persistirlos: secretos, datos personales y sueldos nunca se guardan.
     *
     * @param  array<array-key, mixed>  $valores
     * @return array<array-key, mixed>
     */
    public function paraGuardar(array $valores, string $modulo): array
    {
        $saneados = [];

        foreach ($valores as $clave => $valor) {
            $categoria = is_string($clave) ? $this->clasificar($modulo, $clave) : null;

            if ($categoria === CategoriaDatoAuditoria::Secreto) {
                $saneados[$clave] = RegistradorAuditoria::VALOR_OCULTO;
            } elseif ($categoria?->seOcultaAlGuardar()) {
                $saneados[$clave] = $valor === null ? null : RegistradorAuditoria::VALOR_OCULTO;
            } else {
                $saneados[$clave] = is_array($valor) ? $this->paraGuardar($valor, $modulo) : $valor;
            }
        }

        return $saneados;
    }

    /**
     * Prepara valores guardados para mostrarlos a un usuario: restringe costos y precios de compra sin permiso y
     * vuelve a ocultar secretos o datos personales de registros anteriores al clasificador.
     *
     * @param  array<array-key, mixed>  $valores
     * @return array<array-key, mixed>
     */
    public function paraMostrar(array $valores, string $modulo, ?User $usuario): array
    {
        $resultado = [];

        foreach ($valores as $clave => $valor) {
            $categoria = is_string($clave) ? $this->clasificar($modulo, $clave) : null;

            if ($categoria?->seOcultaAlGuardar()) {
                $resultado[$clave] = $valor === null ? null : RegistradorAuditoria::VALOR_OCULTO;
            } elseif ($categoria?->requierePermisoParaVer() && ! $this->puedeVer($usuario, $categoria, $modulo)) {
                $resultado[$clave] = self::VALOR_RESTRINGIDO;
            } else {
                $resultado[$clave] = is_array($valor) ? $this->paraMostrar($valor, $modulo, $usuario) : $valor;
            }
        }

        return $resultado;
    }

    public function puedeVer(?User $usuario, CategoriaDatoAuditoria $categoria, string $modulo): bool
    {
        if ($usuario === null) {
            return false;
        }

        return match ($categoria) {
            CategoriaDatoAuditoria::Publico => true,
            CategoriaDatoAuditoria::Costo => $this->tieneAlguno($usuario, [
                ...self::PERMISOS_COSTOS,
                ...(self::PERMISOS_COSTOS_POR_MODULO[$modulo] ?? []),
            ]),
            CategoriaDatoAuditoria::PrecioCompra => VisibilidadPreciosCompra::preciosOrden($usuario)
                || $usuario->can('inventario.costos.consultar'),
            default => false,
        };
    }

    /**
     * Declaración completa (para documentación y pruebas).
     *
     * @return array<string, array<string, CategoriaDatoAuditoria>>
     */
    public function declaraciones(): array
    {
        return self::COLUMNAS;
    }

    /**
     * @param  list<string>  $permisos
     */
    private function tieneAlguno(User $usuario, array $permisos): bool
    {
        foreach ($permisos as $permiso) {
            if ($usuario->can($permiso)) {
                return true;
            }
        }

        return false;
    }
}

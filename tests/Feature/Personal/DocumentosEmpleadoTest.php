<?php

use App\Actions\Personal\GestionarArchivosPersonal;
use App\Models\DocumentoEmpleado;
use App\Models\Empleado;
use App\Models\RegistroAuditoria;
use App\Models\Rol;
use App\Models\User;
use App\Support\Permisos\CatalogoPermisos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

if (! function_exists('usuarioPersonalCon')) {
    /**
     * @param  list<string>  $permisos
     */
    function usuarioPersonalCon(array $permisos): User
    {
        $nombre = 'prueba_'.Str::lower(Str::random(8));
        Rol::query()->create(['name' => $nombre, 'guard_name' => 'web', 'etiqueta' => $nombre])
            ->syncPermissions([CatalogoPermisos::ACCESO_ERP, ...$permisos]);

        return User::factory()->conRol($nombre)->create();
    }
}

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    $this->gestor = usuarioPersonalCon(['personal.empleados.consultar', 'personal.documentos.consultar', 'personal.documentos.gestionar', 'personal.empleados.editar']);
    $this->empleado = Empleado::factory()->create();
});

function subirDocumento(object $prueba, Empleado $empleado, UploadedFile $archivo): TestResponse
{
    return $prueba->actingAs($prueba->gestor)->post(route('admin.personal.empleados.documentos.store', $empleado), [
        'archivo' => $archivo,
        'tipo' => 'identificacion',
        'titulo' => 'INE',
    ]);
}

test('documents are stored on the private disk with a random name and a sanitized original name', function () {
    subirDocumento($this, $this->empleado, UploadedFile::fake()->create('../../INE  frente<script>.pdf', 200, 'application/pdf'))
        ->assertSessionHasNoErrors();

    $documento = DocumentoEmpleado::query()->sole();

    Storage::disk('local')->assertExists($documento->ruta);
    expect(Storage::disk('public')->allFiles())->toBe([])
        ->and($documento->ruta)->toStartWith("personal/empleados/{$this->empleado->id}/documentos/")
        ->and($documento->ruta)->not->toContain('INE')
        ->and($documento->nombre_original)->toBe('INE frentescript.pdf');
});

test('disallowed file types are rejected', function () {
    subirDocumento($this, $this->empleado, UploadedFile::fake()->create('script.php', 10, 'application/x-php'))
        ->assertSessionHasErrors('archivo');

    subirDocumento($this, $this->empleado, UploadedFile::fake()->create('grande.pdf', GestionarArchivosPersonal::TAMANO_MAXIMO_KB + 1, 'application/pdf'))
        ->assertSessionHasErrors('archivo');

    expect(DocumentoEmpleado::query()->count())->toBe(0);
});

test('an authorized user downloads a document and the download is audited', function () {
    subirDocumento($this, $this->empleado, UploadedFile::fake()->create('ine.pdf', 20, 'application/pdf'));
    $documento = DocumentoEmpleado::query()->sole();

    $this->actingAs($this->gestor)
        ->get(route('admin.personal.empleados.documentos.descargar', ['empleado' => $this->empleado, 'documento' => $documento]))
        ->assertOk()
        ->assertDownload('ine.pdf')
        ->assertHeader('Cache-Control', 'no-store, private');

    expect(RegistroAuditoria::query()->where('accion', 'descargar_documento')->where('usuario_id', $this->gestor->id)->count())->toBe(1);
});

test('downloads are denied without the documents permission and documents are hidden from the profile', function () {
    subirDocumento($this, $this->empleado, UploadedFile::fake()->create('ine.pdf', 20, 'application/pdf'));
    $documento = DocumentoEmpleado::query()->sole();
    $sinDocumentos = usuarioPersonalCon(['personal.empleados.consultar']);

    $this->actingAs($sinDocumentos)
        ->get(route('admin.personal.empleados.documentos.descargar', ['empleado' => $this->empleado, 'documento' => $documento]))
        ->assertForbidden();

    $this->actingAs($sinDocumentos)
        ->post(route('admin.personal.empleados.documentos.store', $this->empleado), ['archivo' => UploadedFile::fake()->create('x.pdf', 5, 'application/pdf'), 'tipo' => 'otro', 'titulo' => 'X'])
        ->assertForbidden();

    expect(RegistroAuditoria::query()->where('accion', 'descargar_documento')->exists())->toBeFalse();
});

test('a document cannot be downloaded through another employee URL', function () {
    subirDocumento($this, $this->empleado, UploadedFile::fake()->create('ine.pdf', 20, 'application/pdf'));
    $documento = DocumentoEmpleado::query()->sole();
    $otro = Empleado::factory()->create();

    $this->actingAs($this->gestor)
        ->get(route('admin.personal.empleados.documentos.descargar', ['empleado' => $otro, 'documento' => $documento]))
        ->assertNotFound();
});

test('retiring a document is a soft delete that keeps the file', function () {
    subirDocumento($this, $this->empleado, UploadedFile::fake()->create('ine.pdf', 20, 'application/pdf'));
    $documento = DocumentoEmpleado::query()->sole();

    $this->actingAs($this->gestor)
        ->delete(route('admin.personal.empleados.documentos.destroy', ['empleado' => $this->empleado, 'documento' => $documento]))
        ->assertSessionHasNoErrors();

    expect(DocumentoEmpleado::query()->count())->toBe(0)
        ->and(DocumentoEmpleado::withTrashed()->count())->toBe(1);
    Storage::disk('local')->assertExists($documento->ruta);
});

test('a signed contract file requires the documents permission to attach and to download', function () {
    $soloEdicion = usuarioPersonalCon(['personal.empleados.consultar', 'personal.empleados.editar']);
    $datos = ['tipo' => 'tiempo_indeterminado', 'fecha_inicio' => '2026-03-01'];

    $this->actingAs($soloEdicion)
        ->post(route('admin.personal.empleados.contratos.store', $this->empleado), [...$datos, 'archivo' => UploadedFile::fake()->create('contrato.pdf', 20, 'application/pdf')])
        ->assertForbidden();

    $this->actingAs($soloEdicion)->post(route('admin.personal.empleados.contratos.store', $this->empleado), $datos)->assertSessionHasNoErrors();

    $this->actingAs($this->gestor)
        ->put(route('admin.personal.empleados.contratos.update', ['empleado' => $this->empleado, 'contrato' => $this->empleado->contratos()->sole()]), [...$datos, 'archivo' => UploadedFile::fake()->create('contrato.pdf', 20, 'application/pdf')])
        ->assertSessionHasNoErrors();

    $contrato = $this->empleado->contratos()->sole();
    Storage::disk('local')->assertExists($contrato->archivo_ruta);

    $this->actingAs($soloEdicion)
        ->get(route('admin.personal.empleados.contratos.descargar', ['empleado' => $this->empleado, 'contrato' => $contrato]))
        ->assertForbidden();

    $this->actingAs($this->gestor)
        ->get(route('admin.personal.empleados.contratos.descargar', ['empleado' => $this->empleado, 'contrato' => $contrato]))
        ->assertDownload('contrato.pdf');
});

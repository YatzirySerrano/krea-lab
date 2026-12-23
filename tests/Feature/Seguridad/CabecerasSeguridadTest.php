<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * @return array<string, string>
 */
function directivasCsp(?string $cabecera): array
{
    $directivas = [];

    foreach (array_filter(array_map(trim(...), explode(';', (string) $cabecera))) as $directiva) {
        [$nombre, $fuentes] = array_pad(explode(' ', $directiva, 2), 2, '');
        $directivas[$nombre] = $fuentes;
    }

    return $directivas;
}

test('every page carries the security headers and a nonce-based CSP that matches the rendered tags', function () {
    $respuesta = $this->get(route('login'))->assertOk();
    $csp = directivasCsp($respuesta->headers->get('Content-Security-Policy'));

    preg_match("/'nonce-([^']+)'/", $csp['script-src'], $coincidencia);
    $nonce = $coincidencia[1] ?? null;

    expect($nonce)->not->toBeNull()
        ->and($respuesta->getContent())->toContain('<script nonce="'.$nonce.'"')
        ->and($respuesta->getContent())->toContain('<meta property="csp-nonce" nonce="'.$nonce.'"')
        ->and($csp['object-src'])->toBe("'none'")
        ->and($csp['frame-ancestors'])->toBe("'self'")
        ->and($csp['base-uri'])->toBe("'self'")
        ->and($csp['script-src'])->not->toContain('unsafe-inline')
        ->and($csp['script-src'])->not->toContain('openpay')
        ->and($respuesta->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($respuesta->headers->get('Referrer-Policy'))->toBe('strict-origin-when-cross-origin')
        ->and($respuesta->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN')
        ->and($respuesta->headers->get('Permissions-Policy'))->toContain('camera=()')
        ->and($respuesta->headers->has('Strict-Transport-Security'))->toBeFalse();
});

test('each response gets a different nonce', function () {
    $primera = $this->get(route('login'))->headers->get('Content-Security-Policy');
    $segunda = $this->get(route('login'))->headers->get('Content-Security-Policy');

    expect($primera)->not->toBe($segunda);
});

test('openpay sources are allowed only on the payment step document', function () {
    Route::middleware('web')->get('/_prueba/pago', fn () => 'pago')->name('tienda.pagos.show');
    Route::middleware('web')->get('/_prueba/otra', fn () => 'otra')->name('tienda.prueba.otra');

    $pago = directivasCsp($this->get('/_prueba/pago')->headers->get('Content-Security-Policy'));
    $otra = directivasCsp($this->get('/_prueba/otra')->headers->get('Content-Security-Policy'));

    expect($pago['script-src'])->toContain('https://js.openpay.mx')
        ->and($pago['connect-src'])->toContain('https://sandbox-api.openpay.mx')
        ->and($otra['script-src'])->not->toContain('openpay')
        ->and($otra['connect-src'])->not->toContain('openpay');
});

test('an inertia visit to the payment step becomes a full page load so the document gets the openpay policy', function () {
    $this->withoutMiddleware(HandleInertiaRequests::class);
    Route::middleware('web')->get('/_prueba/pago', fn () => response('{}', 200, ['X-Inertia' => 'true']))->name('tienda.pagos.show');

    $this->get('/_prueba/pago', ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', url('/_prueba/pago'));
});

test('hsts is sent only in production over https', function () {
    $this->get('https://localhost/login')->assertHeaderMissing('Strict-Transport-Security');

    app()->detectEnvironment(fn () => 'production');

    $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    $this->get('http://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
});

test('the ERP pages are also covered by the policy', function () {
    $this->actingAs(User::factory()->conRol('administrador')->create())
        ->get(route('admin.panel'))
        ->assertOk()
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN');

    expect(directivasCsp($this->get(route('admin.panel'))->headers->get('Content-Security-Policy'))['script-src'])->not->toContain('openpay');
});

test('report-only mode sends the policy without enforcing it', function () {
    config(['seguridad.csp.solo_reporte' => true]);

    $this->get(route('login'))
        ->assertHeaderMissing('Content-Security-Policy')
        ->assertHeader('Content-Security-Policy-Report-Only');
});

test('branded error pages declare their content type so nosniff does not turn them into plain text', function () {
    $respuesta = $this->get('/direccion-inexistente');

    expect($respuesta->status())->toBe(404)
        ->and($respuesta->headers->get('Content-Type'))->toStartWith('text/html')
        ->and($respuesta->headers->get('X-Content-Type-Options'))->toBe('nosniff');
});

test('the content security policy allows images and videos from the public storage origin', function () {
    config(['filesystems.disks.public.url' => 'http://localhost:8000/storage', 'app.url' => 'http://localhost:8000']);

    $politica = (string) $this->get('/')->headers->get('Content-Security-Policy');

    expect($politica)->toMatch('#img-src [^;]*http://localhost:8000#')
        ->and($politica)->toMatch('#media-src [^;]*http://localhost:8000#');
});

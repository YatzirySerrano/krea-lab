<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de seguridad de toda respuesta (docs/SECURITY.md §3).
 *
 * - CSP con nonce por solicitud: `@vite`, `@fonts`, los `<script>`/`<style>` de la plantilla y la barra de progreso
 *   de Inertia lo usan. Openpay (`js.openpay.mx` y su API) solo se permite en el documento del paso de pago; como
 *   la CSP pertenece al documento, una visita Inertia a esa ruta se convierte en una carga completa.
 * - `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, `X-Frame-Options` y `frame-ancestors`.
 * - HSTS solo en producción y por HTTPS.
 */
class CabecerasSeguridad
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Str::random(40);
        Vite::useCspNonce($nonce);

        $respuesta = $next($request);

        // Middleware global: la ruta ya está resuelta después de `$next`.
        $cargaOpenpay = $this->cargaOpenpay($request);

        if ($cargaOpenpay && $request->isMethod('GET') && $respuesta->headers->has('X-Inertia')) {
            $respuesta = Inertia::location($request->fullUrl());
        }

        // Con `nosniff` el navegador no adivina el tipo: una respuesta sin Content-Type (p. ej. la página de error de
        // Inertia antes de `prepare()`) se mostraría como texto plano.
        if (! $respuesta->headers->has('Content-Type')) {
            $respuesta->prepare($request);
        }

        $respuesta->headers->set('X-Content-Type-Options', 'nosniff');
        $respuesta->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $respuesta->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $respuesta->headers->set('Permissions-Policy', $this->politicaPermisos($cargaOpenpay));
        $respuesta->headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if (app()->environment('production') && $request->isSecure()) {
            $respuesta->headers->set('Strict-Transport-Security', $this->hsts());
        }

        if (config('seguridad.csp.habilitada') && ! $this->esPaginaDeDepuracion($respuesta)) {
            $cabecera = config('seguridad.csp.solo_reporte') ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy';
            $respuesta->headers->set($cabecera, $this->politicaContenido($nonce, $cargaOpenpay, $this->esPaginaDeError($request, $respuesta)));
        }

        return $respuesta;
    }

    /**
     * @return non-empty-string
     */
    /**
     * Origen de los archivos públicos (`Storage::disk('public')->url()` usa `APP_URL`): si el sitio se abre por otro
     * host equivalente (p. ej. 127.0.0.1 frente a localhost) o los medios se sirven desde otro dominio, `'self'` no
     * basta y las fotografías del CMS quedarían bloqueadas.
     *
     * @return list<string>
     */
    private function origenesAlmacenamiento(): array
    {
        $origenes = [];

        foreach ([config('filesystems.disks.public.url'), config('app.url')] as $url) {
            $partes = is_string($url) ? parse_url($url) : false;

            if (is_array($partes) && isset($partes['scheme'], $partes['host'])) {
                $origenes[] = $partes['scheme'].'://'.$partes['host'].(isset($partes['port']) ? ':'.$partes['port'] : '');
            }
        }

        return array_values(array_unique($origenes));
    }

    public function politicaContenido(string $nonce, bool $cargaOpenpay = false, bool $paginaDeError = false): string
    {
        $openpay = config('seguridad.csp.openpay');
        $extraOpenpay = $cargaOpenpay ? $openpay['extra'] : [];
        $vite = $this->origenesViteEnCaliente();

        $estilos = $vite !== [] || $paginaDeError
            // El servidor de Vite inyecta estilos sin nonce; las páginas de error del framework traen estilos en línea.
            ? ["'self'", "'unsafe-inline'", ...$vite]
            : ["'self'", "'nonce-{$nonce}'"];

        $directivas = [
            'default-src' => ["'self'"],
            'base-uri' => ["'self'"],
            'object-src' => ["'none'"],
            'frame-ancestors' => ["'self'"],
            'form-action' => ["'self'"],
            'script-src' => ["'self'", "'nonce-{$nonce}'", ...$vite, ...($cargaOpenpay ? [...$openpay['script'], ...$extraOpenpay] : [])],
            'style-src' => $estilos,
            // Vue, reka-ui y Three.js fijan estilos de elementos; los atributos `style` no ejecutan código.
            'style-src-attr' => ["'unsafe-inline'"],
            'img-src' => ["'self'", 'data:', 'blob:', ...$this->origenesAlmacenamiento(), ...config('seguridad.csp.origenes_imagenes')],
            'media-src' => ["'self'", 'blob:', ...$this->origenesAlmacenamiento(), ...config('seguridad.csp.origenes_imagenes')],
            'font-src' => ["'self'", 'data:', ...$vite],
            'connect-src' => ["'self'", ...$vite, ...array_map(fn (string $origen): string => Str::replaceFirst('http', 'ws', $origen), $vite), ...($cargaOpenpay ? [...$openpay['connect'], ...$extraOpenpay] : [])],
            'frame-src' => $cargaOpenpay ? ["'self'", ...$openpay['frame'], ...$extraOpenpay] : ["'self'"],
            'worker-src' => ["'self'", 'blob:'],
            'manifest-src' => ["'self'"],
        ];

        if (is_string($uri = config('seguridad.csp.uri_reporte')) && $uri !== '') {
            $directivas['report-uri'] = [$uri];
        }

        return implode('; ', array_map(
            fn (string $directiva, array $fuentes): string => $directiva.' '.implode(' ', array_unique($fuentes)),
            array_keys($directivas),
            $directivas,
        ));
    }

    private function cargaOpenpay(Request $request): bool
    {
        /** @var list<string> $rutas */
        $rutas = config('seguridad.csp.rutas_openpay', []);

        return $rutas !== [] && $request->routeIs(...$rutas);
    }

    private function politicaPermisos(bool $cargaOpenpay): string
    {
        // El pago con tarjeta puede requerir la API de Payment Request en el documento de Openpay.
        $pago = $cargaOpenpay ? 'payment=(self)' : 'payment=()';

        return "camera=(), microphone=(), geolocation=(), usb=(), {$pago}";
    }

    private function hsts(): string
    {
        $valor = 'max-age='.config('seguridad.hsts.max_age');

        return config('seguridad.hsts.incluir_subdominios') ? "{$valor}; includeSubDomains" : $valor;
    }

    /**
     * Página de excepción del modo depuración (solo local): trae scripts en línea sin nonce.
     */
    private function esPaginaDeDepuracion(Response $respuesta): bool
    {
        return config('app.debug') === true && $respuesta->getStatusCode() >= 500;
    }

    /**
     * Vistas de error del framework (no Inertia), con estilos en línea.
     */
    private function esPaginaDeError(Request $request, Response $respuesta): bool
    {
        return $respuesta->getStatusCode() >= 400 && ! $respuesta->headers->has('X-Inertia');
    }

    /**
     * Origen del servidor de desarrollo de Vite cuando está activo (archivo `public/hot`).
     *
     * @return list<string>
     */
    private function origenesViteEnCaliente(): array
    {
        if (! Vite::isRunningHot()) {
            return [];
        }

        $url = trim((string) file_get_contents(Vite::hotFile()));
        $partes = parse_url($url);

        if (! is_array($partes) || ! isset($partes['scheme'], $partes['host'])) {
            return [];
        }

        $origen = $partes['scheme'].'://'.$partes['host'].(isset($partes['port']) ? ':'.$partes['port'] : '');

        return [$origen];
    }
}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"  @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        {{-- Nonce de la CSP (docs/SECURITY.md §3) para estilos que inyecta Inertia y la precarga de Vite. --}}
        <meta property="csp-nonce" nonce="{{ Vite::cspNonce() }}">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script nonce="{{ Vite::cspNonce() }}">
            (function() {
                // Marca que JavaScript está activo: solo entonces existen los estados ocultos de v-reveal.
                document.documentElement.classList.add('js');

                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Fondo inicial antes de cargar app.css. Debe coincidir con --background de resources/css/app.css. --}}
        <style nonce="{{ Vite::cspNonce() }}">
            html {
                background-color: #fefaf6;
            }

            html.dark {
                background-color: #0a0e1a;
            }
        </style>

        <meta name="theme-color" content="#111627">
        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon-32.png" type="image/png" sizes="32x32">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts

        {{-- El shell del ERP es un chunk asíncrono (resources/js/app.ts): se precarga solo donde se usa. --}}
        @php
            $usaShellErp = str_starts_with($page['component'], 'admin/')
                || (str_starts_with($page['component'], 'settings/') && data_get($page, 'props.auth.accesoErp') === true);
        @endphp
        @vite(array_filter([
            'resources/css/app.css',
            'resources/js/app.ts',
            "resources/js/pages/{$page['component']}.vue",
            $usaShellErp ? 'resources/js/layouts/AdminLayout.vue' : null,
        ]))
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>

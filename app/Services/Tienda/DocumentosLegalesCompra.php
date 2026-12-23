<?php

namespace App\Services\Tienda;

use App\Enums\TipoPagina;
use App\Models\PaginaContenido;
use App\Services\Contenido\SerializadorContenido;

/**
 * Páginas legales del CMS que se enlazan en el checkout. Solo si están publicadas; el texto lo redacta y aprueba el
 * negocio (nada se inventa aquí). La huella de la versión publicada de términos se guarda en el pedido como
 * evidencia de qué versión aceptó el cliente.
 */
class DocumentosLegalesCompra
{
    public const string SLUG_TERMINOS = 'terminos-y-condiciones';

    public const string SLUG_PRIVACIDAD = 'aviso-de-privacidad';

    public const string SLUG_DEVOLUCIONES = 'cambios-y-devoluciones';

    public function __construct(private readonly SerializadorContenido $contenido) {}

    /**
     * @return array{terminos: array{titulo: string, url: string}|null, privacidad: array{titulo: string, url: string}|null, devoluciones: array{titulo: string, url: string}|null}
     */
    public function enlaces(): array
    {
        return [
            'terminos' => $this->enlace(self::SLUG_TERMINOS),
            'privacidad' => $this->enlace(self::SLUG_PRIVACIDAD),
            'devoluciones' => $this->enlace(self::SLUG_DEVOLUCIONES),
        ];
    }

    public function huellaTerminos(): ?string
    {
        return $this->pagina(self::SLUG_TERMINOS)?->huella_publicada;
    }

    /**
     * @return array{titulo: string, url: string}|null
     */
    private function enlace(string $slug): ?array
    {
        $pagina = $this->pagina($slug);

        return $pagina === null ? null : ['titulo' => $pagina->titulo, 'url' => $this->contenido->urlPublica($pagina)];
    }

    private function pagina(string $slug): ?PaginaContenido
    {
        return PaginaContenido::query()->publicadas()->where('slug', $slug)->where('tipo', TipoPagina::Legal)->first();
    }
}

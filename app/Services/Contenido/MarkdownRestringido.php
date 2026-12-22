<?php

namespace App\Services\Contenido;

use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Support\Str;

/**
 * Convierte markdown restringido a HTML seguro en el servidor.
 *
 * 1. CommonMark (incluido con Laravel) con `html_input = strip` y `allow_unsafe_links = false`.
 * 2. Lista blanca de etiquetas y atributos sobre el HTML resultante (defensa en profundidad): cualquier otra
 *    etiqueta se reemplaza por su texto, se eliminan todos los atributos salvo `href` en enlaces seguros, las
 *    imágenes no se admiten y los encabezados `h1` bajan a `h2` (la página ya tiene su `h1`).
 */
class MarkdownRestringido
{
    /** @var list<string> */
    private const array ETIQUETAS_PERMITIDAS = [
        'p', 'br', 'hr', 'h2', 'h3', 'h4', 'strong', 'em', 'del', 'a', 'ul', 'ol', 'li', 'blockquote', 'code', 'pre',
        'table', 'thead', 'tbody', 'tr', 'th', 'td',
    ];

    /** Etiquetas cuyo contenido se descarta por completo. */
    private const array ETIQUETAS_DESCARTADAS = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'img', 'template', 'noscript'];

    public function convertir(string $markdown): string
    {
        $html = Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 10,
        ]);

        return $this->sanear($html);
    }

    public function sanear(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $documento = new DOMDocument('1.0', 'UTF-8');
        $anterior = libxml_use_internal_errors(true);
        $documento->loadHTML('<?xml encoding="UTF-8"><div id="raiz">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);

        $raiz = $documento->getElementById('raiz');

        if (! $raiz instanceof DOMElement) {
            return '';
        }

        $this->limpiarHijos($raiz, $documento);

        $resultado = '';

        foreach (iterator_to_array($raiz->childNodes) as $hijo) {
            $resultado .= $documento->saveHTML($hijo);
        }

        return trim($resultado);
    }

    private function limpiarHijos(DOMNode $nodo, DOMDocument $documento): void
    {
        foreach (iterator_to_array($nodo->childNodes) as $hijo) {
            if ($hijo instanceof DOMElement) {
                $this->limpiarElemento($hijo, $documento);
            } elseif ($hijo->nodeType === XML_COMMENT_NODE || $hijo->nodeType === XML_PI_NODE || $hijo->nodeType === XML_CDATA_SECTION_NODE) {
                $nodo->removeChild($hijo);
            }
        }
    }

    private function limpiarElemento(DOMElement $elemento, DOMDocument $documento): void
    {
        $etiqueta = strtolower($elemento->tagName);

        if (in_array($etiqueta, self::ETIQUETAS_DESCARTADAS, true)) {
            $elemento->parentNode?->removeChild($elemento);

            return;
        }

        $this->limpiarHijos($elemento, $documento);

        if ($etiqueta === 'h1') {
            $elemento = $this->renombrar($elemento, 'h2', $documento);
            $etiqueta = 'h2';
        }

        if (in_array($etiqueta, ['h5', 'h6'], true)) {
            $elemento = $this->renombrar($elemento, 'h4', $documento);
            $etiqueta = 'h4';
        }

        if (! in_array($etiqueta, self::ETIQUETAS_PERMITIDAS, true)) {
            $this->desenvolver($elemento);

            return;
        }

        $href = $etiqueta === 'a' ? $elemento->getAttribute('href') : '';

        foreach (iterator_to_array($elemento->attributes ?? []) as $atributo) {
            $elemento->removeAttribute($atributo->nodeName);
        }

        if ($etiqueta === 'a') {
            if (! $this->enlaceSeguro($href)) {
                $this->desenvolver($elemento);

                return;
            }

            $elemento->setAttribute('href', $href);

            if (str_starts_with(strtolower($href), 'http')) {
                $elemento->setAttribute('rel', 'noopener noreferrer nofollow');
            }
        }
    }

    private function enlaceSeguro(string $href): bool
    {
        $href = trim($href);

        return $href !== '' && preg_match('/^(https?:\/\/|mailto:|tel:|\/(?!\/)|#)/i', $href) === 1;
    }

    private function renombrar(DOMElement $elemento, string $etiqueta, DOMDocument $documento): DOMElement
    {
        $nuevo = $documento->createElement($etiqueta);

        while ($elemento->firstChild !== null) {
            $nuevo->appendChild($elemento->firstChild);
        }

        $elemento->parentNode?->replaceChild($nuevo, $elemento);

        return $nuevo;
    }

    /**
     * Sustituye el elemento por sus hijos (conserva el texto, descarta la etiqueta).
     */
    private function desenvolver(DOMElement $elemento): void
    {
        $padre = $elemento->parentNode;

        if ($padre === null) {
            return;
        }

        while ($elemento->firstChild !== null) {
            $padre->insertBefore($elemento->firstChild, $elemento);
        }

        $padre->removeChild($elemento);
    }
}

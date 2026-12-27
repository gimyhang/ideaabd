<?php

declare(strict_types=1);

namespace App\Support;

use DOMDocument;
use DOMElement;

/**
 * An SVG is a document that can carry scripts, so an uploaded one is cleaned by allow-list before it is stored:
 * only drawing elements stay; scripts, event handlers, embedded HTML and links to other servers are removed.
 */
class SafeSvg
{
    private const TAGS = [
        'svg', 'g', 'defs', 'symbol', 'use', 'title', 'desc', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon',
        'text', 'tspan', 'textpath', 'image', 'clippath', 'mask', 'pattern', 'marker', 'lineargradient', 'radialgradient', 'stop', 'style', 'switch',
        'filter', 'feblend', 'fecolormatrix', 'fecomponenttransfer', 'fecomposite', 'fedropshadow', 'feflood', 'fefunca', 'fefuncb', 'fefuncg',
        'fefuncr', 'fegaussianblur', 'femerge', 'femergenode', 'femorphology', 'feoffset', 'fetile', 'feturbulence', 'feconvolvematrix',
        'fediffuselighting', 'fespecularlighting', 'fedistantlight', 'fepointlight', 'fespotlight', 'fedisplacementmap',
    ];

    /** The cleaned file, or null when the text is not an SVG that can be made safe. */
    public static function clean(string $svg): ?string
    {
        if ($svg === '' || stripos($svg, '<!ENTITY') !== false) {
            return null;
        }
        $svg = (string) preg_replace('/<!DOCTYPE[^>\[]*(\[[^\]]*\])?[^>]*>/i', '', $svg);

        $dom = new DOMDocument();
        $old = libxml_use_internal_errors(true);
        $ok = $dom->loadXML($svg, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($old);

        $root = $dom->documentElement;
        if (! $ok || ! $root || strtolower($root->localName) !== 'svg') {
            return null;
        }
        self::cleanElement($root);

        return $dom->saveXML($root) ?: null;
    }

    private static function cleanElement(DOMElement $el): void
    {
        foreach (iterator_to_array($el->attributes) as $attr) {
            $name = strtolower($attr->localName);
            $value = trim($attr->value);
            $bad = str_starts_with($name, 'on')
                || (in_array($name, ['href', 'src'], true) && ! preg_match('~^(#|data:image/(png|jpe?g|gif|webp);)~i', $value))
                || ! self::safeCss($value);
            if ($bad) {
                $el->removeAttributeNode($attr);
            }
        }

        foreach (iterator_to_array($el->childNodes) as $child) {
            if ($child instanceof DOMElement) {
                if (! in_array(strtolower($child->localName), self::TAGS, true)
                    || (strtolower($child->localName) === 'style' && ! self::safeCss($child->textContent))) {
                    $el->removeChild($child);
                    continue;
                }
                self::cleanElement($child);
            } elseif (! in_array($child->nodeType, [XML_TEXT_NODE, XML_CDATA_SECTION_NODE], true)) {
                $el->removeChild($child);       // comments and processing instructions (<?xml-stylesheet …)
            }
        }
    }

    /** Nothing that loads from elsewhere or runs: url() may only point inside the file. */
    private static function safeCss(string $value): bool
    {
        return ! preg_match('/javascript:|expression\s*\(|@import|url\(\s*["\']?\s*(?!#|["\'])/i', $value)
            && ! (str_contains($value, '\\'));
    }
}

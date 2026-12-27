<?php

namespace App\Support;

use DOMDocument;
use DOMElement;

/**
 * Prepares already sanitised article HTML for reading. The writer's words are not changed; only the layout is:
 * pasted <div> lines become paragraphs, runs of blank lines go, a line that is only "১." becomes a section heading,
 * and the headings are listed for a table of contents. Poems (short lines only) keep their lines and stanzas.
 */
class ArticleBody
{
    /** From this many characters a line is a paragraph of prose, not a line of verse, a heading or a signature. */
    private const PROSE = 140;

    /** @return array{html: string, toc: array<int, array{id: string, label: string}>} */
    public static function prepare(string $html): array
    {
        if (trim($html) === '' || !class_exists(DOMDocument::class)) {
            return ['html' => $html, 'toc' => []];
        }

        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $doc->loadHTML('<?xml encoding="UTF-8"><div id="article-root">' . $html . '</div>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $loaded ? $doc->getElementById('article-root') : null;
        if (!$root) {
            return ['html' => $html, 'toc' => []];
        }

        $prose = false;
        foreach (self::blocks($root) as $block) {
            if (in_array($block->tagName, ['div', 'p'], true) && self::length($block) >= self::PROSE && !self::hasBlocks($block)) {
                $prose = true;
                self::tidyText($block->tagName === 'div' ? self::rename($block, 'p') : $block);
            }
        }

        self::dropBlankLines($root, $prose);
        $toc = self::headings($root, $prose);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return ['html' => $out, 'toc' => count($toc) > 1 ? $toc : []];
    }

    /** @return DOMElement[] */
    private static function blocks(DOMElement $root): array
    {
        return array_values(array_filter(iterator_to_array($root->childNodes), fn ($n) => $n instanceof DOMElement));
    }

    private static function text(DOMElement $el): string
    {
        return trim(preg_replace('/[\s\x{00A0}\x{200B}]+/u', ' ', $el->textContent) ?? '');
    }

    private static function length(DOMElement $el): int
    {
        return mb_strlen(self::text($el));
    }

    private static function hasBlocks(DOMElement $el): bool
    {
        foreach (['div', 'p', 'ul', 'ol', 'table', 'blockquote', 'pre', 'figure', 'h1', 'h2', 'h3', 'h4'] as $tag) {
            if ($el->getElementsByTagName($tag)->length) {
                return true;
            }
        }

        return false;
    }

    private static function isBlank(DOMElement $el): bool
    {
        return in_array($el->tagName, ['div', 'p', 'br'], true) && self::text($el) === ''
            && !$el->getElementsByTagName('img')->length && !$el->getElementsByTagName('hr')->length;
    }

    private static function rename(DOMElement $el, string $tag): DOMElement
    {
        $new = $el->ownerDocument->createElement($tag);
        foreach (iterator_to_array($el->attributes) as $attribute) {
            $new->setAttribute($attribute->name, $attribute->value);
        }
        while ($el->firstChild) {
            $new->appendChild($el->firstChild);
        }
        $el->parentNode->replaceChild($new, $el);

        return $new;
    }

    /** Double spaces become one, and a comma or full stop is followed by a space. */
    private static function tidyText(DOMElement $el): void
    {
        foreach (iterator_to_array((new \DOMXPath($el->ownerDocument))->query('.//text()', $el)) as $node) {
            $text = preg_replace('/[ \t\x{00A0}]{2,}/u', ' ', $node->nodeValue) ?? $node->nodeValue;
            $node->nodeValue = preg_replace('/([।,;])(?=[\x{0985}-\x{09B9}])/u', '$1 ', $text) ?? $text;
        }
    }

    private static function dropBlankLines(DOMElement $root, bool $prose): void
    {
        $blocks = self::blocks($root);
        $last = null;   // the last block that was kept
        foreach ($blocks as $i => $block) {
            if (!self::isBlank($block)) {
                $last = $block;
                continue;
            }
            // Between paragraphs the margin already separates; between short lines one blank line is a stanza break.
            $next = null;
            for ($j = $i + 1; $j < count($blocks) && !$next; $j++) {
                $next = self::isBlank($blocks[$j]) ? null : $blocks[$j];
            }
            $nearProse = $prose && (($last && $last->tagName === 'p') || ($next && $next->tagName === 'p'));
            $repeated = $last && self::isBlank($last);
            if (!$next || !$last || $nearProse || $repeated) {
                $root->removeChild($block);
            } else {
                $last = $block;
            }
        }
    }

    /** @return array<int, array{id: string, label: string}> */
    private static function headings(DOMElement $root, bool $prose): array
    {
        $toc = [];
        $blocks = self::blocks($root);
        foreach ($blocks as $i => $block) {
            $text = self::text($block);
            $label = null;
            if (in_array($block->tagName, ['h2', 'h3', 'h4'], true) && $text !== '') {
                $label = $text;
            } elseif ($prose && in_array($block->tagName, ['div', 'p'], true) && isset($blocks[$i + 1])
                && preg_match('/^([০-৯0-9]{1,2})\s*[.।)]\s*(.{0,80})$/u', $text, $m) && self::length($blocks[$i + 1]) >= self::PROSE) {
                $block = self::rename($block, 'h2');
                $words = implode(' ', array_slice(preg_split('/\s+/u', self::text($blocks[$i + 1])), 0, 6));
                $label = $m[1] . '. ' . ($m[2] !== '' ? $m[2] : $words . '…');
            }
            if ($label !== null) {
                $id = 'part-' . (count($toc) + 1);
                $block->setAttribute('id', $id);
                $toc[] = ['id' => $id, 'label' => $label];
            }
        }

        return $toc;
    }
}

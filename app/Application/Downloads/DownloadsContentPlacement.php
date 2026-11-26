<?php

declare(strict_types=1);

namespace App\Application\Downloads;

use App\Domain\Content\ContentBodyFormat;
use App\Models\Content\ContentEntry;
use App\Models\Content\ContentEntryTranslation;
use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Illuminate\Support\HtmlString;

final class DownloadsContentPlacement
{
    public const string MARKER = '{{ downloads_component }}';

    public const string LEFT_MARKER = '{{ downloads_component_left }}';

    public const string RIGHT_MARKER = '{{ downloads_component_right }}';

    /** Expose the saved placement as a movable paragraph when opening a legacy translation in the editor. */
    public function getEditorBody(ContentEntry $entry, ContentEntryTranslation $translation): ?string
    {
        if ($entry->system_key !== DownloadsPage::KEY) {
            return $translation->body;
        }

        $body = $translation->body ?? '';
        if ($translation->body_format === ContentBodyFormat::PlainText) {
            $body = nl2br(e($body));
        }

        $slots = $this->getSlots(new HtmlString($body), $translation->download_library_position);
        if ($slots['hasMarker']) {
            return $body;
        }

        return $slots['before']->toHtml().'<p>'.self::MARKER.'</p>'.$slots['after']->toHtml();
    }

    /**
     * Recognize standalone markers, including lines separated by soft breaks in the editor.
     *
     * @return array{before: HtmlString, beside: HtmlString, after: HtmlString, side: ?string, hasMarker: bool}
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function getSlots(HtmlString $body, ?int $legacyPosition): array
    {
        $document = HTMLDocument::createFromString(
            '<!doctype html><html><body>'.$body->toHtml().'</body></html>',
            LIBXML_NOERROR,
            'UTF-8',
        );
        foreach (iterator_to_array($document->body->childNodes) as $node) {
            if ($node instanceof Element && $node->localName === 'p'
                && str_contains($node->textContent, 'downloads_component')) {
                $this->splitMarkerLines($node, $document);
            }
        }

        return $this->getDocumentSlots($document, $legacyPosition);
    }

    /**
     * @return array{before: HtmlString, beside: HtmlString, after: HtmlString, side: ?string, hasMarker: bool}
     */
    private function getDocumentSlots(HTMLDocument $document, ?int $legacyPosition): array
    {
        $fragments = [];
        $markerIndex = null;
        $alongside = null;
        $side = null;
        foreach ($document->body->childNodes as $node) {
            $marker = $this->getMarker($node);
            if ($this->isMarker($marker)) {
                if ($markerIndex === null) {
                    $markerIndex = count($fragments);
                    $side = match ($marker) {
                        self::LEFT_MARKER => 'left',
                        self::RIGHT_MARKER => 'right',
                        default => null,
                    };
                }

                continue;
            }

            if ($side !== null && $alongside === null && ($node instanceof Element || trim($node->textContent) !== '')) {
                $alongside = count($fragments);
            }

            $fragments[] = ['html' => $document->saveHtml($node), 'element' => $node instanceof Element];
        }

        return $this->composeSlots($fragments, $markerIndex, $alongside, $side, $legacyPosition);
    }

    /** Split a paragraph at marker lines while retaining its other soft breaks and inline formatting. */
    private function splitMarkerLines(Element $paragraph, HTMLDocument $document): void
    {
        $lines = $this->getLines($paragraph);
        if (count($lines) === 1) {
            return;
        }

        $replacements = [];
        $content = $paragraph->cloneNode(false);
        $hasLine = false;
        $hasMarker = false;
        foreach ($lines as $line) {
            $text = implode('', array_map(static fn (Node $node): string => $node->textContent, $line));
            $marker = $this->normalizeMarker($text);
            if ($this->isMarker($marker)) {
                if ($hasLine) {
                    $replacements[] = $content;
                    $content = $paragraph->cloneNode(false);
                }
                $markerParagraph = $document->createElement('p');
                $markerParagraph->append($marker);
                $replacements[] = $markerParagraph;
                $hasLine = false;
                $hasMarker = true;

                continue;
            }

            if ($hasLine) {
                $content->appendChild($document->createElement('br'));
            }
            foreach ($line as $node) {
                $content->appendChild($node->cloneNode(true));
            }
            $hasLine = true;
        }

        if ($hasLine) {
            $replacements[] = $content;
        }
        if ($hasMarker) {
            $paragraph->replaceWith(...$replacements);
        }
    }

    /** @return list<list<Node>> */
    private function getLines(Element $paragraph): array
    {
        $lines = [[]];
        foreach ($paragraph->childNodes as $child) {
            if ($child instanceof Element && $child->localName === 'br') {
                $lines[] = [];

                continue;
            }

            $lines[array_key_last($lines)][] = $child;
        }

        return $lines;
    }

    private function isMarker(string $text): bool
    {
        return in_array($text, [self::MARKER, self::LEFT_MARKER, self::RIGHT_MARKER], true);
    }

    private function getMarker(Node $node): string
    {
        return $node instanceof Element && $node->localName === 'p' ? $this->normalizeMarker($node->textContent) : '';
    }

    private function normalizeMarker(string $text): string
    {
        return trim(str_replace("\u{00A0}", ' ', $text));
    }

    /**
     * @param  list<array{html: string, element: bool}>  $fragments
     * @return array{before: HtmlString, beside: HtmlString, after: HtmlString, side: ?string, hasMarker: bool}
     */
    private function composeSlots(
        array $fragments,
        ?int $markerIndex,
        ?int $alongside,
        ?string $side,
        ?int $legacyPosition,
    ): array {
        $html = ['before' => '', 'beside' => '', 'after' => ''];
        $elementCount = 0;
        foreach ($fragments as $index => $fragment) {
            $isBefore = $markerIndex !== null
                ? $index < $markerIndex
                : $legacyPosition === null || $elementCount < $legacyPosition;
            $slot = match (true) {
                $isBefore => 'before',
                $index === $alongside => 'beside',
                default => 'after',
            };
            $html[$slot] .= $fragment['html'];
            $elementCount += (int) $fragment['element'];
        }

        return [
            'before' => new HtmlString($html['before']),
            'beside' => new HtmlString($html['beside']),
            'after' => new HtmlString($html['after']),
            'side' => $side,
            'hasMarker' => $markerIndex !== null,
        ];
    }
}

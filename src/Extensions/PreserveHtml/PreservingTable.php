<?php

declare(strict_types=1);

namespace Awcodes\RicherEditor\Extensions\PreserveHtml;

use Awcodes\RicherEditor\Support\PreservedAttributes;
use DOMElement;
use Tiptap\Nodes\Table;

/**
 * Tiptap's table, also keeping the table's caption, the `thead`, `tbody` and `tfoot` its
 * rows are in, and cells written straight into a section without a row.
 *
 * Neither the caption nor the sections can be nodes of the document: the editor's table
 * plugin treats every child of a table as a row. They are attributes instead (see
 * {@see HtmlAttributes}), and this node turns them back into elements while rendering.
 * A table without them renders exactly as Tiptap's.
 */
class PreservingTable extends Table
{
    public function parseHTML(): array
    {
        return [
            [
                'tag' => 'table',
                'getAttrs' => function (DOMElement $DOMNode): null {
                    $this->prepareForParsing($DOMNode);

                    return null;
                },
            ],
        ];
    }

    public function renderHTML($node, $HTMLAttributes = []): array
    {
        // The serializer calls this again for the closing tag, after the rows were regrouped.
        if (isset($node->preservedStructureRendered)) {
            return ['table', $HTMLAttributes, 0];
        }

        $this->undoEditorFixes($node);
        $this->removeDefaultSpans($node);

        if (! $this->hasPreservedStructure($node)) {
            return parent::renderHTML($node, $HTMLAttributes);
        }

        // The serializer renders the children after this call, so they can still be
        // regrouped here. It renders a copy of the document, so the stored one is untouched.
        $node->content = $this->buildContent($node);
        $node->preservedStructureRendered = true;

        return ['table', $HTMLAttributes, 0];
    }

    /**
     * Moves the caption out of the table's children into a marker attribute, and wraps
     * cells that sit directly in a section in a marked row, before the children are parsed.
     */
    protected function prepareForParsing(DOMElement $table): void
    {
        // Parse rules are checked more than once for the same element.
        if ($table->hasAttribute(PreservedAttributes::PARSED_MARKER)) {
            return;
        }

        $table->setAttribute(PreservedAttributes::PARSED_MARKER, '');

        foreach (iterator_to_array($table->childNodes) as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            if ($child->nodeName === 'caption') {
                $table->setAttribute(PreservedAttributes::CAPTION_MARKER, (string) json_encode([
                    'text' => $child->textContent,
                    'attributes' => PreservedAttributes::fromElement($child),
                ]));
                $table->removeChild($child);

                continue;
            }

            if (in_array($child->nodeName, ['thead', 'tbody', 'tfoot'], true)) {
                $this->wrapRowlessCells($child);
            }
        }

        $this->wrapRowlessCells($table);
    }

    protected function wrapRowlessCells(DOMElement $section): void
    {
        $row = null;

        foreach (iterator_to_array($section->childNodes) as $child) {
            $isCell = $child instanceof DOMElement && in_array($child->nodeName, ['td', 'th'], true);

            if (! $isCell) {
                if ($child instanceof DOMElement) {
                    $row = null;
                }

                continue;
            }

            if (! $row instanceof DOMElement) {
                $row = $section->ownerDocument->createElement('tr');
                $row->setAttribute(PreservedAttributes::ROWLESS_MARKER, '');
                $section->insertBefore($row, $child);
            }

            $row->appendChild($child);
        }
    }

    /**
     * The editor's table plugin makes every table rectangular, appending empty cells to
     * short rows and shrinking spans that overlap. A browser renders the table as it was
     * written, so the cells it added are dropped while still empty, and the spans it
     * changed are restored while the editor's values are still in place.
     */
    protected function undoEditorFixes(object $node): void
    {
        foreach ($node->content ?? [] as $row) {
            if (! isset($row->content)) {
                continue;
            }

            $row->content = array_values(array_filter(
                $row->content,
                fn (object $cell): bool => ! (($cell->attrs->htmlPadding ?? null) === true && $this->isEmptyCell($cell)),
            ));

            foreach ($row->content as $cell) {
                $spans = $cell->attrs->htmlSpans ?? null;

                if (! is_object($spans) || ! is_object($spans->from ?? null) || ! is_object($spans->to ?? null)) {
                    continue;
                }

                if ((int) ($cell->attrs->colspan ?? 1) !== (int) ($spans->to->colspan ?? 1) || (int) ($cell->attrs->rowspan ?? 1) !== (int) ($spans->to->rowspan ?? 1)) {
                    continue;
                }

                $cell->attrs->colspan = (int) ($spans->from->colspan ?? 1);
                $cell->attrs->rowspan = (int) ($spans->from->rowspan ?? 1);
            }
        }
    }

    protected function isEmptyCell(object $cell): bool
    {
        foreach ($cell->content ?? [] as $child) {
            if (($child->type ?? null) !== 'paragraph' || filled($child->content ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The editor gives every cell a `colspan` and `rowspan` of 1. They are dropped again
     * from cells that were stored without them.
     */
    protected function removeDefaultSpans(object $node): void
    {
        foreach ($node->content ?? [] as $row) {
            foreach ($row->content ?? [] as $cell) {
                if (! isset($cell->attrs)) {
                    continue;
                }

                $stored = (array) ($cell->attrs->htmlAttributes ?? []);

                foreach (['colspan', 'rowspan'] as $span) {
                    if ((int) ($cell->attrs->{$span} ?? 0) === 1 && ! array_key_exists($span, $stored)) {
                        $cell->attrs->{$span} = null;
                    }
                }
            }
        }
    }

    protected function hasPreservedStructure(object $node): bool
    {
        if (filled($node->attrs->htmlCaption ?? null)) {
            return true;
        }

        foreach ($node->content ?? [] as $row) {
            if (filled($row->attrs->htmlSection ?? null) || filled($row->attrs->htmlRowless ?? null)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<object>
     */
    protected function buildContent(object $node): array
    {
        $content = [];

        $caption = $node->attrs->htmlCaption ?? null;

        if (filled($caption)) {
            $caption = (object) $caption;
            $text = (string) ($caption->text ?? '');

            $content[] = (object) [
                'type' => HtmlTableCaption::$name,
                'attrs' => (object) ['htmlAttributes' => $caption->attributes ?? null],
                'content' => $text === '' ? [] : [(object) ['type' => 'text', 'text' => $text]],
            ];
        }

        $rows = $node->content ?? [];
        $sections = $this->resolveSections($rows);

        $group = null;
        $groupKey = null;

        foreach ($rows as $index => $row) {
            $section = $sections[$index];
            $key = $section['tag'] . ':' . $section['index'];

            $children = filled($row->attrs->htmlRowless ?? null) ? ($row->content ?? []) : [$row];

            if ($section['tag'] === '') {
                $group = null;
                $groupKey = null;
                array_push($content, ...$children);

                continue;
            }

            if ($key !== $groupKey) {
                $group = (object) [
                    'type' => HtmlTableSection::$name,
                    'attrs' => (object) ['tag' => $section['tag'], 'htmlAttributes' => $section['attributes']],
                    'content' => [],
                ];
                $groupKey = $key;
                $content[] = $group;
            }

            array_push($group->content, ...$children);
        }

        return $content;
    }

    /**
     * The section of every row. A row added in the editor has none, and joins the section
     * of the row before it, or of the row after it when it is the first.
     *
     * @param  array<object>  $rows
     * @return array<int, array{tag: string, index: int|string, attributes: mixed}>
     */
    protected function resolveSections(array $rows): array
    {
        $sections = array_map(function (object $row): ?array {
            $section = $row->attrs->htmlSection ?? null;

            if (blank($section)) {
                return null;
            }

            $section = (array) $section;

            return [
                'tag' => in_array($section['tag'] ?? null, ['', 'thead', 'tbody', 'tfoot'], true) ? $section['tag'] : 'tbody',
                'index' => $section['index'] ?? 0,
                'attributes' => $section['attributes'] ?? null,
            ];
        }, array_values($rows));

        $previous = null;

        foreach ($sections as $index => $section) {
            $sections[$index] = $section ?? $previous;
            $previous = $sections[$index];
        }

        $next = ['tag' => 'tbody', 'index' => 'default', 'attributes' => null];

        foreach (array_reverse(array_keys($sections)) as $index) {
            $sections[$index] ??= $next;
            $next = $sections[$index];
        }

        return $sections;
    }
}

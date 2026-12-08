<?php

declare(strict_types=1);

namespace Awcodes\RicherEditor\Extensions\PreserveHtml;

use Awcodes\RicherEditor\Support\PreservedAttributes;
use DOMElement;
use Tiptap\Core\Extension;
use Tiptap\Utils\InlineStyle;

/**
 * Keeps every attribute of every supported node and mark in an `htmlAttributes` node
 * attribute, and keeps a table's caption and the sections its rows were in.
 */
class HtmlAttributes extends Extension
{
    protected const DEFAULT_ALIGNMENT = 'start';

    public static $name = 'htmlAttributes';

    public function addOptions(): array
    {
        return [
            'types' => [
                'paragraph',
                'heading',
                'blockquote',
                'bulletList',
                'orderedList',
                'listItem',
                'table',
                'tableRow',
                'tableCell',
                'tableHeader',
                'image',
                'horizontalRule',
                'hardBreak',
                'details',
                'detailsSummary',
                'detailsContent',
                'grid',
                'gridColumn',
                'lead',
                'link',
                'bold',
                'italic',
                'underline',
                'strike',
                'subscript',
                'superscript',
                'code',
                'highlight',
                'small',
                'textColor',
                HtmlAnchor::$name,
                HtmlDiv::$name,
                HtmlInlineDiv::$name,
                HtmlSpan::$name,
                HtmlTableSection::$name,
                HtmlTableCaption::$name,
            ],
            // What other extensions parse and render themselves, per node or mark type.
            // `aligned` types get `text-align` from Filament's text align, which renders
            // nothing for its default, `start`: an explicit `text-align: start` is kept here.
            'owned' => [
                'paragraph' => ['aligned' => true],
                'heading' => ['aligned' => true],
                'orderedList' => ['attributes' => ['start']],
                'tableCell' => ['attributes' => ['colspan', 'rowspan', 'data-colwidth']],
                'tableHeader' => ['attributes' => ['colspan', 'rowspan', 'data-colwidth']],
                'image' => ['attributes' => ['src', 'alt', 'title', 'width', 'height', 'data-id', 'loading'], 'styles' => ['width', 'height']],
                'link' => ['attributes' => ['href', 'target', 'rel', 'hreflang', 'referrerpolicy']],
                'grid' => ['attributes' => ['data-cols', 'data-from-breakpoint'], 'classes' => ['grid-layout'], 'styles' => ['--cols']],
                'gridColumn' => ['attributes' => ['data-col-span'], 'classes' => ['grid-layout-col'], 'styles' => ['--col-span']],
                'lead' => ['classes' => ['lead']],
                'textColor' => ['attributes' => ['data-color'], 'classes' => ['color'], 'styles' => ['--color', '--dark-color']],
                'highlight' => ['attributes' => ['data-color'], 'styles' => ['background-color']],
            ],
        ];
    }

    public function addGlobalAttributes(): array
    {
        $globalAttributes = [];

        foreach ($this->options['types'] as $type) {
            $owned = $this->options['owned'][$type] ?? [];

            $globalAttributes[] = [
                'types' => [$type],
                'attributes' => [
                    'htmlAttributes' => [
                        'default' => null,
                        'parseHTML' => fn (DOMElement $DOMNode): ?array => PreservedAttributes::fromElement(
                            $DOMNode,
                            $owned['attributes'] ?? [],
                            $owned['classes'] ?? [],
                            [
                                ...$owned['styles'] ?? [],
                                ...(($owned['aligned'] ?? false) && ! $this->hasDefaultAlignment($DOMNode) ? ['text-align'] : []),
                            ],
                        ),
                        'renderHTML' => fn (object $attributes): ?array => PreservedAttributes::toHtmlAttributes(
                            $attributes->htmlAttributes ?? null,
                            ($owned['aligned'] ?? false) && ($attributes->textAlign ?? self::DEFAULT_ALIGNMENT) !== self::DEFAULT_ALIGNMENT ? ['text-align'] : [],
                        ),
                    ],
                ],
            ];
        }

        $globalAttributes[] = [
            'types' => ['table'],
            'attributes' => [
                'htmlCaption' => [
                    'default' => null,
                    'parseHTML' => fn (DOMElement $DOMNode): ?array => json_decode($DOMNode->getAttribute(PreservedAttributes::CAPTION_MARKER) ?: 'null', associative: true),
                    'rendered' => false,
                ],
            ],
        ];

        // Set by the editor only: a paragraph it wrapped around text and inline elements
        // stored outside any block (see PreservingParagraph), cells its table plugin added
        // to make a table rectangular, and the spans it shrank (see PreservingTable).
        $globalAttributes[] = [
            'types' => ['paragraph'],
            'attributes' => [
                'htmlLoose' => [
                    'default' => null,
                    'parseHTML' => fn (): null => null,
                    'rendered' => false,
                ],
            ],
        ];

        $globalAttributes[] = [
            'types' => ['tableCell', 'tableHeader'],
            'attributes' => [
                'htmlPadding' => [
                    'default' => null,
                    'parseHTML' => fn (): null => null,
                    'rendered' => false,
                ],
                'htmlSpans' => [
                    'default' => null,
                    'parseHTML' => fn (): null => null,
                    'rendered' => false,
                ],
            ],
        ];

        $globalAttributes[] = [
            'types' => ['tableRow'],
            'attributes' => [
                'htmlSection' => [
                    'default' => null,
                    'parseHTML' => $this->parseSection(...),
                    'rendered' => false,
                ],
                'htmlRowless' => [
                    'default' => null,
                    'parseHTML' => fn (DOMElement $DOMNode): ?bool => $DOMNode->hasAttribute(PreservedAttributes::ROWLESS_MARKER) ?: null,
                    'rendered' => false,
                ],
            ],
        ];

        $globalAttributes[] = [
            'types' => ['listItem'],
            'attributes' => [
                'htmlLayout' => [
                    'default' => null,
                    'parseHTML' => $this->parseListItemLayout(...),
                    'rendered' => false,
                ],
            ],
        ];

        return $globalAttributes;
    }

    /**
     * What a list item holds when that is not only paragraphs and blocks starting with a
     * paragraph: one entry per run of text and inline elements (`inline`), per paragraph
     * (`paragraph`) and per other block (`block`). See {@see PreservingListItem}.
     *
     * @return array<string> | null
     */
    protected function parseListItemLayout(DOMElement $item): ?array
    {
        $layout = [];

        foreach ($item->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                if (trim((string) $child->nodeValue) === '') {
                    continue;
                }

                $kind = 'inline';
            } elseif ($child instanceof DOMElement) {
                $kind = match (true) {
                    in_array(strtolower($child->nodeName), PreservedAttributes::INLINE_TAGS, true) => 'inline',
                    $child->nodeName === 'p' => 'paragraph',
                    default => 'block',
                };
            } else {
                continue;
            }

            if ($kind !== 'inline' || end($layout) !== 'inline') {
                $layout[] = $kind;
            }
        }

        if ($layout === [] || ($layout[0] === 'paragraph' && ! in_array('inline', $layout, true))) {
            return null;
        }

        return $layout;
    }

    /**
     * Which `thead`, `tbody` or `tfoot` a row was in, so the table can render its rows in
     * the same sections. A row directly inside the table has an empty tag.
     *
     * @return array{tag: string, index: int, attributes: ?array<string, ?string>} | null
     */
    protected function parseSection(DOMElement $row): ?array
    {
        $section = $row->parentNode;

        if (! $section instanceof DOMElement) {
            return null;
        }

        if ($section->nodeName === 'table') {
            return ['tag' => '', 'index' => 0, 'attributes' => null];
        }

        if (! in_array($section->nodeName, ['thead', 'tbody', 'tfoot'], true)) {
            return null;
        }

        return [
            'tag' => $section->nodeName,
            'index' => $this->elementIndex($section),
            'attributes' => PreservedAttributes::fromElement($section),
        ];
    }

    protected function hasDefaultAlignment(DOMElement $element): bool
    {
        return trim((string) InlineStyle::getAttribute($element, 'text-align')) === self::DEFAULT_ALIGNMENT;
    }

    private function elementIndex(DOMElement $element): int
    {
        $index = 0;

        while ($element = $element->previousElementSibling) {
            $index++;
        }

        return $index;
    }
}

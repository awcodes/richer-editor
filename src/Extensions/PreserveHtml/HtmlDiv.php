<?php

declare(strict_types=1);

namespace Awcodes\RicherEditor\Extensions\PreserveHtml;

use Awcodes\RicherEditor\Support\PreservedAttributes;
use DOMElement;
use DOMNode;
use Tiptap\Core\Node;

/**
 * A `div` holding blocks, or nothing, that no other extension claims.
 */
class HtmlDiv extends Node
{
    /**
     * Below every other `div` rule, so Filament's grids, leads, details and custom blocks
     * keep their own nodes.
     */
    public const PARSE_PRIORITY = 1;

    public static $name = 'htmlDiv';

    public static function hasInlineContent(DOMElement $element): bool
    {
        foreach ($element->childNodes as $child) {
            if (static::isInline($child)) {
                return true;
            }
        }

        return false;
    }

    public function parseHTML(): array
    {
        return [
            [
                'tag' => 'div',
                'priority' => static::PARSE_PRIORITY,
                'getAttrs' => fn (DOMElement $DOMNode): ?bool => static::hasInlineContent($DOMNode) ? false : null,
            ],
        ];
    }

    public function renderHTML($node, $HTMLAttributes = []): array
    {
        return ['div', $HTMLAttributes, 0];
    }

    protected static function isInline(DOMNode $node): bool
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            return trim((string) $node->nodeValue) !== '';
        }

        return $node instanceof DOMElement && in_array(strtolower($node->nodeName), PreservedAttributes::INLINE_TAGS, true);
    }
}

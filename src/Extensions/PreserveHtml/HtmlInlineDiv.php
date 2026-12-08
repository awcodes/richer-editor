<?php

declare(strict_types=1);

namespace Awcodes\RicherEditor\Extensions\PreserveHtml;

use DOMElement;
use Tiptap\Core\Node;

/**
 * A `div` holding text and inline elements directly, that no other extension claims.
 */
class HtmlInlineDiv extends Node
{
    public static $name = 'htmlInlineDiv';

    public function parseHTML(): array
    {
        return [
            [
                'tag' => 'div',
                'priority' => HtmlDiv::PARSE_PRIORITY,
                'getAttrs' => fn (DOMElement $DOMNode): ?bool => HtmlDiv::hasInlineContent($DOMNode) ? null : false,
            ],
        ];
    }

    public function renderHTML($node, $HTMLAttributes = []): array
    {
        return ['div', $HTMLAttributes, 0];
    }
}

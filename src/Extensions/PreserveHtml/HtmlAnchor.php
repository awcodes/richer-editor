<?php

declare(strict_types=1);

namespace Awcodes\RicherEditor\Extensions\PreserveHtml;

use DOMElement;
use Tiptap\Core\Node;

/**
 * An empty `a` without an `href`, such as the target `<a name="fees"></a>`. With no text
 * to carry a link mark it would otherwise be dropped.
 */
class HtmlAnchor extends Node
{
    public static $name = 'htmlAnchor';

    public function parseHTML(): array
    {
        return [
            [
                'tag' => 'a',
                'getAttrs' => fn (DOMElement $DOMNode): ?bool => $DOMNode->hasAttribute('href') || $DOMNode->hasChildNodes() ? false : null,
            ],
        ];
    }

    public function renderHTML($node, $HTMLAttributes = []): array
    {
        return ['a', $HTMLAttributes, 0];
    }
}

<?php

declare(strict_types=1);

namespace Awcodes\RicherEditor\Extensions\PreserveHtml;

use DOMElement;
use Tiptap\Core\Mark;

/**
 * A `span` that no other extension claims, such as `<span class="pl-2">`.
 */
class HtmlSpan extends Mark
{
    public static $name = 'htmlSpan';

    public function parseHTML(): array
    {
        return [
            [
                'tag' => 'span',
                // Above the inline-style rules of marks such as bold and italic, which would
                // otherwise turn `<span style="font-weight: 700">` into `<strong>`. Spans
                // that Filament's text color claims are left to it.
                'priority' => 51,
                'getAttrs' => fn (DOMElement $DOMNode): ?bool => in_array('color', explode(' ', $DOMNode->getAttribute('class')), true) ? false : null,
            ],
        ];
    }

    public function renderHTML($mark, $HTMLAttributes = []): array
    {
        return ['span', $HTMLAttributes, 0];
    }
}

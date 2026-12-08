<?php

declare(strict_types=1);

namespace Awcodes\RicherEditor\Extensions\PreserveHtml;

use Tiptap\Core\Node;

/**
 * A `thead`, `tbody` or `tfoot` around a table's rows. It exists only while a table is
 * rendered: {@see PreservingTable} groups the rows into it from their `htmlSection`.
 */
class HtmlTableSection extends Node
{
    public static $name = 'htmlTableSection';

    public function parseHTML(): array
    {
        return [];
    }

    public function addAttributes(): array
    {
        return [
            'tag' => ['rendered' => false],
        ];
    }

    public function renderHTML($node, $HTMLAttributes = []): array
    {
        $tag = $node->attrs->tag ?? 'tbody';

        return [in_array($tag, ['thead', 'tbody', 'tfoot'], true) ? $tag : 'tbody', $HTMLAttributes, 0];
    }
}

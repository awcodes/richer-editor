<?php

declare(strict_types=1);

namespace Awcodes\RicherEditor\Extensions\PreserveHtml;

use Tiptap\Core\Node;

/**
 * A table's `caption`. It exists only while a table is rendered: {@see PreservingTable}
 * creates it from the table's `htmlCaption`.
 */
class HtmlTableCaption extends Node
{
    public static $name = 'htmlTableCaption';

    public function parseHTML(): array
    {
        return [];
    }

    public function renderHTML($node, $HTMLAttributes = []): array
    {
        return ['caption', $HTMLAttributes, 0];
    }
}

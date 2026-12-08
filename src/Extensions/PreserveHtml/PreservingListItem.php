<?php

declare(strict_types=1);

namespace Awcodes\RicherEditor\Extensions\PreserveHtml;

use Tiptap\Nodes\ListItem;

/**
 * Tiptap's list item, also keeping list items that hold text outside a paragraph.
 *
 * The editor requires a list item to be paragraphs and blocks, starting with a paragraph,
 * so it wraps text written straight into the item in paragraphs, and adds an empty one
 * before an item that starts with a list or table. The item's `htmlLayout` records what
 * the stored item really held, and this node undoes those paragraphs while rendering.
 * Once the item's children no longer match it, the item renders as it is.
 */
class PreservingListItem extends ListItem
{
    public function renderHTML($node, $HTMLAttributes = [])
    {
        $layout = $node->attrs->htmlLayout ?? null;

        if (is_array($layout) && $layout !== [] && ! isset($node->preservedLayoutRendered)) {
            $node->preservedLayoutRendered = true;
            $node->content = $this->restoreLayout($node->content ?? [], array_values($layout));
        }

        return parent::renderHTML($node, $HTMLAttributes);
    }

    /**
     * @param  array<object>  $content
     * @param  array<string>  $layout
     * @return array<object>
     */
    protected function restoreLayout(array $content, array $layout): array
    {
        $children = array_values($content);

        if ($layout[0] === 'block' && isset($children[0]) && $this->isAddedParagraph($children[0]) && blank($children[0]->content ?? null)) {
            array_shift($children);
        }

        if (count($children) !== count($layout)) {
            return $content;
        }

        $restored = [];

        foreach ($children as $index => $child) {
            if ($layout[$index] === 'inline') {
                if (! $this->isAddedParagraph($child)) {
                    return $content;
                }

                array_push($restored, ...($child->content ?? []));

                continue;
            }

            $restored[] = $child;
        }

        return $restored;
    }

    protected function isAddedParagraph(object $node): bool
    {
        if (($node->type ?? null) !== 'paragraph') {
            return false;
        }

        return blank($node->attrs->htmlAttributes ?? null)
            && in_array($node->attrs->textAlign ?? null, [null, 'start'], true);
    }
}

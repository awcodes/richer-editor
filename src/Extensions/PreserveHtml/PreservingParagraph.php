<?php

declare(strict_types=1);

namespace Awcodes\RicherEditor\Extensions\PreserveHtml;

use Tiptap\Nodes\Paragraph;

/**
 * Tiptap's paragraph, also keeping text and inline elements that were stored outside any
 * block, such as an image between two paragraphs.
 *
 * The editor holds them in a paragraph marked `htmlLoose`, since its document cannot hold
 * them directly, and this node renders that paragraph's content without the `<p>`. Once
 * the paragraph is given attributes or an alignment, it renders as any other paragraph.
 */
class PreservingParagraph extends Paragraph
{
    public function renderHTML($node, $HTMLAttributes = [])
    {
        if ($this->isLoose($node)) {
            return null;
        }

        return parent::renderHTML($node, $HTMLAttributes);
    }

    protected function isLoose(object $node): bool
    {
        return ($node->attrs->htmlLoose ?? null) === true
            && blank($node->attrs->htmlAttributes ?? null)
            && in_array($node->attrs->textAlign ?? null, [null, 'start'], true);
    }
}

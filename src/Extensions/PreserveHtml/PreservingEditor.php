<?php

declare(strict_types=1);

namespace Awcodes\RicherEditor\Extensions\PreserveHtml;

use Tiptap\Editor;

/**
 * Tiptap's editor, also keeping the line breaks between words of stored HTML when it
 * holds the {@see HtmlAttributes} extension.
 *
 * Tiptap minifies HTML before parsing it by trimming every line, which removes whitespace
 * that spans a blank line, so `one.\n\n<strong>Two</strong>` reads "one.Two". A browser
 * shows any run of whitespace as one space, and Tiptap keeps a single line break, so each
 * run that spans lines is reduced to a single line break first.
 */
class PreservingEditor extends Editor
{
    public function setContent($value): self
    {
        if (is_string($value) && $this->getContentType($value) === 'HTML' && $this->preservesHtml()) {
            $value = $this->reduceLineBreaks($value);
        }

        return parent::setContent($value);
    }

    protected function preservesHtml(): bool
    {
        foreach ($this->configuration['extensions'] ?? [] as $extension) {
            if ($extension instanceof HtmlAttributes) {
                return true;
            }
        }

        return false;
    }

    /**
     * Leaves the content of elements whose whitespace is significant as it is.
     */
    protected function reduceLineBreaks(string $html): string
    {
        return (string) preg_replace_callback(
            '/<(pre|textarea|script|style)\b[\s\S]*?<\/\1\s*>|[^\S\n]*\n\s*/i',
            fn (array $matches): string => filled($matches[1] ?? null) ? $matches[0] : "\n",
            $html,
        );
    }
}

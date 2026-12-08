<?php

declare(strict_types=1);

namespace Awcodes\RicherEditor\Extensions;

use Tiptap\Marks\Link as BaseLink;

class Link extends BaseLink
{
    public function addOptions(): array
    {
        return [
            ...parent::addOptions(),
            'openOnClick' => true,
            'linkOnPaste' => true,
            'autoLink' => true,
            'protocols' => [],
            'HTMLAttributes' => [],
            'validate' => 'undefined',
        ];
    }

    public function addAttributes(): array
    {
        return [
            'href' => [
                'default' => null,
            ],
            'target' => [
                'default' => $this->options['HTMLAttributes']['target'] ?? null,
            ],
            'hreflang' => [
                'default' => null,
            ],
            'rel' => [
                'default' => null,
            ],
            'referrerpolicy' => [
                'default' => null,
            ],
        ];
    }

    public function renderHTML($mark, $HTMLAttributes = [])
    {
        // Tiptap's link drops every HTML attribute whose mark attribute is null. The editor
        // sends null for attributes this extension does not declare, such as `title`, which
        // would remove that attribute when another extension renders it.
        $declared = array_keys($this->addAttributes());

        $mark = clone $mark;
        $mark->attrs = (object) array_filter(
            (array) ($mark->attrs ?? []),
            fn (mixed $value, string $name): bool => $value !== null || in_array($name, $declared, true),
            ARRAY_FILTER_USE_BOTH,
        );

        return parent::renderHTML($mark, $HTMLAttributes);
    }
}

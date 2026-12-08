<?php

declare(strict_types=1);

namespace Awcodes\RicherEditor\Support;

use DOMElement;

/**
 * Reads the attributes of a parsed element into the `htmlAttributes` node attribute, and
 * turns that attribute back into HTML attributes.
 *
 * Attributes another extension already parses are "owned": their name is kept, with a
 * null value, so the owner's value is rendered in the original position, but the value
 * itself is left to the owner so an edit made through it is not overridden.
 */
class PreservedAttributes
{
    /**
     * Attributes used to pass state from the table parser to the attribute parsers. They
     * are never part of the content.
     */
    public const ROWLESS_MARKER = 'data-richer-editor-rowless';

    public const CAPTION_MARKER = 'data-richer-editor-caption';

    public const PARSED_MARKER = 'data-richer-editor-parsed';

    /**
     * Elements that are phrasing content: a `div` holding any of them directly holds
     * inline content.
     */
    public const INLINE_TAGS = [
        'a', 'abbr', 'b', 'bdi', 'bdo', 'br', 'cite', 'code', 'data', 'del', 'dfn', 'em', 'font', 'i', 'img', 'ins',
        'kbd', 'label', 'mark', 'q', 's', 'samp', 'small', 'span', 'strike', 'strong', 'sub', 'sup', 'time', 'u', 'var', 'wbr',
    ];

    private const URL_ATTRIBUTES = ['href', 'src', 'srcset', 'action', 'formaction', 'poster', 'background', 'cite', 'xlink:href'];

    /**
     * @param  array<string>  $ownedAttributes
     * @param  array<string>  $ownedClasses
     * @param  array<string>  $ownedStyles
     * @return array<string, ?string> | null
     */
    public static function fromElement(DOMElement $element, array $ownedAttributes = [], array $ownedClasses = [], array $ownedStyles = []): ?array
    {
        $attributes = [];

        foreach ($element->attributes ?? [] as $attribute) {
            $name = $attribute->nodeName;

            if (in_array($name, [self::ROWLESS_MARKER, self::CAPTION_MARKER, self::PARSED_MARKER], true) || ! static::isAllowed($name, $attribute->nodeValue)) {
                continue;
            }

            $value = match (true) {
                in_array($name, $ownedAttributes, true) => null,
                $name === 'class' => self::withoutClasses($attribute->nodeValue, $ownedClasses),
                $name === 'style' => self::withoutStyles($attribute->nodeValue, $ownedStyles),
                default => $attribute->nodeValue,
            };

            $attributes[$name] = $value;
        }

        return $attributes === [] ? null : $attributes;
    }

    /**
     * @param  array<string>  $ownedStyles  Style properties rendered by another extension.
     * @return array<string, ?string> | null
     */
    public static function toHtmlAttributes(mixed $attributes, array $ownedStyles = []): ?array
    {
        if (! is_array($attributes) && ! is_object($attributes)) {
            return null;
        }

        $rendered = [];

        foreach ((array) $attributes as $name => $value) {
            if (! is_string($name) || ! static::isAllowed($name, $value)) {
                continue;
            }

            if ($value !== null && ! is_scalar($value)) {
                continue;
            }

            // tiptap-php cannot render an attribute without a value, so a valueless one such
            // as `data-external` is written the way HTML writes boolean attributes.
            $rendered[$name] = $value === '' ? $name : ($value === null ? null : (string) $value);

            if ($name === 'style' && $rendered[$name] !== null && $ownedStyles !== []) {
                $rendered[$name] = self::withoutStyles($rendered[$name], $ownedStyles);
            }
        }

        return $rendered === [] ? null : $rendered;
    }

    public static function isAllowed(string $name, mixed $value): bool
    {
        if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_.:-]*$/', $name) !== 1) {
            return false;
        }

        if (str_starts_with(strtolower($name), 'on')) {
            return false;
        }

        if (in_array(strtolower($name), ['srcdoc', 'contenteditable'], true)) {
            return false;
        }

        if (in_array(strtolower($name), self::URL_ATTRIBUTES, true) && is_string($value)) {
            return preg_match('/^\s*(javascript|vbscript|data):/i', preg_replace('/[\x00-\x20]/', '', $value) ?? '') !== 1;
        }

        return true;
    }

    /**
     * @param  array<string>  $owned
     */
    private static function withoutClasses(string $value, array $owned): ?string
    {
        if ($owned === []) {
            return $value;
        }

        $classes = array_filter(
            preg_split('/\s+/', trim($value)) ?: [],
            fn (string $class): bool => $class !== '' && ! in_array($class, $owned, true),
        );

        return $classes === [] ? null : implode(' ', $classes);
    }

    /**
     * @param  array<string>  $owned
     */
    private static function withoutStyles(string $value, array $owned): ?string
    {
        $declarations = explode(';', $value);

        $kept = array_filter($declarations, function (string $declaration) use ($owned): bool {
            $property = strtolower(trim(explode(':', $declaration, 2)[0]));

            return ! in_array($property, $owned, true);
        });

        if (count($kept) === count($declarations)) {
            return $value;
        }

        $style = trim(implode(';', $kept), " \t\n\r\0\x0B;");

        return $style === '' ? null : $style . ';';
    }
}

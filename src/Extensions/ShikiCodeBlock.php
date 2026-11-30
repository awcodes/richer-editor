<?php

declare(strict_types=1);

namespace Awcodes\RicherEditor\Extensions;

use Awcodes\RicherEditor\Support\Phiki\PrismDefenseTransformer;
use DOMDocument;
use DOMElement;
use DOMNode;
use Phiki\Phiki;
use Phiki\Theme\Theme;
use Tiptap\Core\Node;

/**
 * Renders code blocks with Phiki syntax highlighting, mirroring the themes used
 * by the in-editor Shiki extension. The `theme` option accepts a Phiki Theme
 * enum case, a bundled theme name, or a ['light' => ..., 'dark' => ...] pair.
 *
 * This node is render-only. Filament builds the editor's server-side TipTap
 * instance from the same plugin extensions as `RichContentRenderer`, so a node
 * that rendered native `codeBlock` nodes would write highlighted markup into
 * stored content. Native `codeBlock` nodes become `shikiCodeBlock` only inside
 * a renderer that calls the `shikiCodeBlocks()` macro.
 */
class ShikiCodeBlock extends Node
{
    public static $name = 'shikiCodeBlock';

    public static $marks = '';

    public function addOptions(): array
    {
        return [
            'theme' => [
                'light' => Theme::GithubLight,
                'dark' => Theme::GithubDark,
            ],
        ];
    }

    /**
     * Never parses into this node. The single rule repairs Phiki markup that
     * earlier releases stored in place of a native code block, then declines
     * the match so the native `codeBlock` node parses the repaired element.
     */
    public function parseHTML(): array
    {
        return [
            [
                'tag' => 'pre',
                'priority' => 1000,
                'getAttrs' => function (DOMNode $node): bool {
                    if ($node instanceof DOMElement) {
                        static::repairStoredPhikiMarkup($node);
                    }

                    return false;
                },
            ],
        ];
    }

    public function addAttributes(): array
    {
        return [];
    }

    public function renderHTML($node, $HTMLAttributes = []): array
    {
        $code = (new Phiki())->codeToHtml(
            code: implode('', array_map(
                fn (object $text): string => $text->text ?? '',
                $node->content ?? [],
            )),
            grammar: $node->attrs->language ?? 'txt',
            theme: $this->options['theme'],
        )->transformer(new PrismDefenseTransformer());

        return [
            'content' => $code->toString(),
        ];
    }

    /**
     * Rewrites `<pre class="phiki ...">` into `<pre><code class="language-*">`.
     * Phiki splits code into one span per token and appends a newline to every
     * line, so the code is read back from the text content and the language from
     * the `data-language` attribute that `PrismDefenseTransformer` preserves.
     */
    protected static function repairStoredPhikiMarkup(DOMElement $pre): void
    {
        if (! in_array('phiki', explode(' ', $pre->getAttribute('class')), true)) {
            return;
        }

        $document = $pre->ownerDocument;

        if (! $document instanceof DOMDocument) {
            return;
        }

        $text = (string) preg_replace('/\n$/', '', $pre->textContent);
        $language = $pre->getAttribute('data-language');

        while ($pre->firstChild instanceof DOMNode) {
            $pre->removeChild($pre->firstChild);
        }

        foreach (['class', 'style', 'data-language'] as $attribute) {
            $pre->removeAttribute($attribute);
        }

        $code = $document->createElement('code');

        if (filled($language) && $language !== 'txt') {
            $code->setAttribute('class', 'language-' . $language);
        }

        $code->appendChild($document->createTextNode($text));
        $pre->appendChild($code);
    }
}

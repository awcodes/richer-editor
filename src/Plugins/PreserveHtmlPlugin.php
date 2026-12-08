<?php

declare(strict_types=1);

namespace Awcodes\RicherEditor\Plugins;

use Awcodes\RicherEditor\Extensions\PreserveHtml\HtmlAnchor;
use Awcodes\RicherEditor\Extensions\PreserveHtml\HtmlAttributes;
use Awcodes\RicherEditor\Extensions\PreserveHtml\HtmlDiv;
use Awcodes\RicherEditor\Extensions\PreserveHtml\HtmlInlineDiv;
use Awcodes\RicherEditor\Extensions\PreserveHtml\HtmlSpan;
use Awcodes\RicherEditor\Extensions\PreserveHtml\HtmlTableCaption;
use Awcodes\RicherEditor\Extensions\PreserveHtml\HtmlTableSection;
use Awcodes\RicherEditor\Extensions\PreserveHtml\PreservingEditor;
use Awcodes\RicherEditor\Extensions\PreserveHtml\PreservingListItem;
use Awcodes\RicherEditor\Extensions\PreserveHtml\PreservingParagraph;
use Awcodes\RicherEditor\Extensions\PreserveHtml\PreservingTable;
use Exception;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\Plugins\Contracts\RichContentPlugin;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Support\Facades\FilamentAsset;
use Tiptap\Core\Extension;
use Tiptap\Editor;
use Tiptap\Nodes\ListItem;
use Tiptap\Nodes\Paragraph;
use Tiptap\Nodes\Table;

/**
 * Keeps HTML the editor's schema does not describe through a load and save: attributes on
 * every node and mark, `div` and `span` wrappers, and table captions and sections.
 */
class PreserveHtmlPlugin implements RichContentPlugin
{
    public static function make(): static
    {
        return app(static::class);
    }

    /** @return array<Extension> */
    public function getTipTapPhpExtensions(): array
    {
        // Filament resolves these nodes from the container after the plugins' extensions,
        // and a second node of the same name would render its closing tags twice. It
        // resolves the editor from the container after this call, too.
        app()->bind(Table::class, PreservingTable::class);
        app()->bind(ListItem::class, PreservingListItem::class);
        app()->bind(Paragraph::class, PreservingParagraph::class);
        app()->bind(Editor::class, PreservingEditor::class);

        return [
            app(HtmlAttributes::class),
            app(HtmlAnchor::class),
            app(HtmlDiv::class),
            app(HtmlInlineDiv::class),
            app(HtmlSpan::class),
            app(HtmlTableSection::class),
            app(HtmlTableCaption::class),
        ];
    }

    /**
     * @return array<string>
     *
     * @throws Exception
     */
    public function getTipTapJsExtensions(): array
    {
        return [
            FilamentAsset::getScriptSrc('richer-editor/preserve-html', 'awcodes/richer-editor'),
        ];
    }

    /** @return array<RichEditorTool> */
    public function getEditorTools(): array
    {
        return [];
    }

    /** @return array<Action> */
    public function getEditorActions(): array
    {
        return [];
    }
}

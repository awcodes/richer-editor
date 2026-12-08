---
title: Plugins
description: Register Richer Editor's plugins on a RichEditor field and add their toolbar buttons.
---

# Plugins

Plugins are registered per field with `plugins()`. Most contribute a toolbar button, which you then have to place yourself with `toolbarButtons()` — registering a plugin alone does not add it to the toolbar.

![LinkPlugin's link dialog with URL, ID, Target, Hreflang, Rel and Referrer Policy fields](../assets/link-dialog-light.png#gh-light-mode-only)
![LinkPlugin's link dialog with URL, ID, Target, Hreflang, Rel and Referrer Policy fields](../assets/link-dialog-dark.png#gh-dark-mode-only)

![EmbedPlugin's embed dialog with a video URL, Controls and No Cookie options, a start time, the Responsive toggle, and width and height fields](../assets/embed-dialog-light.png#gh-light-mode-only)
![EmbedPlugin's embed dialog with a video URL, Controls and No Cookie options, a start time, the Responsive toggle, and width and height fields](../assets/embed-dialog-dark.png#gh-dark-mode-only)

```php
use Awcodes\RicherEditor\Plugins\CodeBlockShikiPlugin;
use Awcodes\RicherEditor\Plugins\DebugPlugin;
use Awcodes\RicherEditor\Plugins\EmbedPlugin;
use Awcodes\RicherEditor\Plugins\EmojiPlugin;
use Awcodes\RicherEditor\Plugins\FakerPlugin;
use Awcodes\RicherEditor\Plugins\FullScreenPlugin;
use Awcodes\RicherEditor\Plugins\IdPlugin;
use Awcodes\RicherEditor\Plugins\LinkPlugin;
use Awcodes\RicherEditor\Plugins\SourceCodePlugin;

RichEditor::make('content')
    ->plugins([
        DebugPlugin::make(),
        EmbedPlugin::make(),
        EmojiPlugin::make(),
        FullScreenPlugin::make(),
        IdPlugin::make(),
        LinkPlugin::make(),
        SourceCodePlugin::make(),
        FakerPlugin::make(),
        CodeBlockShikiPlugin::make(),
    ])
    ->toolbarButtons([
        ['embed', 'sourceCode', 'fullscreen', 'debug', 'fakeHeading', 'fakeParagraphs', 'fakeBulletList', 'fakeNumberedList', 'codeBlock'],
    ]);
```

## What each plugin adds

| Plugin | Toolbar button | Notes |
|---|---|---|
| `EmbedPlugin` | `embed` | Insert embedded media. To render embeds with `toHtml()`, allow them in the sanitizer — see [Rendering](../rendering.md#embeds). |
| `LinkPlugin` | `link` | Replaces the link dialog with one that also sets `id`, `target`, `hreflang`, `rel` and `referrerpolicy`. |
| `IdPlugin` | — | Registers an `id` attribute on headings and links. Needed for the id set in the link dialog to survive, and for anchor links generally. |
| `PreserveHtmlPlugin` | — | Keeps HTML the editor's schema does not describe — attributes, `div` and `span` wrappers, table captions and sections — through a load and save. See [Preserving existing HTML](#preserving-existing-html). |
| `EmojiPlugin` | — | Tiptap's emoji extension with emoticons enabled, so `:)` and friends become emoji as you type. |
| `FullScreenPlugin` | `fullscreen` | Expands the editor to fill the viewport. |
| `SourceCodePlugin` | `sourceCode` | Opens a modal for editing the underlying HTML. |
| `CodeBlockShikiPlugin` | `codeBlock` | Syntax-highlighted code blocks — see [Code blocks](code-blocks.md). |
| `SlashMenuPlugin` | — | A `/` command menu for inserting nodes. |
| `DebugPlugin` | `debug` | Inspects editor state. **Local environment only.** |
| `FakerPlugin` | `fakeHeading`, `fakeParagraphs`, `fakeBulletList`, `fakeNumberedList` | Inserts placeholder content while authoring. **Local environment only.** |

`DebugPlugin` and `FakerPlugin` both check `app()->isLocal()` and contribute no tools outside a local environment, so leaving them registered in production is harmless — their buttons simply do not appear.

> [!WARNING]
> `FigurePlugin` and `VideoPlugin` are experimental and should not be used yet. Both carry `@experimental` docblocks explaining what is unfinished.

## Slash menu

`SlashMenuPlugin` adds a `/` menu inside the editor. Its trigger is a hidden-label tool, so there is no toolbar button to place.

![The slash menu open under a typed /, listing Heading 2, Heading 3, Bullet list, Blockquote, Code block, Embed and Highlighted Code Block](../assets/slash-menu-light.png#gh-light-mode-only)
![The slash menu open under a typed /, listing Heading 2, Heading 3, Bullet list, Blockquote, Code block, Embed and Highlighted Code Block](../assets/slash-menu-dark.png#gh-dark-mode-only)

```php
use Awcodes\RicherEditor\Plugins\SlashMenuPlugin;

RichEditor::make('content')
    ->plugins([
        SlashMenuPlugin::make()
            ->items([...])
            ->noResultsMessage('Nothing matches that'),
    ]);
```

Both `items()` and `noResultsMessage()` accept a closure as well as a plain value.

## Source code editing

`SourceCodePlugin` opens the field's HTML in a modal. Two options adjust it:

![The Source Code modal showing the editor's HTML in a code editor, with Submit and Cancel buttons](../assets/source-code-light.png#gh-light-mode-only)
![The Source Code modal showing the editor's HTML in a code editor, with Submit and Cancel buttons](../assets/source-code-dark.png#gh-dark-mode-only)

```php
use Awcodes\RicherEditor\Plugins\SourceCodePlugin;
use Filament\Support\Enums\Width;

RichEditor::make('content')
    ->plugins([
        SourceCodePlugin::make()
            ->width(Width::SevenExtraLarge)
            ->encoding('UTF-8'),
    ]);
```

`width()` takes a `Width` enum case and sets the modal's width, defaulting to `Width::FiveExtraLarge`. `encoding()` sets the character encoding used when parsing the HTML, defaults to `UTF-8`, and accepts a closure.

## Preserving existing HTML

Filament's editor only keeps what its schema describes. HTML written elsewhere — by an older editor, pasted from a word processor, or edited by hand — loses everything else the first time it is opened and saved, even when nothing was changed: classes and inline styles, `div` and `span` wrappers, table captions, `thead` sections. `PreserveHtmlPlugin` keeps it.

```php
use Awcodes\RicherEditor\Plugins\PreserveHtmlPlugin;

RichEditor::make('content')
    ->plugins([
        PreserveHtmlPlugin::make(),
    ]);
```

Render stored content with the same plugin, so what you render is what the editor saves:

```php
RichContentRenderer::make($record->content)
    ->plugins([PreserveHtmlPlugin::make()])
    ->toHtml();
```

`toHtml()` passes the result through Filament's HTML sanitizer, which keeps classes, inline styles, captions and table sections but removes `data-*` and `aria-*` attributes unless you allow them in its configuration — see [Rendering](../rendering.md#embeds) for how to extend it.

With the plugin registered:

- Every attribute of paragraphs, headings, lists, list items, tables, rows, cells, images, links, `hr`, `br`, Filament's grids, leads and details, and every mark (bold, italic, underline, strike, sub- and superscript, code, highlight, small, text color) is kept: `class`, `style`, `id`, `data-*`, `aria-*` and any other. Attributes the editor already manages, such as a link's `href` or a cell's `colspan`, stay under its control, so editing them still works.
- A `div` that is not one of Filament's own (grid, lead, details, custom block) becomes a generic block, nested `div`s included. A `div` holding text directly is kept as such.
- A `span` that is not a text color becomes a generic mark, including one with only a class or only a style.
- A table keeps its `caption`, its `thead`, `tbody` and `tfoot` sections with their attributes, rows written straight into the table, and cells written straight into a section without a row. A row added in the editor joins the section of the row before it.
- A list item holding text outside a paragraph is rendered that way again, although the editor wraps that text in a paragraph while it is open.
- An empty anchor such as `<a name="fees"></a>` is kept.
- Text and inline elements stored outside any block, such as an image between a heading and a paragraph, are rendered without a wrapper, although the editor shows them in a paragraph while it is open.
- A table whose rows are not all the same width, such as a heading cell with `colspan="6"` over two columns, is rendered as stored. While it is open the editor pads short rows with empty cells and may shrink overlapping spans; the padding is left out and the spans restored when the table is rendered, unless those cells were filled in or the spans changed in the editor.
- Whitespace that spans a blank line, such as between two sentences on separate lines, is kept as a line break, so the words do not run together.

Some changes still happen, none of which changes what a reader sees:

- Whitespace between and inside blocks is not kept, except as a single space or line break where a browser shows one.
- Equivalent markup is normalized: style declarations are reformatted, adjacent identical marks such as `<strong>a</strong><strong>b</strong>` merge, empty inline elements such as `<u></u>` are dropped, and nested marks may come back in a different order (`<em><strong>` as `<strong><em>`).
- An attribute without a value, such as `data-external`, is written with its name as its value (`data-external="data-external"`), as HTML writes boolean attributes. The PHP renderer cannot write an attribute without a value.

The plugin keeps markup, not presentation: inside the editor the preserved attributes are written with a `data-html-` prefix, so a class such as `sr-only` cannot hide a heading from the person editing it, and alignment or shading set by a class does not show while editing. The editor does not offer a way to change the preserved attributes.

Event handler attributes (`onclick` and the like) and `javascript:`, `vbscript:` and `data:` URLs in URL attributes are dropped. Inline styles are kept as written: Filament's sanitizer, used by `toHtml()`, does not sanitize CSS, so register the plugin only on fields whose authors you trust with arbitrary styles.

> [!NOTE]
> The plugin swaps Tiptap's table, list item and paragraph nodes and Tiptap's editor for its own through Laravel's container (`Tiptap\Nodes\Table`, `Tiptap\Nodes\ListItem`, `Tiptap\Nodes\Paragraph` and `Tiptap\Editor`). They behave exactly like Tiptap's for content without preserved structure, and the editor only changes how HTML is read when the plugin is among its extensions. Registering the plugin replaces any binding your application has for these classes.


<?php

declare(strict_types=1);

use Awcodes\RicherEditor\Plugins\CodeBlockShikiPlugin;
use Awcodes\RicherEditor\Support\Phiki\PrismDefenseTransformer;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Filament\Forms\Components\RichEditor\StateCasts\RichEditorStateCast;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Livewire\Component;
use Phiki\Phiki;
use Phiki\Theme\Theme;

const SHIKI_CODE = "RichEditor::make('content')\n    ->plugins([]);";

function shikiStateCast(bool $json = false): RichEditorStateCast
{
    $editor = RichEditor::make('content')
        ->json($json)
        ->plugins([
            CodeBlockShikiPlugin::make()->themes(light: Theme::GithubLight, dark: Theme::GithubDark),
        ]);

    $livewire = new class extends Component implements HasSchemas
    {
        use InteractsWithSchemas;
    };

    $editor->container(Schema::make($livewire));

    return new RichEditorStateCast($editor);
}

function plainCodeBlock(string $code = SHIKI_CODE, ?string $language = 'php'): string
{
    $class = $language === null ? '' : ' class="language-' . $language . '"';

    return '<pre><code' . $class . '>' . htmlspecialchars($code, ENT_QUOTES) . '</code></pre>';
}

/**
 * The markup earlier releases wrote into stored content: Phiki output followed by
 * the closing tags of Filament's native code block.
 */
function storedPhikiMarkup(string $code = SHIKI_CODE, string $language = 'php'): string
{
    $phiki = (new Phiki())
        ->codeToHtml($code, $language, ['light' => Theme::GithubLight, 'dark' => Theme::GithubDark])
        ->transformer(new PrismDefenseTransformer())
        ->toString();

    return '<p>Intro</p>' . $phiki . '</code></pre>';
}

it('stores code blocks as plain markup when the form is saved', function () {
    $cast = shikiStateCast();
    $html = '<p>Intro</p>' . plainCodeBlock();

    $once = $cast->get($cast->set($html));
    $twice = $cast->get($cast->set($once));

    expect($once)
        ->toBe($html)
        ->and($twice)->toBe($html);
});

it('sends plain markup to the editor when stored content is loaded', function () {
    $cast = shikiStateCast();

    expect($cast->get('<p>Intro</p>' . plainCodeBlock()))
        ->not->toContain('phiki')
        ->toContain(plainCodeBlock());
});

it('keeps json content intact', function () {
    $cast = shikiStateCast(json: true);

    $document = $cast->get($cast->set(plainCodeBlock()));

    expect($document['content'][0])->toBe([
        'type' => 'codeBlock',
        'attrs' => ['language' => 'php'],
        'content' => [['type' => 'text', 'text' => SHIKI_CODE]],
    ]);
});

it('repairs phiki markup stored by earlier releases', function () {
    $cast = shikiStateCast();

    expect($cast->get(storedPhikiMarkup()))->toBe('<p>Intro</p>' . plainCodeBlock());
});

it('repairs stored phiki markup without a recoverable language', function () {
    $cast = shikiStateCast();
    $stored = str_replace(' data-language="php"', '', storedPhikiMarkup());

    expect($cast->get($stored))->toBe('<p>Intro</p>' . plainCodeBlock(language: null));
});

it('highlights every token of a code block when rendering with the macro', function () {
    $html = RichContentRenderer::make(plainCodeBlock())
        ->plugins([CodeBlockShikiPlugin::make()->themes(light: Theme::GithubLight, dark: Theme::GithubDark)])
        // @phpstan-ignore method.notFound
        ->shikiCodeBlocks()
        ->toUnsafeHtml();

    expect($html)
        ->toContain('class="phiki')
        ->toContain('data-language="php"')
        ->toContain('plugins')
        ->toContain('-&gt;')
        ->and(substr_count($html, '</pre>'))->toBe(1)
        ->and(substr_count($html, '</code>'))->toBe(1);
});

it('renders plain code blocks without the macro', function () {
    $html = RichContentRenderer::make(plainCodeBlock())
        ->plugins([CodeBlockShikiPlugin::make()])
        ->toUnsafeHtml();

    expect($html)->toBe(plainCodeBlock());
});

it('keeps code blocks when the macro is used without the plugin', function () {
    $html = RichContentRenderer::make(plainCodeBlock())
        // @phpstan-ignore method.notFound
        ->shikiCodeBlocks()
        ->toUnsafeHtml();

    expect($html)->toBe(plainCodeBlock());
});

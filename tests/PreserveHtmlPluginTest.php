<?php

declare(strict_types=1);

use Awcodes\RicherEditor\Plugins\PreserveHtmlPlugin;
use Filament\Forms\Components\RichEditor\RichContentRenderer;

function preserveHtml(string | array $content): string
{
    return RichContentRenderer::make($content)
        ->plugins([PreserveHtmlPlugin::make()])
        ->toUnsafeHtml();
}

function preserveHtmlDocument(string $html): array
{
    return RichContentRenderer::make($html)
        ->plugins([PreserveHtmlPlugin::make()])
        ->getEditor()
        ->getDocument();
}

it('keeps the markup of legacy content through a round trip', function (string $html) {
    expect(preserveHtml($html))->toBe($html);
})->with([
    'heading class' => '<h1 class="sr-only">Rate Table</h1>',
    'paragraph class' => '<p class="text-center">Centered</p>',
    'paragraph inline style' => '<p style="margin: 0in 0in 8pt; font-size: 11pt;">Pasted</p>',
    'id and data attributes' => '<p id="intro" data-section="1">Intro</p>',
    'list classes' => '<ul class="list-disc"><li class="pl-2"><p>One</p></li></ul>',
    'mark class' => '<p><strong class="uppercase">Bold</strong></p>',
    'link data attribute' => '<p><a href="/terms" data-as-button="false">Terms</a></p>',
    'image class' => '<p><img src="/logo.svg" alt="Logo" class="mx-auto h-8"></p>',
    'span with a class' => '<p><span class="pl-2">Indented</span></p>',
    'span with a style' => '<p><span style="font-size: inherit;">Inherit</span></p>',
    'span with a font weight' => '<p><span style="font-weight: 700;">Heavy</span></p>',
    'nested spans' => '<p><span class="a"><span class="b">Both</span></span></p>',
    'empty div' => '<div class="border-t border-gray-900"></div>',
    'nested divs' => '<div class="grid grid-cols-2 gap-6"><div class="col-span-2 md:col-span-1"><p>Left</p></div><div class="col-span-2"><p>Right</p></div></div>',
    'div with inline content' => '<div class="grid-cols-2"><a href="/brochure.pdf">Brochure</a></div>',
    'empty anchor' => '<p><a name="fees"></a>Fees</p>',
    'centered paragraph' => '<p style="text-align: center;">Centered</p>',
    'paragraph aligned to the start' => '<p style="text-align: start;">Start</p>',
]);

it('keeps the attributes of table cells', function () {
    $html = '<table class="table-borderless"><tbody><tr><td class="text-center">A</td><td class="italic font-bold" colspan="3">B</td><td class="text-right" rowspan="2">C</td></tr><tr><td>D</td><td colspan="3">E</td></tr></tbody></table>';

    expect(preserveHtml($html))->toBe($html);
});

it('keeps a table caption as the first child of the table', function () {
    $html = '<table class="table-striped"><caption class="sr-only">Rate Table</caption><tbody><tr><td>A</td></tr></tbody></table>';

    expect(preserveHtml($html))->toBe($html);
});

it('keeps the head and body sections of a table and their attributes', function () {
    $html = '<table><thead class="bg-gray-600"><tr aria-hidden="true"><th>Amount</th><th>Rate</th></tr></thead><tbody class="border border-gray-500"><tr><td>$100</td><td>10%</td></tr><tr><td>$200</td><td>9%</td></tr></tbody></table>';

    expect(preserveHtml($html))->toBe($html);
});

it('keeps cells written straight into a table section without a row', function () {
    $html = '<table><thead><th class="text-center">Amount</th><th>Rate</th></thead><tbody><tr><td>$100</td><td>10%</td></tr></tbody></table>';

    expect(preserveHtml($html))->toBe($html);
});

it('stores a table caption and sections as attributes the editor table can hold', function () {
    $document = preserveHtmlDocument('<table><caption class="sr-only">Rates</caption><thead><tr><th>A</th></tr></thead><tbody><tr><td>B</td></tr></tbody></table>');

    $table = $document['content'][0];

    expect($table['type'])->toBe('table')
        ->and(array_column($table['content'], 'type'))->toBe(['tableRow', 'tableRow'])
        ->and($table['attrs']['htmlCaption'])->toBe(['text' => 'Rates', 'attributes' => ['class' => 'sr-only']])
        ->and($table['content'][0]['attrs']['htmlSection']['tag'])->toBe('thead')
        ->and($table['content'][1]['attrs']['htmlSection']['tag'])->toBe('tbody');
});

it('renders a row added in the editor in the section of the row before it', function () {
    $document = preserveHtmlDocument('<table><thead><tr><th>A</th></tr></thead><tbody class="striped"><tr><td>B</td></tr></tbody></table>');

    $document['content'][0]['content'][] = [
        'type' => 'tableRow',
        'content' => [['type' => 'tableCell', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'C']]]]]],
    ];

    expect(preserveHtml($document))
        ->toBe('<table><thead><tr><th>A</th></tr></thead><tbody class="striped"><tr><td>B</td></tr><tr><td><p>C</p></td></tr></tbody></table>');
});

it('keeps rows written straight into a table', function () {
    $html = '<table><tr><td><p>A</p></td></tr></table>';

    expect(preserveHtml($html))->toBe($html);
});

it('renders a table made in the editor as before', function () {
    $document = [
        'type' => 'doc',
        'content' => [[
            'type' => 'table',
            'content' => [[
                'type' => 'tableRow',
                'content' => [['type' => 'tableCell', 'attrs' => ['colspan' => 1, 'rowspan' => 1], 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'A']]]]]],
            ]],
        ]],
    ];

    expect(preserveHtml($document))->toBe('<table><tbody><tr><td><p>A</p></td></tr></tbody></table>');
});

it('leaves Filament\'s own nodes to Filament', function (string $html, string $type) {
    $document = json_encode(preserveHtmlDocument($html));

    expect($document)
        ->toContain('"type":"' . $type . '"')
        ->not->toContain('htmlDiv')
        ->not->toContain('htmlSpan')
        ->and(preserveHtml($html))->toBe(preserveHtml(preserveHtml($html)));
})->with([
    'grid' => ['<div class="grid-layout" data-cols="2" data-from-breakpoint="lg" style="--cols: repeat(2, minmax(0, 1fr))"><div class="grid-layout-col" data-col-span="1" style="--col-span: span 1 / span 1"><p>A</p></div></div>', 'gridColumn'],
    'lead' => ['<div class="lead"><p>Lead</p></div>', 'lead'],
    'text color' => ['<p><span class="color" data-color="red" style="--color: red; --dark-color: red">Red</span></p>', 'textColor'],
]);

it('keeps the class and style of Filament\'s own nodes without repeating their own', function () {
    expect(preserveHtml('<div class="lead extra"><p>Lead</p></div>'))->toBe('<div class="lead extra"><p>Lead</p></div>')
        ->and(preserveHtml('<div class="grid-layout" data-cols="2" data-from-breakpoint="lg" style="--cols: repeat(2, minmax(0, 1fr))"><div class="grid-layout-col" data-col-span="1" style="--col-span: span 1 / span 1"><p>A</p></div></div>'))
        ->toBe('<div class="grid-layout" data-cols="2" data-from-breakpoint="lg" style="--cols: repeat(2, minmax(0, 1fr));"><div class="grid-layout-col" data-col-span="1" style="--col-span: span 1 / span 1;"><p>A</p></div></div>');
});

it('writes an attribute without a value as HTML writes a boolean attribute', function () {
    expect(preserveHtml('<p><a href="https://www.ftc.gov/" data-external>FTC</a></p>'))
        ->toBe('<p><a href="https://www.ftc.gov/" data-external="data-external">FTC</a></p>');
});

it('drops event handlers and script URLs', function () {
    $html = preserveHtml('<p onclick="alert(1)" class="x">A</p><div data-href="javascript:alert(1)" cite="javascript:alert(1)"><p>B</p></div>');

    expect($html)
        ->toContain('<p class="x">A</p>')
        ->not->toContain('onclick')
        ->not->toContain('cite=')
        ->toContain('data-href="javascript:alert(1)"');
});

it('does not render attribute names that are not valid', function () {
    $html = preserveHtml([
        'type' => 'doc',
        'content' => [[
            'type' => 'paragraph',
            'attrs' => ['htmlAttributes' => ['class' => 'x', '"><script>alert(1)</script>' => 'y', 'onmouseover' => 'alert(1)']],
            'content' => [['type' => 'text', 'text' => 'A']],
        ]],
    ]);

    expect($html)->toBe('<p class="x">A</p>');
});

it('lets the editor change what another extension owns', function () {
    $document = preserveHtmlDocument('<p style="text-align: center; color: red;">A</p>');

    $document['content'][0]['attrs']['textAlign'] = 'end';

    expect(preserveHtml($document))->toBe('<p style="color: red; text-align: end;">A</p>');
});

it('drops the cell spans the editor adds to cells stored without them', function () {
    $document = preserveHtmlDocument('<table><tbody><tr><td class="a">A</td><td colspan="1">B</td></tr></tbody></table>');

    foreach ($document['content'][0]['content'][0]['content'] as $index => $cell) {
        $document['content'][0]['content'][0]['content'][$index]['attrs'] = [...$cell['attrs'] ?? [], 'colspan' => 1, 'rowspan' => 1];
    }

    expect(preserveHtml($document))
        ->toBe('<table><tbody><tr><td class="a">A</td><td colspan="1">B</td></tr></tbody></table>');
});

it('undoes the paragraphs the editor wraps around text in a list item', function () {
    $document = preserveHtmlDocument('<ul><li>Mail us:<br>P.O. Box 1</li><li><strong>Terms</strong><ul><li><p>Nested</p></li></ul>After</li></ul>');

    // As the editor sends it back: text wrapped in paragraphs, with every default attribute.
    $wrap = fn (array $content): array => ['type' => 'paragraph', 'attrs' => ['textAlign' => 'start', 'htmlAttributes' => null], 'content' => $content];
    $items = $document['content'][0]['content'];
    $items[0]['content'] = [$wrap($items[0]['content'])];
    $items[1]['content'] = [$wrap([$items[1]['content'][0]]), $items[1]['content'][1], $wrap([$items[1]['content'][2]])];
    $document['content'][0]['content'] = $items;

    expect(preserveHtml($document))
        ->toBe('<ul><li>Mail us:<br>P.O. Box 1</li><li><strong>Terms</strong><ul><li><p>Nested</p></li></ul>After</li></ul>');
});

it('keeps a link attribute when the editor sends it as a null link attribute', function () {
    $html = preserveHtml([
        'type' => 'doc',
        'content' => [[
            'type' => 'paragraph',
            'content' => [[
                'type' => 'text',
                'text' => 'Email',
                'marks' => [[
                    'type' => 'link',
                    'attrs' => ['htmlAttributes' => ['href' => null, 'title' => 'Opens in a new window'], 'href' => 'mailto:a@example.com', 'target' => null, 'rel' => null, 'class' => null, 'title' => null],
                ]],
            ]],
        ]],
    ]);

    expect($html)->toBe('<p><a href="mailto:a@example.com" title="Opens in a new window">Email</a></p>');
});

it('renders the paragraph the editor wraps around loose inline content without its tag', function () {
    $html = '<h1 class="sr-only">Notice</h1><img src="/logo.svg" alt="Logo" class="mx-auto h-8"><p class="font-bold">Fees</p><a name="mobile"></a><h2>Schedules</h2><strong><u>ELIGIBILITY:</u></strong><p>Text</p>';
    $document = preserveHtmlDocument($html);

    // As the editor sends it back: each run of inline nodes in a paragraph marked loose.
    $content = [];
    $paragraph = null;

    foreach ($document['content'] as $node) {
        if (! in_array($node['type'], ['text', 'image', 'htmlAnchor'], true)) {
            $content[] = $node;
            unset($paragraph);
            $paragraph = null;

            continue;
        }

        if ($paragraph === null) {
            $content[] = ['type' => 'paragraph', 'attrs' => ['textAlign' => 'start', 'htmlAttributes' => null, 'htmlLoose' => true], 'content' => []];
            $paragraph = &$content[array_key_last($content)];
        }

        $paragraph['content'][] = $node;
    }

    unset($paragraph);
    $document['content'] = $content;

    expect(array_column($document['content'], 'type'))->not->toContain('image')
        ->and(preserveHtml($document))->toBe($html);
});

it('renders a loose paragraph given attributes or an alignment as a paragraph', function (array $attrs, string $html) {
    expect(preserveHtml([
        'type' => 'doc',
        'content' => [['type' => 'paragraph', 'attrs' => ['htmlLoose' => true, ...$attrs], 'content' => [['type' => 'text', 'text' => 'A']]]],
    ]))->toBe($html);
})->with([
    'attributes' => [['htmlAttributes' => ['class' => 'x']], '<p class="x">A</p>'],
    'alignment' => [['textAlign' => 'center'], '<p style="text-align: center;">A</p>'],
]);

it('drops the empty cells the editor adds to make a table rectangular', function () {
    $html = '<table><thead><tr><th colspan="6">Title Pledge VS. Line of Credit</th></tr><tr><th>Title Pledge</th><th>Line of Credit</th></tr></thead><tbody><tr><td>A</td><td>B</td></tr></tbody></table>';
    $document = preserveHtmlDocument($html);

    $pad = fn (string $type, int $count): array => array_fill(0, $count, [
        'type' => $type,
        'attrs' => ['colspan' => 1, 'rowspan' => 1, 'htmlPadding' => true],
        'content' => [['type' => 'paragraph']],
    ]);

    $rows = &$document['content'][0]['content'];
    array_push($rows[1]['content'], ...$pad('tableHeader', 4));
    array_push($rows[2]['content'], ...$pad('tableCell', 4));
    unset($rows);

    expect(preserveHtml($document))->toBe($html);
});

it('keeps a cell the editor added once it has content', function () {
    $document = preserveHtmlDocument('<table><tbody><tr><td colspan="2">A</td></tr><tr><td>B</td></tr></tbody></table>');

    $document['content'][0]['content'][1]['content'][] = [
        'type' => 'tableCell',
        'attrs' => ['htmlPadding' => true],
        'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'C']]]],
    ];

    expect(preserveHtml($document))->toBe('<table><tbody><tr><td colspan="2">A</td></tr><tr><td>B</td><td><p>C</p></td></tr></tbody></table>');
});

it('restores the spans the editor shrinks until they are changed in the editor', function () {
    $html = '<table><tbody><tr><td rowspan="2">A</td><td>B</td></tr><tr><td colspan="2">C</td></tr></tbody></table>';
    $document = preserveHtmlDocument($html);

    $cell = &$document['content'][0]['content'][1]['content'][0];
    $cell['attrs'] = [...$cell['attrs'], 'colspan' => 1, 'htmlSpans' => ['from' => ['colspan' => 2, 'rowspan' => 1], 'to' => ['colspan' => 1, 'rowspan' => 1]]];
    $restored = preserveHtml($document);

    $cell['attrs']['colspan'] = 3;
    unset($cell);

    expect($restored)->toBe($html)
        ->and(preserveHtml($document))->toContain('<td colspan="3">C</td>');
});

it('keeps whitespace that spans a blank line as a line break', function () {
    expect(preserveHtml("<h1>Notice</h1>\n\n<strong>A:</strong> one.\n\n<strong>B:</strong> two.\n\n<p>Three\n  \n four</p>\n\n<p>Five</p>"))
        ->toBe("<h1>Notice</h1><strong>A:</strong> one.\n<strong>B:</strong> two.<p>Three\nfour</p><p>Five</p>");
});

it('leaves the whitespace of preformatted text to Tiptap', function () {
    expect(preserveHtml("<pre><code>a\n\n  b</code></pre>"))->toContain("a\n\n  b");
});

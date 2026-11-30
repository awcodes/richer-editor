<?php

declare(strict_types=1);

use Awcodes\RicherEditor\Support\TableOfContents;

it('renders nothing for content without headings', function () {
    expect(TableOfContents::make('<p>No headings here.</p>')->asHtml())->toBe('')
        ->and(TableOfContents::make('<p>No headings here.</p>')->asArray())->toBe([]);
});

it('renders nothing when every heading is deeper than the max depth', function () {
    expect(TableOfContents::make('<h4>Too deep</h4><p>Body</p>')->asHtml(maxDepth: 3))->toBe('');
});

it('nests headings under the shallowest level', function () {
    expect(TableOfContents::make('<h2>One</h2><h3>One A</h3><h2>Two</h2>')->asHtml())
        ->toBe('<ul><li><a href="#one">One</a></li><ul><li><a href="#one-a">One A</a></li></ul><li><a href="#two">Two</a></li></ul>');
});

it('keeps the list balanced when a deeper heading comes first', function () {
    $html = TableOfContents::make('<h3>Deep</h3><h2>Shallow</h2>')->asHtml();

    expect($html)
        ->toBe('<ul><ul><li><a href="#deep">Deep</a></li></ul><li><a href="#shallow">Shallow</a></li></ul>')
        ->and(substr_count($html, '<ul>'))->toBe(substr_count($html, '</ul>'));
});

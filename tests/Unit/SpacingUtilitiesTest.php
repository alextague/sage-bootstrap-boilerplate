<?php

use function App\add_spacing_utilities;

require_once __DIR__.'/../Stubs/wordpress.php';
require_once __DIR__.'/../../app/spacing-utilities.php';

function spacing_page(string $body, string $head = '<link rel="stylesheet" href="/wp-content/themes/sage-vite/public/build/assets/app-abc123.css">'): string
{
    return "<html><head><title>Test</title>{$head}</head><body>{$body}</body></html>";
}

it('adds the rules a page uses right before the theme stylesheet', function () {
    $html = add_spacing_utilities(spacing_page('<div class="module sage-py-50">'));

    expect($html)->toContain('<title>Test</title><style id="spacing-utilities">.sage-py-50{padding-top:50px!important;padding-bottom:50px!important}</style><link rel="stylesheet"');
});

it('falls back to the end of the head when the stylesheet link is missing', function () {
    $html = add_spacing_utilities(spacing_page('<div class="sage-mt-10">', ''));

    expect($html)->toContain('<style id="spacing-utilities">.sage-mt-10{margin-top:10px!important}</style></head>');
});

it('leaves a page without spacing classes untouched', function () {
    $page = spacing_page('<div class="module text-center">');

    expect(add_spacing_utilities($page))->toBe($page);
});

it('orders rules as _helper.scss does, base rules before each breakpoint', function () {
    $html = add_spacing_utilities(spacing_page(
        '<div class="sage-mb-20 sage-py-lg-80 sage-mx-auto sage-pt-md-10 sage-m-5 sage-mb-5">'
    ));

    preg_match('~<style id="spacing-utilities">(.*?)</style>~', $html, $style);

    expect($style[1])->toBe(
        '.sage-mx-auto{margin-left:auto!important;margin-right:auto!important}'
        .'.sage-m-5{margin:5px!important}'
        .'.sage-mb-5{margin-bottom:5px!important}'
        .'.sage-mb-20{margin-bottom:20px!important}'
        .'@media (min-width:992px){.sage-pt-md-10{padding-top:10px!important}}'
        .'@media (min-width:1200px){.sage-py-lg-80{padding-top:80px!important;padding-bottom:80px!important}}'
    );
});

it('ignores classes outside the generated scale', function () {
    $page = spacing_page('<div class="sage-mb-7 sage-mb-225 sage-pt-auto sage-mb-xxl-20 sage-mb-20-extra">');

    expect(add_spacing_utilities($page))->toBe($page);
});

it('finds classes in single-quoted attributes and lists one rule per class', function () {
    $html = add_spacing_utilities(spacing_page("<p class='sage-pb-30'></p><p class=\"sage-pb-30\"></p>"));

    expect(substr_count($html, '.sage-pb-30{'))->toBe(1);
});

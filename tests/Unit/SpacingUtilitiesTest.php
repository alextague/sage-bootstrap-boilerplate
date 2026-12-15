<?php

use function App\add_spacing_utilities;
use function App\spacing_output_handler;

require_once __DIR__.'/../Stubs/wordpress.php';
require_once __DIR__.'/../../app/spacing-utilities.php';

const SPACING_BUNDLE = '/wp-content/themes/sage-vite/public/build/assets/app-';
const SPACING_THEME_LINK = '<link rel="stylesheet" href="https://example.test/wp-content/themes/sage-vite/public/build/assets/app-abc123.css">';

function spacing_page(string $body, string $head = SPACING_THEME_LINK): string
{
    return "<html><head><title>Test</title>{$head}</head><body>{$body}</body></html>";
}

function spacing_style(string $html): ?string
{
    return preg_match('~<style id="spacing-utilities">(.*?)</style>~', $html, $style) ? $style[1] : null;
}

it('adds the rules a page uses right before the theme stylesheet', function () {
    $html = add_spacing_utilities(spacing_page('<div class="module sage-py-50">'), SPACING_BUNDLE);

    expect($html)->toContain('<title>Test</title><style id="spacing-utilities">.sage-py-50{padding-top:50px!important;padding-bottom:50px!important}</style>'.SPACING_THEME_LINK);
});

it('matches the theme stylesheet, not another Vite build', function () {
    $plugin = '<link rel="stylesheet" href="/wp-content/plugins/foo/build/assets/app-1.css">';
    $html = add_spacing_utilities(spacing_page('<div class="sage-mt-10">', $plugin.SPACING_THEME_LINK), SPACING_BUNDLE);

    expect($html)->toContain($plugin.'<style id="spacing-utilities">');
});

it('skips a preload link for the theme stylesheet', function () {
    $preload = str_replace('rel="stylesheet"', 'rel="preload" as="style"', SPACING_THEME_LINK);
    $html = add_spacing_utilities(spacing_page('<div class="sage-mt-10">', $preload.SPACING_THEME_LINK), SPACING_BUNDLE);

    expect($html)->toContain($preload.'<style id="spacing-utilities">.sage-mt-10{margin-top:10px!important}</style>'.SPACING_THEME_LINK);
});

it('goes before the first stylesheet when the theme link is missing', function () {
    $combined = "<link rel='stylesheet' href='/wp-content/cache/autoptimize/css/autoptimize_1.css'>";
    $html = add_spacing_utilities(spacing_page('<div class="sage-mt-10">', '<meta charset="utf-8">'.$combined), SPACING_BUNDLE);

    expect($html)->toContain('<meta charset="utf-8"><style id="spacing-utilities">.sage-mt-10{margin-top:10px!important}</style>'.$combined);
});

it('goes before the first inline style when the theme link is missing', function () {
    $html = add_spacing_utilities(spacing_page('<div class="sage-mt-10">', '<style>body{margin:0}</style>'), SPACING_BUNDLE);

    expect($html)->toContain('<title>Test</title><style id="spacing-utilities">');
});

it('falls back to the end of the head when it has no styles', function () {
    $html = add_spacing_utilities(spacing_page('<div class="sage-mt-10">', ''), SPACING_BUNDLE);

    expect($html)->toContain('<style id="spacing-utilities">.sage-mt-10{margin-top:10px!important}</style></head>');
});

it('leaves a page without spacing classes untouched', function () {
    $page = spacing_page('<div class="module text-center">');

    expect(add_spacing_utilities($page, SPACING_BUNDLE))->toBe($page);
});

it('orders rules as _helper.scss does, base rules before each breakpoint', function () {
    $html = add_spacing_utilities(spacing_page(
        '<div class="sage-mb-20 sage-py-lg-80 sage-mx-auto sage-pt-md-10 sage-m-5 sage-mb-5">'
    ), SPACING_BUNDLE);

    expect(spacing_style($html))->toBe(
        '.sage-mx-auto{margin-left:auto!important;margin-right:auto!important}'
        .'.sage-m-5{margin:5px!important}'
        .'.sage-mb-5{margin-bottom:5px!important}'
        .'.sage-mb-20{margin-bottom:20px!important}'
        .'@media (min-width:992px){.sage-pt-md-10{padding-top:10px!important}}'
        .'@media (min-width:1200px){.sage-py-lg-80{padding-top:80px!important;padding-bottom:80px!important}}'
    );
});

it('ignores classes outside the generated scale', function () {
    $page = spacing_page('<div class="sage-mb-7 sage-mb-225 sage-pt-auto sage-mb-xxl-20 sage-mb-20-extra sage-mt-05 sage-pb-010">');

    expect(add_spacing_utilities($page, SPACING_BUNDLE))->toBe($page);
});

it('finds classes in single-quoted attributes and lists one rule per class', function () {
    $html = add_spacing_utilities(spacing_page("<p class='sage-pb-30'></p><p class=\"sage-pb-30\"></p>"), SPACING_BUNDLE);

    expect(substr_count($html, '.sage-pb-30{'))->toBe(1);
});

it('holds flushed output until the page is complete', function () {
    $handler = spacing_output_handler(SPACING_BUNDLE);
    $page = spacing_page('<div class="sage-pt-20"></div><footer class="sage-pb-40"></footer>');
    [$first, $rest] = [substr($page, 0, 80), substr($page, 80)];

    $sent = $handler($first, PHP_OUTPUT_HANDLER_START | PHP_OUTPUT_HANDLER_FLUSH);
    $sent .= $handler($rest, PHP_OUTPUT_HANDLER_FINAL);

    $style = '<style id="spacing-utilities">.sage-pt-20{padding-top:20px!important}.sage-pb-40{padding-bottom:40px!important}</style>';

    expect($sent)->toBe(str_replace(SPACING_THEME_LINK, $style.SPACING_THEME_LINK, $page));
});

it('drops output that is cleaned and keeps what was flushed before it', function () {
    $handler = spacing_output_handler(SPACING_BUNDLE);

    $sent = $handler('<html><head>'.SPACING_THEME_LINK.'</head><body>', PHP_OUTPUT_HANDLER_START | PHP_OUTPUT_HANDLER_FLUSH);
    $sent .= $handler('<p class="sage-mt-50">discarded</p>', PHP_OUTPUT_HANDLER_CLEAN);
    $sent .= $handler('<p class="sage-mt-10">kept</p></body></html>', PHP_OUTPUT_HANDLER_FINAL);

    expect($sent)->not->toContain('discarded')
        ->and(spacing_style($sent))->toBe('.sage-mt-10{margin-top:10px!important}');
});

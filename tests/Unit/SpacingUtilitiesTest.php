<?php

namespace Tests\Unit\SpacingUtilities;

use function App\add_spacing_utilities;
use function App\spacing_output_handler;

require_once __DIR__.'/../Stubs/wordpress.php';
require_once __DIR__.'/../../app/spacing-utilities.php';

const BUNDLE = '/wp-content/themes/sage-vite/public/build/assets/app-';
const THEME_LINK = '<link rel="stylesheet" href="https://example.test/wp-content/themes/sage-vite/public/build/assets/app-abc123.css">';

function page(string $body, string $head = THEME_LINK): string
{
    return "<html><head><title>Test</title>{$head}</head><body>{$body}</body></html>";
}

function style(string $html): ?string
{
    return preg_match('~<style id="spacing-utilities">(.*?)</style>~', $html, $style) ? $style[1] : null;
}

function add(string $html): string
{
    return add_spacing_utilities($html, BUNDLE);
}

it('adds the rules a page uses right before the theme stylesheet', function () {
    expect(add(page('<div class="module sage-py-50">')))
        ->toContain('<title>Test</title><style id="spacing-utilities">.sage-py-50{padding-top:50px!important;padding-bottom:50px!important}</style>'.THEME_LINK);
});

it('matches the theme stylesheet, not another Vite build', function () {
    $plugin = '<link rel="stylesheet" href="/wp-content/plugins/foo/build/assets/app-1.css">';

    expect(add(page('<div class="sage-mt-10">', $plugin.THEME_LINK)))->toContain($plugin.'<style id="spacing-utilities">');
});

it('skips a preload link for the theme stylesheet, even one that becomes a stylesheet on load', function () {
    $preload = str_replace('rel="stylesheet"', 'rel="preload" as="style" onload="this.rel=\'stylesheet\'"', THEME_LINK);

    expect(add(page('<div class="sage-mt-10">', $preload.THEME_LINK)))
        ->toContain($preload.'<style id="spacing-utilities">.sage-mt-10{margin-top:10px!important}</style>'.THEME_LINK);
});

it('ignores stylesheets inside noscript, comments and scripts', function () {
    $inert = '<noscript>'.THEME_LINK.'</noscript><!-- <style>x{}</style> --><script>var s = "<style>";</script>';

    expect(add(page('<div class="sage-mt-10">', $inert.THEME_LINK)))
        ->toContain($inert.'<style id="spacing-utilities">.sage-mt-10{margin-top:10px!important}</style>'.THEME_LINK);
});

it('goes before the first stylesheet when the theme link is missing', function () {
    $other = "<link rel='stylesheet' href='/wp-content/plugins/foo/style.css'>";

    expect(add(page('<div class="sage-mt-10">', '<meta charset="utf-8">'.$other)))
        ->toContain('<meta charset="utf-8"><style id="spacing-utilities">.sage-mt-10{margin-top:10px!important}</style>'.$other);
});

it('goes before the first inline style when the theme link is missing', function () {
    expect(add(page('<div class="sage-mt-10">', '<style>body{margin:0}</style>')))
        ->toContain('<title>Test</title><style id="spacing-utilities">');
});

it('falls back to the end of the head when it has no styles', function () {
    expect(add(page('<div class="sage-mt-10">', '')))
        ->toContain('<style id="spacing-utilities">.sage-mt-10{margin-top:10px!important}</style></head>');
});

it('finds the real end of the head when a script contains </head>', function () {
    $script = '<script>document.write("</head>");</script>';

    expect(add(page('<div class="sage-mt-10">', $script.THEME_LINK)))
        ->toContain($script.'<style id="spacing-utilities">.sage-mt-10{margin-top:10px!important}</style>'.THEME_LINK);
});

it('leaves a page without spacing classes untouched', function () {
    $page = page('<div class="module text-center">');

    expect(add($page))->toBe($page);
});

it('leaves a page that already has the spacing rules untouched', function () {
    $page = add(page('<div class="sage-mt-10">'));

    expect(add($page))->toBe($page);
});

it('still adds the rules when the body mentions the spacing style', function () {
    $html = add(page('<code>&lt;style id="spacing-utilities"&gt;</code><div class="sage-mt-10">'));

    expect(style($html))->toBe('.sage-mt-10{margin-top:10px!important}');
});

it('does not mistake custom elements or an empty comment for inert blocks', function () {
    $head = '<template-x></template-x><script-loader></script-loader><!-->'.THEME_LINK;
    $html = add(page('<div class="sage-mt-10"><template>x</template><script>y</script>-->', $head));

    expect($html)->toContain('<!--><style id="spacing-utilities">.sage-mt-10{margin-top:10px!important}</style>'.THEME_LINK);
});

it('leaves HTML that does not hold the start of the head untouched', function () {
    $tail = THEME_LINK.'</head><body><div class="sage-mt-10"></div></body></html>';

    expect(add($tail))->toBe($tail);
});

it('orders rules as _helper.scss does, base rules before each breakpoint', function () {
    expect(style(add(page('<div class="sage-mb-20 sage-py-lg-80 sage-mx-auto sage-pt-md-10 sage-m-5 sage-mb-5">'))))->toBe(
        '.sage-mx-auto{margin-left:auto!important;margin-right:auto!important}'
        .'.sage-m-5{margin:5px!important}'
        .'.sage-mb-5{margin-bottom:5px!important}'
        .'.sage-mb-20{margin-bottom:20px!important}'
        .'@media (min-width:992px){.sage-pt-md-10{padding-top:10px!important}}'
        .'@media (min-width:1200px){.sage-py-lg-80{padding-top:80px!important;padding-bottom:80px!important}}'
    );
});

it('ignores classes outside the generated scale', function () {
    $page = page('<div class="sage-mb-7 sage-mb-225 sage-pt-auto sage-mb-xxl-20 sage-mb-20-extra sage-mt-05 sage-pb-010">');

    expect(add($page))->toBe($page);
});

it('reads single-quoted and unquoted classes, one rule per class', function () {
    expect(style(add(page("<p class='sage-pb-30 text-center'></p><p class=\"sage-pb-30\"></p><p class=sage-mt-10></p>"))))
        ->toBe('.sage-pb-30{padding-bottom:30px!important}.sage-mt-10{margin-top:10px!important}');
});

it('reads a class attribute with no space before it', function () {
    expect(style(add(page('<div id="a"class="sage-mt-10">'))))->toBe('.sage-mt-10{margin-top:10px!important}');
});

it('reads a class attribute with spaces around the equals sign', function () {
    expect(style(add(page("<div class = \"sage-mt-10\"></div><p class=\n'sage-pb-30'></p>"))))
        ->toBe('.sage-pb-30{padding-bottom:30px!important}.sage-mt-10{margin-top:10px!important}');
});

it('ignores attributes that only end in class', function () {
    $page = page('<div data-class="sage-mt-10">');

    expect(add($page))->toBe($page);
});

it('adds the rules to a page sent in one piece', function () {
    $handler = spacing_output_handler(BUNDLE);

    expect(style($handler(page('<div class="sage-mt-10">'))))->toBe('.sage-mt-10{margin-top:10px!important}');
});

it('adds nothing when a flush splits the head, and never adds the rules twice', function () {
    $handler = spacing_output_handler(BUNDLE);
    $page = page('<div class="sage-mt-10"></div><script>var end = "</head>";</script>', THEME_LINK.'<script>var s = "');
    $cut = strpos($page, '<script>var s = "') + 17;

    $sent = $handler(substr($page, 0, $cut)).$handler(substr($page, $cut));
    $sent .= $handler('<div class="sage-mb-20"></div></head>');

    expect($sent)->toBe(substr($page, 0, $cut).substr($page, $cut).'<div class="sage-mb-20"></div></head>');
});

it('adds the rules to a page printed after the buffer was cleaned', function () {
    $handler = spacing_output_handler(BUNDLE);

    $handler(page('<div class="sage-mb-20">'), PHP_OUTPUT_HANDLER_START | PHP_OUTPUT_HANDLER_CLEAN);

    expect(style($handler(page('<div class="sage-mt-10">'), PHP_OUTPUT_HANDLER_FINAL)))
        ->toBe('.sage-mt-10{margin-top:10px!important}');
});

it('adds the rules after a real ob_clean()', function () {
    ob_start();
    ob_start(spacing_output_handler(BUNDLE));
    echo page('<div class="sage-mb-20">');
    ob_clean();
    echo page('<div class="sage-mt-10">');
    ob_end_flush();

    expect(style(ob_get_clean()))->toBe('.sage-mt-10{margin-top:10px!important}');
});

it('passes chunks after the head through untouched', function () {
    $handler = spacing_output_handler(BUNDLE);
    $head = '<html><head>'.THEME_LINK.'</head><body><div class="sage-mt-10">';

    $first = $handler($head);
    $rest = $handler('<p class="sage-mb-20"></p></head></body></html>');

    expect(style($first))->toBe('.sage-mt-10{margin-top:10px!important}')
        ->and($rest)->toBe('<p class="sage-mb-20"></p></head></body></html>');
});

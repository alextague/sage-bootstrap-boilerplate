<?php

/**
 * Spacing utilities on demand.
 *
 * Editors can type the sage-[m|p][t|b|l|r|x|y]-[breakpoint-]size spacing
 * classes into a module's Custom Classes field or into editor content, as the
 * Modules docs describe. PurgeCSS only sees the theme's own files, so the build
 * drops any of these classes the templates don't use, and the full scale is too
 * large to ship on every page.
 *
 * Instead, this reads the finished page, finds the spacing classes it uses, and
 * adds just those rules in a <style> right before the theme stylesheet. This is
 * their only source: postcss.config.js blocklists them from the bundle. The
 * rules match resources/css/common/_helper.scss exactly, in the same order, and
 * _helper.scss comes first in app.scss (after the @font-face rules), so they sit
 * at the same point in the cascade: Bootstrap utilities and module rules after
 * them still win. Keep the two in step.
 *
 * Markup loaded later with JavaScript (an AJAX filter that fetches another
 * page, for example) has to bring that page's <style id="spacing-utilities">
 * along with it.
 */

namespace App;

add_action('template_redirect', function () {
    if (is_admin() || is_feed() || wp_doing_ajax() || wp_is_json_request() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return;
    }

    $bundle = (string) wp_parse_url(get_template_directory_uri().'/public/build/assets/app-', PHP_URL_PATH);

    // The handler sees the whole page unless something flushes or ends this
    // buffer early; then only the classes printed before that point get rules.
    // Holding the output back instead would lose it if the buffer were later
    // cleaned, so it's passed through
    ob_start(fn (string $html) => add_spacing_utilities($html, $bundle));
}, 1);

/**
 * Adds the rules for the page's spacing classes right before the theme
 * stylesheet, whose URL path starts with $bundle.
 */
function add_spacing_utilities(string $html, string $bundle): string
{
    // Comments, scripts, <noscript> and <template> can hold text that looks
    // like a tag (a </head> in a script string, a stylesheet in <noscript>);
    // blank them out, keeping offsets, before looking for where to insert
    $markup = blank_inert_html($html);
    $head = stripos($markup, '</head>');

    if ($head === false || stripos($html, 'id="spacing-utilities"') !== false) {
        return $html;
    }

    $used = [];
    preg_match_all('/\sclass=(?:(["\'])(.*?)\1|([^\s"\'>]+))/is', $html, $attrs, PREG_SET_ORDER);
    foreach ($attrs as $attr) {
        foreach (preg_split('/\s+/', $attr[3] ?? $attr[2]) as $class) {
            if (preg_match('/^sage-([mp])([xytblr]?)-(?:(sm|md|lg|xl)-)?(0|[1-9]\d*|auto)$/', $class, $m)) {
                $used[$class] = $m;
            }
        }
    }

    $css = spacing_utility_css($used);

    if ($css === '') {
        return $html;
    }

    // Before the theme stylesheet, where _helper.scss sits in the cascade. If
    // that link isn't there, before the first stylesheet, so the rules still
    // come before the theme's; the end of the <head> only when it has no styles
    $inHead = substr($markup, 0, $head);
    $stylesheet = '<link\b(?=[^>]*\srel=["\']?stylesheet\b)[^>]*';
    $theme = '~'.$stylesheet.'\shref=["\']?(?:https?:)?(?://[^/"\'\s>]+)?'.preg_quote($bundle, '~').'[^>]*>~i';
    $anyStyle = '~'.$stylesheet.'>|<style\b~i';

    if (preg_match($theme, $inHead, $match, PREG_OFFSET_CAPTURE) || preg_match($anyStyle, $inHead, $match, PREG_OFFSET_CAPTURE)) {
        $at = $match[0][1];
    } else {
        $at = $head;
    }

    return substr_replace($html, '<style id="spacing-utilities">'.$css.'</style>', $at, 0);
}

/**
 * The HTML with comments and <script>, <noscript> and <template> elements
 * replaced by spaces of the same length.
 */
function blank_inert_html(string $html): string
{
    return preg_replace_callback(
        '~<!--.*?-->|<(script|noscript|template)\b[^>]*>.*?</\1\s*>~is',
        fn ($block) => str_repeat(' ', strlen($block[0])),
        $html
    ) ?? $html;
}

/**
 * Rules for the given classes, ordered as _helper.scss orders them.
 *
 * @param  array<string, array<int, string>>  $used  class => [class, m|p, side, breakpoint, size]
 */
function spacing_utility_css(array $used): string
{
    $breakpoints = ['' => null, 'sm' => 768, 'md' => 992, 'lg' => 1200, 'xl' => 1440];
    // _helper.scss order within each breakpoint
    $order = ['m', 'p', 'mx', 'px', 'my', 'py', 'pl', 'pr', 'pt', 'pb', 'ml', 'mr', 'mt', 'mb'];
    $sides = ['' => [''], 'x' => ['-left', '-right'], 'y' => ['-top', '-bottom'], 't' => ['-top'], 'b' => ['-bottom'], 'l' => ['-left'], 'r' => ['-right']];

    $groups = [];
    foreach ($used as $class => [, $type, $side, $bp, $size]) {
        $isAuto = $size === 'auto';
        // Only the scale _helper.scss generates: 0–220 in steps of 5, and mx-auto
        if ($isAuto ? $type.$side !== 'mx' : ((int) $size > 220 || (int) $size % 5)) {
            continue;
        }

        $property = $type === 'm' ? 'margin' : 'padding';
        $value = $isAuto ? 'auto' : $size.'px';
        $declarations = implode(';', array_map(fn ($suffix) => "{$property}{$suffix}:{$value}!important", $sides[$side]));
        // mx-auto comes first in each breakpoint, then the numbered loops
        $rank = $isAuto ? -1 : array_search($type.$side, $order, true);
        $groups[$bp][] = [$rank, (int) $size, ".{$class}{{$declarations}}"];
    }

    $css = '';
    foreach ($breakpoints as $bp => $minWidth) {
        if (empty($groups[$bp])) {
            continue;
        }

        usort($groups[$bp], fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $rules = implode('', array_column($groups[$bp], 2));
        $css .= $minWidth ? "@media (min-width:{$minWidth}px){{$rules}}" : $rules;
    }

    return $css;
}

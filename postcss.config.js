// Configure PurgeCSS and safelist
//
// PurgeCSS runs only in `npm run build`, so anything it strips works in
// `npm run dev` and breaks in production. It keeps a selector only when every
// class, tag and attribute in it appears, written out in full, in one of the
// content files below. Two things follow:
// - Never build a styled class name from a variable (`foo--{{ $size }}`,
//   `is-${state}`): print the full name for each option, or pass the value as a
//   CSS variable (`style="--columns: 3"`)
// - Anything that only exists in the database (classes editors type, tags in
//   post content, widget markup) needs a safelist entry
import { createRequire } from 'module';
import purgecssWordPress from 'purgecss-with-wordpress';
import autoprefixer from 'autoprefixer';

const require = createRequire(import.meta.url);
const purgecssPlugin = require('@fullhuman/postcss-purgecss').default || require('@fullhuman/postcss-purgecss');
const isBuild = process.argv.includes('build');

export default {
  plugins: [
    ...(isBuild ? [
      purgecssPlugin({
        content: [
          './app/**/*.php',
          './resources/views/**/*.php',
          './resources/js/**/*.js',
          './node_modules/@fancyapps/ui/dist/fancybox/fancybox.css',
          // Bootstrap's JS adds classes at runtime (show, collapsing,
          // offcanvas-backdrop, modal-open…). These are the components a site
          // usually imports; add carousel, popover, scrollspy, toast or tooltip
          // here if you import one (tooltip and popover also need
          // util/sanitizer.js and util/template-factory.js)
          './node_modules/bootstrap/js/dist/{base-component,alert,button,collapse,dropdown,modal,offcanvas,tab}.js',
          './node_modules/bootstrap/js/dist/util/{backdrop,component-functions,focustrap,index,scrollbar}.js',
        ],
        defaultExtractor: content => content.match(/[\w-/:]+(?<!:)/g) || [],
        safelist: [
          ...purgecssWordPress.safelist,
          // The WordPress preset above leaves out aligncenter, and the Recent
          // Posts widget prints post-date
          'aligncenter',
          'post-date',
          // Tags that exist only in editor content (posts, WYSIWYG fields)
          'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'cite', 'pre', 'code', 'kbd', 'samp', 'iframe', 'embed',
          'object', 'video', 'audio', 'figure', 'figcaption', 'table', 'caption',
          'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'hr', 'dl', 'dt', 'dd',
          'sub', 'sup', 'abbr', 'mark', 'small', 'del', 'ins', 's', 'u', 'address',
          // Bootstrap's dropdown sets data-bs-popper from parts, so the full
          // name is never in its source
          /data-bs-popper/,
          /svg.*/,
          /axis-.*/,
          /splide/,
          /hamburger/,
          /headroom/,
          /gform.*/,
          /gfield.*/,
          // Theme color utilities generated from $colors-map, so class names can be built dynamically
          /^color-/,
          /^(?!form-control-color$).+-color$/,
          /^bg-color-/,
          /^border-color-/,
        ],
        // Spacing utilities come only from app/spacing-utilities.php, which adds
        // the ones each page uses where _helper.scss sits in the cascade. A
        // second copy here would come later and change which utility wins
        blocklist: [/^sage-[mp][xytblr]?-(?:(?:sm|md|lg|xl)-)?(?:\d+|auto)$/],
      }),
    ] : []),
    autoprefixer,
  ],
};

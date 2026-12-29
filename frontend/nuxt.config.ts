import { fileURLToPath } from 'node:url'
import { appPackages } from './scripts/app-packages.mjs'
import { resolveIconSource } from './scripts/icon-source.mjs'
import { filledTextsPlugin, interfaceLocales, readLocales } from './scripts/locales.mjs'

// Icons: Font Awesome Pro "Duotone Light" from frontend/vendor (private repository, `npm run icons:fetch`), else
// Font Awesome Free. The source and the style are decided in scripts/icon-source.mjs. A deployment sets
// ICONS_REQUIRE_PRO=1 and stops here when the Pro icons are missing.
const iconSource = resolveIconSource(fileURLToPath(new URL('.', import.meta.url)), { requirePro: process.env.ICONS_REQUIRE_PRO === '1' })

// The Markdown view of a planer file is the one of tools/planer (docs/auftrag-m4.md §7): only
// modules without node: imports (render-planer, planer-words) are used in the browser.
const planerCore = fileURLToPath(new URL('../tools/planer/core', import.meta.url))

// The languages of the interface; one without its file in i18n/locales is left out.
const localeList = readLocales()
const { locales, missing: missingLocales } = interfaceLocales(
  localeList,
  fileURLToPath(new URL('./i18n/locales', import.meta.url)),
  { drafts: process.env.NODE_ENV === 'development' }
)
if (missingLocales.length > 0) {
  console.warn(`Languages without texts in i18n/locales, left out: ${missingLocales.join(', ')}`)
}

// https://nuxt.com/docs/api/configuration/nuxt-config
export default defineNuxtConfig({
  // The browser tests (frontend/e2e) run their own dev server next to the one of the developer: another build
  // folder, so the two do not overwrite each other. Not set otherwise.
  ...(process.env.NUXT_BUILD_DIR ? { buildDir: process.env.NUXT_BUILD_DIR } : {}),

  // The layers of the kit (docs/kit-landkarte.md): the base (shell, registered menus) and the address book.
  extends: ['./layers/core', './layers/addressbook'],

  modules: [
    '@nuxt/eslint',
    '@nuxt/fonts',
    '@nuxtjs/i18n'
  ],

  // Single-page app: built with "nuxt generate" to static files, because
  // the hosting (a web host) runs PHP only. All data comes from the API.
  ssr: false,

  // Off for good (Entscheid Oliver, 26.11.2026): nobody uses it, and its bar covers the middle of the pictures.
  devtools: { enabled: false },

  app: {
    head: {
      // Icons, manifest and bar colour (Auftrag 108). Static here, so they are in the HTML before the app starts (login page,
      // «Add to Home Screen»). Source: design/app-icon/README.md.
      link: [
        { rel: 'icon', href: '/favicon.ico', sizes: '48x48' },
        { rel: 'icon', href: '/favicon.svg', type: 'image/svg+xml' },
        { rel: 'apple-touch-icon', href: '/apple-touch-icon.png' },
        { rel: 'manifest', href: '/site.webmanifest' }
      ],
      // Bar colour: the grays of the theme «Matter» (--wa-color-gray-95 light, --wa-color-gray-10 dark), like the page.
      // site.webmanifest has one colour per field and takes the light one (tests/unit/manifest.test.ts).
      meta: [
        { name: 'theme-color', content: '#f4f3f4', media: '(prefers-color-scheme: light)' },
        { name: 'theme-color', content: '#1f1d22', media: '(prefers-color-scheme: dark)' }
      ],
      script: [
        {
          // Dark or light before the app starts (same rule as
          // composables/useColorScheme.ts), so a dark page does not flash white.
          tagPosition: 'head',
          innerHTML: `(function(){try{var p=localStorage.getItem('color-mode')||localStorage.getItem('nuxt-color-mode')||'system';var d=p==='dark'||(p!=='light'&&window.matchMedia('(prefers-color-scheme: dark)').matches);document.documentElement.classList.add(d?'wa-dark':'wa-light')}catch(e){}})()`
        }
      ]
    }
  },

  // Web Awesome (theme, native styles, utilities), then the own styles.
  css: ['~/assets/css/webawesome.css', '~/assets/css/base.css', '~/assets/css/rich-text.css', '~/assets/css/animations.css', '~/assets/css/status.css', '#layers/core/app/assets/css/zen.css', '~/assets/css/zen-planner.css'],

  // Web Awesome components are custom elements (wa-*), not Vue components.
  vue: {
    compilerOptions: {
      isCustomElement: tag => tag.startsWith('wa-')
    }
  },

  runtimeConfig: {
    public: {
      // Address of the Laravel backend; set it with NUXT_PUBLIC_API_BASE. Empty: the development server uses the
      // host of the page with port 8000, a build falls back to http://localhost:8000 (utils/api-base.ts).
      apiBase: '',
      // Version and style of the icon files (part of the icon URLs, see scripts/icon-source.mjs).
      iconVersion: iconSource.version,
      iconStyle: iconSource.style
    }
  },
  alias: {
    '#planer-core': planerCore
  },

  // Development server (not used by "nuxt generate" and never in production): reachable from the local
  // network, for example from a tablet at http://<IP of the Mac>:3000.
  devServer: {
    host: '0.0.0.0',
    port: 3000
  },

  compatibilityDate: '2026-06-30',

  nitro: {
    // The icon SVGs (/icons/<version>/<style>/<name>.svg), loaded one by one on demand by <ItemIcon> (icons chosen in
    // the app are stored as names, so they are not known at build time), and the search catalogue of the icon picker
    // (/icons/<version>/catalog.json). The version is in the URL, so the files may be cached for a long time.
    publicAssets: iconSource.assets.map(asset => ({ ...asset, maxAge: 60 * 60 * 24 * 365 }))
  },

  vite: {
    plugins: [filledTextsPlugin()],
    server: {
      fs: { allow: ['..'] },
      // The dev server answers to the IP of the Mac too (Vite blocks unknown host names otherwise).
      allowedHosts: true
    },
    // All packages at the start, not on the first visit of a page (see scripts/app-packages.mjs).
    optimizeDeps: { include: appPackages(fileURLToPath(new URL('./app', import.meta.url)), fileURLToPath(new URL('./layers', import.meta.url))) }
  },

  hooks: {
    // The theme "Matter" loads its fonts from fonts.bunny.net. The app makes
    // no requests to third parties, so that @import is dropped after
    // postcss-import has inlined the theme; @nuxt/fonts serves the fonts
    // instead (see "fonts" below).
    'vite:extendConfig'(config) {
      const plugins = (config.css as { postcss?: { plugins?: unknown } } | undefined)?.postcss?.plugins
      if (!Array.isArray(plugins)) {
        throw new TypeError('Unexpected PostCSS config: cannot drop the external font import of the Web Awesome theme.')
      }
      plugins.push({
        postcssPlugin: 'webawesome-no-external-fonts',
        AtRule: {
          import(node: { params: string, remove: () => void }) {
            if (node.params.includes('fonts.bunny.net')) node.remove()
          }
        }
      })
    }
  },

  eslint: {
    config: {
      stylistic: {
        commaDangle: 'never',
        braceStyle: '1tbs'
      }
    }
  },

  // Fonts of the Web Awesome theme Matter (see the font tokens in its CSS).
  // @nuxt/fonts downloads them at build time and serves them from the app,
  // so the browser makes no requests to a font provider.
  fonts: {
    families: [
      { name: 'Wix Madefor Text', global: true, weights: [400, 500, 600, 700, 800], styles: ['normal', 'italic'] },
      { name: 'Roboto Mono', global: true, weights: [400, 500, 700], styles: ['normal', 'italic'] },
      { name: 'Roboto Serif', global: true, weights: [400, 700], styles: ['normal', 'italic'] }
    ]
  },

  i18n: {
    // One list for backend, frontend and manual: config/locales.json (docs/languages.md).
    locales,
    // A layer may bring texts in more languages than the app offers.
    bundle: { onlyLocales: locales.map(locale => locale.code) },
    defaultLocale: localeList.default,
    // No locale in the URL: the links in the mails (/invitation, /reset-password,
    // /projects/:id/kanban) must work as they are.
    strategy: 'no_prefix',
    detectBrowserLanguage: {
      useCookie: true,
      cookieKey: 'locale',
      fallbackLocale: localeList.default
    }
  }
})

import { defineConfig } from 'vite'
import tailwindcss from '@tailwindcss/vite'
import { createHash } from 'node:crypto'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

/**
 * Strip CSS imports from the ES bundle so browsers can load vellum.js
 * without a CSS module loader. CSS is shipped as a separate file.
 */
function stripCssImports() {
  return {
    name: 'vellum-strip-css-imports',
    generateBundle(_options, bundle) {
      for (const chunk of Object.values(bundle)) {
        if (chunk.type === 'chunk') {
          chunk.code = chunk.code.replace(/import\s*["'][^"']+\.css["'];?\n?/g, '')
        }
      }
    },
  }
}

/**
 * Version the font URLs in vellum.css the way Assets versions the other files,
 * so the layout's preload matches it, and ship the font's licence beside it.
 */
function interFont() {
  const fonts = ['inter-latin-wght-normal.woff2', 'inter-latin-ext-wght-normal.woff2']

  return {
    name: 'vellum-inter-font',
    enforce: 'post',
    generateBundle(_options, bundle) {
      const css = bundle['vellum.css']

      for (const font of fonts) {
        const file = bundle[font]

        if (!file || !css) {
          this.error(`${font} or vellum.css missing from the build`)
        }

        const hash = createHash('md5').update(file.source).digest('hex').slice(0, 8)
        css.source = String(css.source).replaceAll(font, `${font}?v=${hash}`)
      }

      this.emitFile({
        type: 'asset',
        fileName: 'inter-LICENSE.txt',
        source: readFileSync(resolve(__dirname, 'node_modules/@fontsource-variable/inter/LICENSE')),
      })
    },
  }
}

export default defineConfig({
  // Relative URLs in vellum.css, so the font resolves wherever the CSS is served.
  base: './',
  plugins: [tailwindcss(), stripCssImports(), interFont()],
  resolve: {
    alias: {
      // Prefer pre-minified ESM entry points so the main gzip budget stays lean.
      alpinejs: resolve(__dirname, 'node_modules/alpinejs/dist/module.esm.min.js'),
      '@alpinejs/collapse': resolve(__dirname, 'node_modules/@alpinejs/collapse/dist/module.esm.min.js'),
    },
  },
  build: {
    outDir: 'resources/dist',
    emptyOutDir: true,
    minify: 'esbuild',
    target: 'es2020',
    cssMinify: true,
    assetsInlineLimit: 0,
    rollupOptions: {
      input: resolve(__dirname, 'resources/js/vellum.js'),
      output: {
        format: 'es',
        entryFileNames: 'vellum.js',
        chunkFileNames: 'chunk-[name].js',
        assetFileNames: (assetInfo) => {
          if (assetInfo.name && assetInfo.name.endsWith('.css')) {
            return 'vellum.css'
          }

          return assetInfo.name ?? 'asset-[name][extname]'
        },
      },
    },
  },
})

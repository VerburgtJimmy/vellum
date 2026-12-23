import Alpine from 'alpinejs'
import collapse from '@alpinejs/collapse'
import '../css/vellum.css'
import { prefetch, prefetchHover } from './prefetch.js'
import { vellumScrollSpy } from './scrollspy.js'
import { initCards } from './cards.js'
import { initCodeScroll } from './code-scroll.js'
import { initCopyButtons } from './copy.js'
import { initPageMeta } from './page-meta.js'
import { initSidebar } from './sidebar.js'
import { initSteps } from './steps.js'
import { initTables } from './tables.js'
import { initImageZoom } from './zoom.js'
import { english, t, tc } from './strings.js'
import { code, page, search, sidebar, toc } from './strings.en.json'
import { applyTheme, getStoredTheme, initTheme, resolveTheme } from './theme.js'

english({ code, page, search, sidebar, toc })

window.VellumTheme = { applyTheme, getStoredTheme, initTheme, resolveTheme }
window.VellumPrefetch = { prefetch }

let searchModulePromise = null
let anchorModulePromise = null
let focusModulePromise = null

/**
 * Lazily load the search chunk on first open.
 */
window.VellumSearch = {
  load() {
    if (searchModulePromise) {
      return searchModulePromise
    }

    const url = document.documentElement.dataset.vellumSearch
    if (!url) {
      return Promise.reject(new Error('Missing data-vellum-search URL on <html>'))
    }

    searchModulePromise = import(/* @vite-ignore */ url)
    return searchModulePromise
  },
}

/**
 * Lazily load @alpinejs/anchor (+ floating-ui) on first popover/tooltip use.
 */
window.VellumAnchor = {
  load() {
    if (anchorModulePromise) {
      return anchorModulePromise
    }

    const url = document.documentElement.dataset.vellumAnchor
    if (!url) {
      return Promise.reject(new Error('Missing data-vellum-anchor URL on <html>'))
    }

    anchorModulePromise = import(/* @vite-ignore */ url).then((mod) => {
      mod.registerAnchor(window.Alpine)
      return mod
    })

    return anchorModulePromise
  },
}

/**
 * Lazily load @alpinejs/focus on first dialog open.
 */
window.VellumFocus = {
  load() {
    if (focusModulePromise) {
      return focusModulePromise
    }

    const url = document.documentElement.dataset.vellumFocus
    if (!url) {
      return Promise.reject(new Error('Missing data-vellum-focus URL on <html>'))
    }

    focusModulePromise = import(/* @vite-ignore */ url).then((mod) => {
      mod.registerFocus(window.Alpine)
      return mod
    })

    return focusModulePromise
  },
}

/**
 * Thin popover stub; real positioning runs after the anchor chunk loads.
 */
function vellumPopover(initialOpen = false) {
  return {
    open: initialOpen,
    async ensureAnchor() {
      await window.VellumAnchor.load()
    },
    async toggle() {
      await this.ensureAnchor()
      this.open = !this.open
    },
    close() {
      this.open = false
    },
  }
}

/**
 * Thin tooltip stub; loads the anchor chunk on first pointer/focus.
 */
function vellumTooltip(delay = 300) {
  return {
    open: false,
    timer: null,
    async ensureAnchor() {
      await window.VellumAnchor.load()
    },
    async show() {
      await this.ensureAnchor()
      clearTimeout(this.timer)
      this.timer = setTimeout(() => {
        this.open = true
      }, delay)
    },
    hide() {
      clearTimeout(this.timer)
      this.timer = null
      this.open = false
    },
  }
}

/**
 * Dialog stub; loads focus trap before mounting the teleported panel.
 */
function vellumDialog(initialOpen = false) {
  return {
    open: initialOpen,
    entered: false,
    closeTimer: null,
    motionToken: 0,
    async ensureFocus() {
      await window.VellumFocus.load()
    },
    isSheet() {
      return this.$el?.getAttribute('data-vellum-dialog-variant') === 'sheet'
    },
    motionMs() {
      if (!this.isSheet()) {
        return 0
      }

      if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return 0
      }

      return 280
    },
    async show() {
      await this.ensureFocus()
      clearTimeout(this.closeTimer)
      this.closeTimer = null
      this.open = true
      const wait = this.motionMs()
      this.entered = wait === 0
      if (this.entered) {
        return
      }

      const token = ++this.motionToken
      this.$nextTick(() => {
        requestAnimationFrame(() => {
          requestAnimationFrame(() => {
            if (this.motionToken !== token || !this.open) {
              return
            }
            this.entered = true
          })
        })
      })
    },
    close() {
      this.motionToken += 1
      this.entered = false
      const wait = this.motionMs()
      if (wait === 0) {
        this.open = false
        return
      }

      clearTimeout(this.closeTimer)
      this.closeTimer = setTimeout(() => {
        this.open = false
        this.closeTimer = null
      }, wait)
    },
    destroy() {
      clearTimeout(this.closeTimer)
    },
  }
}

/**
 * Search hotkey root: Cmd/Ctrl+K in capture phase so the browser does not steal it.
 */
/**
 * A static export rewrites the links in its HTML to wherever the site is
 * hosted, which may be under a path such as /handbook/. It cannot rewrite a URL
 * inside script data or inside the index, so an exported page takes the index
 * URL, and the base its results link to, from attributes the export did rewrite.
 *
 * @param {{static?: boolean, prefix?: string, answers: string}} urls
 */
function exportedUrls(urls) {
  const root = urls.static ? document.querySelector('[data-vellum-search-url]') : null

  if (!root) {
    return { ...urls, link: (url) => url }
  }

  const prefix = urls.prefix ?? ''
  const home = root.dataset.vellumSearchHome ?? prefix

  return {
    ...urls,
    answers: root.dataset.vellumSearchUrl ?? urls.answers,
    link: (url) => (url.startsWith(prefix) ? home + url.slice(prefix.length) : url),
  }
}

/**
 * The search dialog: loads the search index on first open, then ranks in the
 * browser. The ranker itself lives in the search chunk, out of Alpine's
 * reactive state.
 *
 * @param {{driver: string, answers: string, scout: string|null, static?: boolean, prefix?: string}} given
 */
const RECENT_KEY = 'vellum-search-recent'
const RECENT_LIMIT = 5

/** The results this reader opened last, newest first, kept in their browser. */
function readRecent() {
  try {
    const list = JSON.parse(window.localStorage.getItem(RECENT_KEY) ?? '[]')

    return Array.isArray(list)
      ? list.filter((hit) => typeof hit?.url === 'string' && typeof hit?.title === 'string').slice(0, RECENT_LIMIT)
      : []
  } catch {
    return []
  }
}

function vellumSearchDialog(given) {
  const urls = exportedUrls(given)

  return {
    query: '',
    results: [],
    showingRecent: false,
    active: 0,
    status: t('search.status.type'),
    loading: false,
    ready: false,

    /**
     * The results as the dialog shows them: one group per page, or one
     * "Recent" group before anything is typed. Each hit keeps its place in
     * the flat list, which is what the arrow keys move through.
     */
    get groups() {
      const groups = []

      this.results.forEach((hit, index) => {
        const key = this.showingRecent ? 'recent' : hit.page
        const last = groups[groups.length - 1]

        if (last && last.key === key) {
          last.hits.push({ ...hit, index })
        } else {
          groups.push({ key, title: this.showingRecent ? t('search.recent') : hit.title, hits: [{ ...hit, index }] })
        }
      })

      return groups
    },

    showRecent() {
      this.showingRecent = true
      this.active = 0
      this.results = readRecent().map((hit) => ({
        ...hit,
        label: [hit.title, hit.heading].filter(Boolean).join(' › '),
        passage: '',
      }))
      this.status = t(this.results.length === 0 ? 'search.status.type' : 'search.status.recent')
    },

    remember(hit) {
      if (!hit) {
        return
      }

      const entry = { id: hit.id, url: hit.url, page: hit.page, title: hit.title, heading: hit.heading }

      try {
        const list = [entry, ...readRecent().filter((old) => old.url !== entry.url)].slice(0, RECENT_LIMIT)
        window.localStorage.setItem(RECENT_KEY, JSON.stringify(list))
      } catch {
        // Private browsing without storage: search still works, just without a history.
      }
    },

    async ensureIndex() {
      if (this.ready || this.loading) {
        return
      }

      this.loading = true
      this.status = t('search.status.loading')

      try {
        const search = await window.VellumSearch.load()

        if (urls.driver !== 'scout') {
          await search.load(urls)
        }

        this.ready = true
        this.status = t('search.status.ready')
      } catch {
        this.status = t('search.status.unavailable')
      } finally {
        this.loading = false
      }
    },

    async runSearch() {
      const query = this.query.trim()
      this.active = 0

      if (query === '') {
        this.showRecent()

        return
      }

      await this.ensureIndex()

      if (!this.ready) {
        return
      }

      const search = await window.VellumSearch.load()
      const found =
        urls.driver === 'scout'
          ? await search.searchScout(urls.scout, query)
          : (await search.load(urls)).search(query, 8)

      this.showingRecent = false
      this.results = search.groupByPage(found.map((hit) => ({
        id: hit.record.id,
        url: urls.link(hit.record.url),
        page: hit.record.page ?? String(hit.record.url).split('#')[0],
        title: hit.record.title ?? '',
        heading: hit.record.heading ?? '',
        label: hit.record.heading || hit.record.title || '',
        passage: search.highlight(hit.record.passage ?? '', query),
      })))

      const count = this.results.length
      this.status = count === 0 ? t('search.status.none') : tc('search.status.count', count)
    },

    move(delta) {
      const total = this.results.length

      if (total === 0) {
        return
      }

      this.active = (this.active + delta + total) % total
      this.$nextTick(() => document.getElementById(`vellum-search-option-${this.active}`)?.scrollIntoView({ block: 'nearest' }))
    },

    go() {
      const hit = this.results[this.active]

      if (hit?.url) {
        this.remember(hit)
        window.location.href = hit.url
      }
    },

    closeSearch() {
      window.dispatchEvent(new CustomEvent('vellum-search-close'))
    },
  }
}

function vellumSearchHotkey(hotkey = 'k') {
  return {
    hotkey: String(hotkey || 'k'),
    _onKey: null,
    init() {
      this._onKey = (event) => this.onHotkey(event)
      window.addEventListener('keydown', this._onKey, true)
    },
    destroy() {
      if (this._onKey) {
        window.removeEventListener('keydown', this._onKey, true)
      }
    },
    openSearch() {
      const dialog = this.$el.querySelector('[data-vellum-dialog]')
      if (!dialog || !window.Alpine) {
        return
      }

      const data = window.Alpine.$data(dialog)
      if (!data) {
        return
      }

      if (typeof data.show === 'function') {
        data.show()
      }
    },
    closeSearch() {
      const dialog = this.$el.querySelector('[data-vellum-dialog]')
      if (!dialog || !window.Alpine) {
        return
      }

      const data = window.Alpine.$data(dialog)
      data?.close?.()
    },
    onHotkey(event) {
      if (!(event.metaKey || event.ctrlKey)) {
        return
      }

      if (event.key.toLowerCase() !== this.hotkey.toLowerCase()) {
        return
      }

      event.preventDefault()
      event.stopPropagation()

      const dialog = this.$el.querySelector('[data-vellum-dialog]')
      if (!dialog || !window.Alpine) {
        return
      }

      const data = window.Alpine.$data(dialog)
      if (!data) {
        return
      }

      if (data.open) {
        data.close()
      } else {
        data.show()
      }
    },
  }
}

function isApplePlatform() {
  const uaData = navigator.userAgentData
  if (uaData && typeof uaData.platform === 'string' && uaData.platform !== '') {
    return /mac|iphone|ipad|ipod/i.test(uaData.platform)
  }

  return /mac|iphone|ipad|ipod/i.test(navigator.platform || navigator.userAgent || '')
}

function vellumHotkeyChip() {
  return {
    mod: 'Ctrl',
    init() {
      this.mod = isApplePlatform() ? '⌘' : 'Ctrl'
    },
  }
}

function vellumChrome() {
  return {
    collapsed: false,
    peek: false,
    peekTimer: null,
    peekLockedUntil: 0,
    init() {
      this.collapsed = document.documentElement.getAttribute('data-vellum-sidebar') === 'collapsed'
    },
    destroy() {
      clearTimeout(this.peekTimer)
    },
    setCollapsed(value) {
      this.collapsed = value
      this.peek = false
      this.peekLockedUntil = value ? Date.now() + 400 : 0
      clearTimeout(this.peekTimer)
      this.peekTimer = null
      document.documentElement.removeAttribute('data-vellum-sidebar-peek')
      try {
        if (value) {
          document.documentElement.setAttribute('data-vellum-sidebar', 'collapsed')
          localStorage.setItem('vellum-sidebar', 'collapsed')
        } else {
          document.documentElement.removeAttribute('data-vellum-sidebar')
          localStorage.setItem('vellum-sidebar', 'open')
        }
      } catch (e) {
        // ignore storage failures
      }
    },
    toggleSidebar() {
      this.setCollapsed(!this.collapsed)
    },
    showPeek() {
      if (!this.collapsed || Date.now() < this.peekLockedUntil) {
        return
      }
      clearTimeout(this.peekTimer)
      this.peekTimer = null
      this.peek = true
      document.documentElement.setAttribute('data-vellum-sidebar-peek', '')
    },
    scheduleHidePeek() {
      if (!this.collapsed || !this.peek || this.peekTimer) {
        return
      }
      this.peekTimer = setTimeout(() => {
        this.peek = false
        this.peekTimer = null
        document.documentElement.removeAttribute('data-vellum-sidebar-peek')
      }, 280)
    },
  }
}

function vellumCopyMarkdown(source = '') {
  return {
    source,
    copiedMarkdown: false,
    copyMarkdown() {
      navigator.clipboard.writeText(this.source)
      this.copiedMarkdown = true
      setTimeout(() => {
        this.copiedMarkdown = false
      }, 1500)
    },
  }
}

function vellumPageActions(source = '') {
  return vellumCopyMarkdown(source)
}

function vellumOpenMenu() {
  return {
    open: false,
    active: 0,
    items() {
      return [...(this.$refs.menu?.querySelectorAll('[role=menuitem]') ?? [])]
    },
    openMenu() {
      this.open = true
      this.active = 0
      this.$nextTick(() => this.items()[0]?.focus())
    },
    closeMenu() {
      this.open = false
      this.$nextTick(() => this.$refs.trigger?.focus())
    },
    toggle() {
      if (this.open) {
        this.closeMenu()
      } else {
        this.openMenu()
      }
    },
    onTriggerKeydown(event) {
      if (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ') {
        event.preventDefault()
        this.openMenu()
      }
    },
    onMenuKeydown(event) {
      const items = this.items()
      if (event.key === 'Escape') {
        event.preventDefault()
        this.closeMenu()
        return
      }
      if (event.key === 'ArrowDown') {
        event.preventDefault()
        this.active = (this.active + 1) % items.length
        items[this.active]?.focus()
        return
      }
      if (event.key === 'ArrowUp') {
        event.preventDefault()
        this.active = (this.active - 1 + items.length) % items.length
        items[this.active]?.focus()
        return
      }
      if (event.key === 'Home') {
        event.preventDefault()
        this.active = 0
        items[0]?.focus()
        return
      }
      if (event.key === 'End') {
        event.preventDefault()
        this.active = items.length - 1
        items[this.active]?.focus()
      }
    },
  }
}

/**
 * Tabs root state: roving tabindex, arrow-key navigation, optional persist.
 */
function vellumTabs(initial = '', persist = null) {
  return {
    active: initial,
    persist,
    init() {
      if (this.persist) {
        try {
          const stored = localStorage.getItem('vellum-tabs-' + this.persist)
          const tabs = [...this.$el.querySelectorAll('[role="tab"]')]
          if (stored && tabs.some((tab) => tab.getAttribute('data-value') === stored)) {
            this.active = stored
          }
        } catch (e) {}
      }
      if (!this.active) {
        const first = this.$el.querySelector('[role="tab"]')
        this.active = first?.getAttribute('data-value') ?? ''
      }

      // The underline is drawn once and slides to the selected label. It is
      // placed before sliding is switched on, so it does not fly in on load.
      this.$watch('active', () => this.placeUnderline())
      new ResizeObserver(() => this.placeUnderline()).observe(this.$refs.list)
      this.placeUnderline()
      requestAnimationFrame(() => this.$el.setAttribute('data-vellum-tabs-sliding', ''))
    },
    placeUnderline() {
      const tab = [...this.$refs.list.querySelectorAll('[role="tab"]')].find((tab) => tab.getAttribute('data-value') === this.active)

      if (tab && this.$refs.underline) {
        this.$refs.underline.style.width = `${tab.offsetWidth}px`
        this.$refs.underline.style.transform = `translateX(${tab.offsetLeft}px)`
      }
    },
    /**
     * Shows a panel. Groups that share the persist key follow at once, and the
     * tab the reader used stays where it is on screen, even when panels above
     * it change height.
     */
    select(value, from = null) {
      if (value === this.active) {
        return
      }

      this.active = value

      if (!this.persist) {
        return
      }

      try {
        localStorage.setItem('vellum-tabs-' + this.persist, value)
      } catch (e) {}

      if (from) {
        this.keepInPlace(from)
      }

      window.dispatchEvent(new CustomEvent('vellum-tabs-select', { detail: { key: this.persist, value, group: this.$el } }))
    },
    /**
     * Groups that follow this one change height, which would move the tab the
     * reader just used. A ResizeObserver runs after layout and before paint,
     * so scrolling back there means the tab never visibly moves. The
     * browser's own scroll anchoring is off meanwhile, so the shift is not
     * corrected twice.
     */
    keepInPlace(tab) {
      const top = tab.getBoundingClientRect().top
      const root = document.documentElement
      const watch = new ResizeObserver(() => {
        const shift = tab.getBoundingClientRect().top - top

        if (Math.abs(shift) >= 1) {
          window.scrollBy(0, shift)
        }
      })

      root.style.overflowAnchor = 'none'
      document.querySelectorAll('[data-vellum-tabs][data-persist]').forEach((group) => {
        if (group.getAttribute('data-persist') === this.persist) {
          watch.observe(group)
        }
      })

      window.setTimeout(() => {
        watch.disconnect()
        root.style.removeProperty('overflow-anchor')
      }, 400)
    },
    follow(detail) {
      if (detail.key !== this.persist || detail.group === this.$el) {
        return
      }

      if ([...this.$el.querySelectorAll('[role="tab"]')].some((tab) => tab.getAttribute('data-value') === detail.value)) {
        this.active = detail.value
      }
    },
    onListKeydown(event) {
      const tabs = [...this.$el.querySelectorAll('[role="tab"]')]
      if (tabs.length === 0) {
        return
      }

      const index = tabs.findIndex((tab) => tab.getAttribute('data-value') === this.active)
      let next = index

      if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
        event.preventDefault()
        next = (index + 1) % tabs.length
      } else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
        event.preventDefault()
        next = (index - 1 + tabs.length) % tabs.length
      } else if (event.key === 'Home') {
        event.preventDefault()
        next = 0
      } else if (event.key === 'End') {
        event.preventDefault()
        next = tabs.length - 1
      } else {
        return
      }

      const value = tabs[next].getAttribute('data-value')
      this.select(value, tabs[next])
      tabs[next].focus()
    },
  }
}

if (!window.Alpine) {
  Alpine.plugin(collapse)
  Alpine.data('vellumTabs', vellumTabs)
  Alpine.data('vellumPopover', vellumPopover)
  Alpine.data('vellumTooltip', vellumTooltip)
  Alpine.data('vellumDialog', vellumDialog)
  Alpine.data('vellumSearchHotkey', vellumSearchHotkey)
  Alpine.data('vellumSearchDialog', vellumSearchDialog)
  Alpine.data('vellumHotkeyChip', vellumHotkeyChip)
  Alpine.data('vellumChrome', vellumChrome)
  Alpine.data('vellumPageActions', vellumPageActions)
  Alpine.data('vellumOpenMenu', vellumOpenMenu)
  Alpine.data('vellumScrollSpy', vellumScrollSpy)
  Alpine.data('vellumPrefetchHover', prefetchHover)
  window.Alpine = Alpine
  Alpine.start()
  initSidebar()
  initCopyButtons()
  initCards()
  initTables()
  initCodeScroll()
  initImageZoom()
  initPageMeta()
  initSteps()

  // "Try it" on an API reference page. The playground is a script of its
  // own, fetched when a reader first asks for it.
  const playground = document.documentElement.dataset.vellumPlaygroundSrc

  if (playground) {
    document.querySelectorAll('[data-vellum-playground]').forEach((button) => (button.hidden = false))
    document.addEventListener('click', (event) => {
      const button = event.target.closest?.('[data-vellum-playground]')

      if (button) {
        import(/* @vite-ignore */ playground).then((module) => module.open(button))
      }
    })
  }

  function warmupLazyChunksOnce() {
    const warmup = () => {
      window.removeEventListener('pointerdown', warmup, true)
      window.removeEventListener('keydown', warmup, true)
      window.removeEventListener('touchstart', warmup, true)
      window.VellumFocus?.load()?.catch(() => {})
      window.VellumAnchor?.load()?.catch(() => {})
      window.VellumSearch?.load()?.catch(() => {})
    }

    window.addEventListener('pointerdown', warmup, true)
    window.addEventListener('keydown', warmup, true)
    window.addEventListener('touchstart', warmup, true)
  }

  warmupLazyChunksOnce()
}

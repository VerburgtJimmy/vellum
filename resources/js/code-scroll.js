/**
 * Code too wide or too tall for its box scrolls, so it takes a tab stop and
 * the arrow keys can move it. Code that fits gets none. Measured again when a
 * box changes size, which a hidden tab's code does when it is shown.
 */

/**
 * @param {{scrollWidth: number, offsetWidth: number, scrollHeight: number, offsetHeight: number}} box
 */
export function overflows(box) {
  return box.scrollWidth > box.offsetWidth || box.scrollHeight > box.offsetHeight
}

export function initCodeScroll() {
  const observer = new ResizeObserver((entries) => {
    for (const { target } of entries) {
      if (overflows(target)) {
        target.tabIndex = 0
      } else {
        target.removeAttribute('tabindex')
      }
    }
  })

  document.querySelectorAll('.vellum-prose pre:not([tabindex])').forEach((pre) => observer.observe(pre))
}

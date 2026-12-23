import { describe, expect, it } from 'vitest'
import { overflows } from '../../resources/js/code-scroll.js'

describe('code that scrolls', () => {
  const box = { scrollWidth: 400, offsetWidth: 400, scrollHeight: 120, offsetHeight: 120 }

  it('is wider or taller than its box', () => {
    expect(overflows({ ...box, scrollWidth: 620 })).toBe(true)
    expect(overflows({ ...box, scrollHeight: 500 })).toBe(true)
  })

  it('is not code that fits, or that a tab still hides', () => {
    expect(overflows(box)).toBe(false)
    expect(overflows({ scrollWidth: 0, offsetWidth: 0, scrollHeight: 0, offsetHeight: 0 })).toBe(false)
  })
})

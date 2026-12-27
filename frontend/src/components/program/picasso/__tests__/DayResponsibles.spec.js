import { describe, it, expect, vi } from 'vitest'
import DayResponsibles from '../DayResponsibles.vue'

// The click handler explains why a read-only Tagesverantwortliche field can't be
// edited (locked program, Helfer/in, Gast). A read-only v-select swallows clicks,
// so the wrapper captures them.
describe('DayResponsibles.onRootClick', () => {
  const call = (state) => {
    const ctx = { $emit: vi.fn(), isLoading: false, readonly: false, ...state }
    DayResponsibles.methods.onRootClick.call(ctx)
    return ctx.$emit
  }

  it('emits readonlyClick when read-only', () => {
    expect(call({ readonly: true })).toHaveBeenCalledWith('readonlyClick')
  })

  it('stays silent when editable or still loading', () => {
    expect(call({ readonly: false })).not.toHaveBeenCalled()
    expect(call({ readonly: true, isLoading: true })).not.toHaveBeenCalled()
  })
})

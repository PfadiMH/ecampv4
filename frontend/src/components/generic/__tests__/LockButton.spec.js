import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import { setupVuetify } from '/tests/setupVuetify.js'
import LockButton from '@/components/generic/LockButton.vue'

setupVuetify()

function tooltipOf(props) {
  const wrapper = mount(LockButton, {
    props: { modelValue: false, ...props },
    global: { mocks: { $t: (key) => key } },
  })
  return wrapper.vm.tooltip
}

describe('LockButton', () => {
  it('asks to unlock when editing is allowed', () => {
    expect(tooltipOf({})).toBe('components.generic.lockButton.clickToUnlock')
  })

  it('tells guests that they cannot edit', () => {
    expect(tooltipOf({ disabledForGuest: true })).toBe(
      'components.generic.lockButton.guestsCannotEdit'
    )
  })

  it('shows the given message instead of the guest hint (e.g. for contributors)', () => {
    expect(tooltipOf({ disabledForGuest: true, message: 'Nur Leitung' })).toBe(
      'Nur Leitung'
    )
  })
})

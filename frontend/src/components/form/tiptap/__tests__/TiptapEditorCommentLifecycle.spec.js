import { afterEach, describe, expect, it, vi } from 'vitest'
import { reactive } from 'vue'
import { mount } from '@vue/test-utils'
import { setupVuetify } from '/tests/setupVuetify.js'
import TiptapEditor from '@/components/form/tiptap/TiptapEditor.vue'

setupVuetify()

const uri = '/content_node/single_texts/1'
const markedHtml =
  '<p>abc <span data-comment-id="a1" class="comment-mark">def</span> ghi</p>'

const controllerMock = (overrides = {}) =>
  reactive({
    enabled: true,
    beginThread: vi.fn(() => true),
    focusComment: vi.fn(),
    registerEditor: vi.fn(),
    unregisterEditor: vi.fn(),
    scheduleReanchor: vi.fn(),
    reanchorContentNode: vi.fn(),
    reportSelection: vi.fn(),
    activeAnchorId: null,
    highlightAnchorIds: [],
    allAnchorIds: [],
    commentsLoaded: false,
    ...overrides,
  })

describe('TiptapEditor comment lifecycle', () => {
  let wrapper

  afterEach(() => {
    wrapper?.unmount()
    wrapper = null
  })

  const mountWithController = (controller, props = {}) =>
    mount(TiptapEditor, {
      attachTo: document.body,
      props: { commentContentNodeUri: uri, editable: true, ...props },
      global: {
        mocks: { $t: (key) => key },
        provide: { commentsController: controller },
      },
    })

  // The comments bridge unmounts before the editors and disables the controller;
  // the editor must still unregister, or a destroyed editor stays in the registry.
  it('unregisters on unmount even when the controller was disabled first', () => {
    const controller = controllerMock()
    wrapper = mountWithController(controller, { modelValue: '<p>abc</p>' })
    expect(controller.registerEditor).toHaveBeenCalledTimes(1)
    const api = controller.registerEditor.mock.calls[0][1]

    controller.enabled = false
    wrapper.unmount()
    wrapper = null

    expect(controller.unregisterEditor).toHaveBeenCalledWith(uri, api)
  })

  it('strips marks of comments that no longer exist once comments are loaded', async () => {
    const controller = controllerMock({ commentsLoaded: true, allAnchorIds: [] })
    wrapper = mountWithController(controller, { modelValue: markedHtml })
    await wrapper.vm.$nextTick()
    expect(wrapper.vm.getHtml()).not.toContain('data-comment-id')
  })

  it('keeps marks whose comment exists', async () => {
    const controller = controllerMock({ commentsLoaded: true, allAnchorIds: ['a1'] })
    wrapper = mountWithController(controller, { modelValue: markedHtml })
    await wrapper.vm.$nextTick()
    expect(wrapper.vm.getHtml()).toContain('data-comment-id="a1"')
  })

  // Guests and layout mode: a read-only editor never rewrites (and saves) its text.
  it('never strips marks in a read-only editor', async () => {
    const controller = controllerMock({ commentsLoaded: true, allAnchorIds: [] })
    wrapper = mountWithController(controller, { modelValue: markedHtml, editable: false })
    await wrapper.vm.$nextTick()
    expect(wrapper.vm.getHtml()).toContain('data-comment-id="a1"')
    expect(wrapper.emitted('tiptapUpdate')).toBeFalsy()
  })

  it('reconciles once a read-only editor becomes editable', async () => {
    const controller = controllerMock({ commentsLoaded: true, allAnchorIds: [] })
    wrapper = mountWithController(controller, { modelValue: markedHtml, editable: false })
    await wrapper.vm.$nextTick()
    expect(wrapper.vm.getHtml()).toContain('data-comment-id="a1"')

    await wrapper.setProps({ editable: true })
    expect(wrapper.vm.getHtml()).not.toContain('data-comment-id')
    expect(controller.scheduleReanchor).toHaveBeenCalledWith(uri)
  })
})

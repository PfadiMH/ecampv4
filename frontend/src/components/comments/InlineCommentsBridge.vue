<!--
PfadiMH fork: feeds the app-wide inline-comments controller with the anchored
comment threads of the activity shown on the page, and enables inline commenting
in the activity's rich-text editors while it is mounted. Renders nothing.
-->
<template>
  <slot />
</template>

<script>
import { inlineComments } from '@/components/comments/commentsController.js'

export default {
  name: 'InlineCommentsBridge',
  props: {
    activityId: { type: String, required: true },
  },
  data() {
    return { controller: inlineComments }
  },
  computed: {
    activity() {
      return this.api.get().activities({ id: this.activityId })
    },
    camp() {
      return this.activity.camp()
    },
    // The same collection as the comments panel, so both see the same reloads.
    comments() {
      return this.api.get().comments({ camp: this.camp._meta.self })
    },
    threads() {
      if (this.activity._meta.loading || this.comments._meta.loading) return []
      const activityUri = this.activity._meta.self
      return this.comments.items
        .filter(
          (comment) =>
            typeof comment.parent !== 'function' &&
            typeof comment.activity === 'function' &&
            comment.activity()._meta.self === activityUri
        )
        .map((root) => ({
          root,
          anchorId: root.anchorId,
          anchorText: root.anchorText,
          contentNodeUri:
            typeof root.contentNode === 'function' ? root.contentNode()._meta.self : null,
          resolved: !!root.resolvedAt,
        }))
    },
    anchorsByNode() {
      const map = {}
      for (const thread of this.threads) {
        if (!thread.contentNodeUri || !thread.anchorId) continue
        ;(map[thread.contentNodeUri] ??= []).push({
          anchorId: thread.anchorId,
          anchorText: thread.anchorText,
          open: !thread.resolved,
        })
      }
      return map
    },
    extraAnchorIds() {
      return [this.controller.draft?.anchorId, ...this.controller.pendingAnchorIds]
    },
    highlightAnchorIds() {
      return [
        ...this.threads.filter((t) => !t.resolved).map((t) => t.anchorId),
        ...this.extraAnchorIds,
      ].filter(Boolean)
    },
    // Every anchor that still has a comment anywhere in the camp. Editors strip
    // marks whose id is not in here, so this must not be limited to the current
    // activity: on an activity switch the previous activity's editors are still
    // mounted while the threads already belong to the new one.
    allAnchorIds() {
      if (this.comments._meta.loading) return [...this.extraAnchorIds].filter(Boolean)
      const campAnchorIds = this.comments.items
        .filter((comment) => typeof comment.parent !== 'function')
        .map((comment) => comment.anchorId)
      return [...campAnchorIds, ...this.extraAnchorIds].filter(Boolean)
    },
    commentsLoaded() {
      return !this.activity._meta.loading && !this.comments._meta.loading
    },
    activeAnchorId() {
      const id = this.controller.activeCommentId
      if (!id) return null
      if (this.controller.draft?.anchorId === id) return id
      const thread = this.threads.find(
        (t) => t.anchorId === id || t.root._meta.self === id
      )
      return thread?.anchorId ?? null
    },
  },
  watch: {
    threads(threads) {
      // a committed draft has arrived as a real thread: stop protecting its mark
      const arrived = new Set(threads.map((thread) => thread.anchorId))
      if (this.controller.pendingAnchorIds.some((id) => arrived.has(id))) {
        this.controller.pendingAnchorIds = this.controller.pendingAnchorIds.filter(
          (id) => !arrived.has(id)
        )
      }
    },
    activeAnchorId: {
      handler(value) {
        this.controller.activeAnchorId = value
      },
      immediate: true,
    },
    highlightAnchorIds: {
      handler(value) {
        this.controller.highlightAnchorIds = value
      },
      immediate: true,
    },
    allAnchorIds: {
      handler(value) {
        this.controller.allAnchorIds = value
      },
      immediate: true,
    },
    anchorsByNode: {
      handler(value) {
        this.controller.anchorsByNode = value
      },
      immediate: true,
    },
    commentsLoaded: {
      handler(value) {
        this.controller.commentsLoaded = value
      },
      immediate: true,
    },
  },
  created() {
    this.controller.enabled = true
    this.controller.reload = () => this.comments.$reload()
  },
  beforeUnmount() {
    this.controller.cancelDraft()
    this.controller.enabled = false
    this.controller.commentsLoaded = false
    this.controller.activeCommentId = null
    this.controller.reload = () => {}
  },
}
</script>

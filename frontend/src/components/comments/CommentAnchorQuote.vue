<!--
PfadiMH fork: the text an inline (anchored) comment thread refers to. Clicking it
reveals the highlight in the activity; when text is selected in an editor, the
thread can be re-anchored to that selection (e.g. after its text was deleted).
-->
<template>
  <div
    class="ec-comment-anchor d-flex align-start ga-1 mb-1"
    data-testid="comment-anchor-quote"
  >
    <button
      type="button"
      class="ec-comment-anchor__quote text-body-2 text-medium-emphasis text-left flex-grow-1"
      :title="$t('components.comments.commentAnchorQuote.showInText')"
      @click="reveal"
    >
      <v-icon icon="mdi-format-quote-open" size="16" class="mr-1" />{{
        root.anchorText || $t('components.comments.commentAnchorQuote.noText')
      }}
    </button>
    <v-btn
      v-if="controller.enabled && controller.hasSelection && root._meta"
      size="x-small"
      variant="text"
      icon="mdi-link-variant"
      :loading="saving"
      :title="$t('components.comments.commentAnchorQuote.reanchor')"
      :aria-label="$t('components.comments.commentAnchorQuote.reanchor')"
      data-testid="comment-anchor-reanchor"
      @click="reanchor"
    />
  </div>
</template>

<script>
import { inlineComments } from '@/components/comments/commentsController.js'

export default {
  name: 'CommentAnchorQuote',
  props: {
    root: { type: Object, required: true },
  },
  data() {
    return { controller: inlineComments, saving: false }
  },
  computed: {
    contentNodeUri() {
      // a pending draft carries the plain URI, a saved comment the relation
      if (this.root.contentNodeUri) return this.root.contentNodeUri
      return typeof this.root.contentNode === 'function'
        ? this.root.contentNode()._meta.self
        : null
    },
  },
  methods: {
    reveal() {
      this.controller.setActive(this.root.anchorId)
      if (this.contentNodeUri) {
        this.controller.scrollToAnchor(this.contentNodeUri, this.root.anchorId)
      }
    },
    async reanchor() {
      const result = this.controller.reanchorToSelection({
        anchorId: this.root.anchorId,
        contentNodeUri: this.contentNodeUri,
      })
      if (!result) return
      this.saving = true
      try {
        await this.api.patch(this.root, {
          contentNode: result.contentNodeUri,
          anchorText: result.anchorText,
        })
      } finally {
        this.saving = false
      }
    },
  },
}
</script>

<style scoped>
.ec-comment-anchor__quote {
  border-left: 3px solid rgb(var(--v-theme-warning));
  padding: 2px 8px;
  border-radius: 2px;
  overflow-wrap: anywhere;
  display: -webkit-box;
  -webkit-line-clamp: 3;
  line-clamp: 3;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
.ec-comment-anchor__quote:hover {
  background: rgba(var(--v-theme-warning), 0.08);
}
</style>

<!--
PfadiMH fork: the text an inline (anchored) comment thread refers to. Clicking it
reveals the highlight in the activity; when text is selected in an editor, the
thread can be re-anchored to that selection (e.g. after its text was deleted).
-->
<template>
  <div class="mb-1">
    <div
      class="ec-comment-anchor d-flex align-start ga-1"
      :class="{ 'ec-comment-anchor--orphaned': orphaned }"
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
        v-if="!orphaned && controller.enabled && controller.hasSelection && root._meta"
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
    <!-- The commented text was deleted: say so, and offer re-anchoring to a selection. -->
    <div
      v-if="orphaned"
      class="d-flex align-center flex-wrap ga-1 text-caption text-medium-emphasis mt-1"
      data-testid="comment-anchor-orphaned"
    >
      <v-icon icon="mdi-comment-remove-outline" size="14" />
      <span>{{ $t('components.comments.commentAnchorQuote.anchorRemoved') }}</span>
      <v-btn
        v-if="root._meta"
        class="ml-auto"
        size="x-small"
        variant="tonal"
        prepend-icon="mdi-link-variant"
        :disabled="!controller.hasSelection"
        :loading="saving"
        :title="$t('components.comments.commentAnchorQuote.reanchorHint')"
        data-testid="comment-anchor-reanchor-orphaned"
        @click="reanchor"
      >
        {{ $t('components.comments.commentAnchorQuote.reanchorButton') }}
      </v-btn>
    </div>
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
    // The thread's mark is gone from the text (commented text deleted). Only
    // decided once comments are loaded and on a page with inline commenting.
    orphaned() {
      if (!this.controller.enabled || !this.controller.commentsLoaded) return false
      if (!this.root._meta || !this.root.anchorId) return false
      // the anchoring block was deleted (contentNode set to null by the API)
      if (!this.contentNodeUri) return true
      return !this.controller.hasAnchorInText(this.contentNodeUri, this.root.anchorId)
    },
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
.ec-comment-anchor--orphaned .ec-comment-anchor__quote {
  border-left-color: rgb(var(--v-theme-on-surface-variant, 128, 128, 128));
  text-decoration: line-through;
}
.ec-comment-anchor__quote:hover {
  background: rgba(var(--v-theme-warning), 0.08);
}
</style>

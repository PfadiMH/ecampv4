<template>
  <div
    class="ec-comment-composer"
    :class="{ 'ec-comment-composer--reply': parent }"
    data-testid="comment-composer"
    @keydown.capture.ctrl.enter.prevent.stop="submit"
    @keydown.capture.meta.enter.prevent.stop="submit"
    @keydown.capture.esc="cancel"
  >
    <CommentAnchorQuote v-if="anchor" :root="anchor" />
    <ERichtext
      v-model="textHtml"
      vee-id="textHtml"
      :placeholder="
        parent
          ? $t('components.comments.commentComposer.replyPlaceholder')
          : $t('components.comments.commentComposer.placeholder')
      "
      :error-messages="errorMessages"
      :autofocus="autofocus ? 'end' : false"
      :disabled="saving"
      variant="outlined"
    >
      <template #append-inner>
        <v-btn
          variant="flat"
          density="comfortable"
          color="primary"
          size="small"
          class="ec-comment-composer__action align-self-end"
          :disabled="!textHtml"
          :loading="saving"
          :aria-label="$t('global.button.submit')"
          data-testid="comment-submit"
          @click="submit"
        >
          <v-icon icon="mdi-send-variant" />
        </v-btn>
        <v-btn
          v-if="cancelable || anchor"
          variant="flat"
          density="comfortable"
          color="grey"
          class="ec-comment-composer__action align-self-end"
          :disabled="saving"
          :aria-label="$t('global.button.cancel')"
          data-testid="comment-cancel"
          @click="cancel"
        >
          <v-icon icon="mdi-close" />
        </v-btn>
      </template>
    </ERichtext>
    <div
      v-if="errorMessages.length || lengthHint"
      class="ec-comment-composer__info d-flex ga-2 text-caption px-1 pt-1"
      aria-live="polite"
    >
      <span class="text-error flex-grow-1" data-testid="comment-composer-error">{{
        errorMessages.join(' ')
      }}</span>
      <span v-if="lengthHint" :class="{ 'text-error': tooLong }">{{ lengthHint }}</span>
    </div>
  </div>
</template>

<script>
import ERichtext from '@/components/form/base/ERichtext.vue'

// Comment.textHtml is limited to 1024 characters in the API (Assert\Length).
const MAX_LENGTH = 1024
import { serverErrorToString } from '@/helpers/serverError.js'
import CommentAnchorQuote from '@/components/comments/CommentAnchorQuote.vue'
import { inlineComments } from '@/components/comments/commentsController.js'

export default {
  name: 'CommentComposer',
  components: { CommentAnchorQuote, ERichtext },
  props: {
    camp: { type: Object, default: null },
    activity: { type: Object, default: null },
    parent: { type: Object, default: null },
    cancelable: { type: Boolean, default: false },
    autofocus: { type: Boolean, default: false },
    // PfadiMH fork: pending inline-comment draft { contentNodeUri, anchorId, anchorText }
    anchor: { type: Object, default: null },
  },
  emits: ['created', 'cancel'],
  data() {
    return {
      textHtml: '',
      saving: false,
      errorMessages: [],
    }
  },
  computed: {
    // shown once the comment gets close to the API limit
    tooLong() {
      return (this.textHtml?.length ?? 0) > MAX_LENGTH
    },
    lengthHint() {
      const length = this.textHtml?.length ?? 0
      return length > MAX_LENGTH * 0.8 ? `${length} / ${MAX_LENGTH}` : undefined
    },
  },
  watch: {
    textHtml(value) {
      if (this.anchor) inlineComments.draftHasText = !!value
    },
  },
  methods: {
    cancel(event) {
      if (this.anchor && !this.saving) {
        event?.stopPropagation()
        this.textHtml = ''
        inlineComments.cancelDraft()
        return
      }
      if (!this.cancelable || this.saving) return
      // keep Escape from also closing the fullscreen panel on mobile
      event?.stopPropagation()
      this.$emit('cancel')
    },
    async submit() {
      if (!this.textHtml || this.saving) return
      this.errorMessages = []
      // The API rejects more than MAX_LENGTH characters (formatting included);
      // say so instead of failing with a generic server error.
      if (this.textHtml.length > MAX_LENGTH) {
        this.errorMessages = [
          this.$t('components.comments.commentComposer.tooLong', { max: MAX_LENGTH }),
        ]
        return
      }
      this.saving = true
      try {
        await this.api.post(
          await this.api.href(this.api.get(), 'comments'),
          this.parent
            ? { textHtml: this.textHtml, parent: this.parent._meta.self }
            : {
                textHtml: this.textHtml,
                camp: this.camp._meta.self,
                ...(this.activity ? { activity: this.activity._meta.self } : {}),
                ...(this.anchor
                  ? {
                      contentNode: this.anchor.contentNodeUri,
                      anchorId: this.anchor.anchorId,
                      anchorText: this.anchor.anchorText,
                    }
                  : {}),
              }
        )
        if (this.anchor) inlineComments.commitDraft()
        this.textHtml = ''
        this.$emit('created')
      } catch (e) {
        this.errorMessages = [serverErrorToString(e)]
      } finally {
        this.saving = false
      }
    },
  },
}
</script>

<style scoped>
/* long comments scroll inside the composer instead of pushing the panel away */
.ec-comment-composer :deep(.ProseMirror) {
  max-height: 40vh;
  overflow-y: auto;
}
.ec-comment-composer__action {
  height: 36px;
  width: 36px;
  min-width: 36px;
}

.ec-comment-composer--reply :deep(.v-field.v-field--variant-outlined) {
  padding: 4px 4px 4px 12px;
}

.ec-comment-composer :deep(.v-field__append-inner) {
  padding-top: 0;
  flex-wrap: wrap;
  gap: 4px;
  align-content: flex-start;
  margin-left: 4px;
}
</style>

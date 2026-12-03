<!--
Displays a single activity
-->

<template>
  <v-container fluid>
    <!-- PfadiMH fork: inline (anchored) comments in the activity's rich text.
         Before ScheduleEntry, so it is enabled before the editors mount. -->
    <InlineCommentsBridge v-if="featureCommentsEnabled" :activity-id="activityId" />
    <ScheduleEntry :activity-id="activityId" :schedule-entry-id="scheduleEntryId" />
  </v-container>
</template>

<script>
import ScheduleEntry from '@/components/activity/ScheduleEntry.vue'
import InlineCommentsBridge from '@/components/comments/InlineCommentsBridge.vue'
import { getEnv } from '@/environment.js'

export default {
  name: 'Activity',
  components: {
    ScheduleEntry,
    InlineCommentsBridge,
  },
  props: {
    activityId: {
      type: String,
      required: true,
    },
    scheduleEntryId: {
      type: String,
      default: null,
    },
  },
  computed: {
    featureCommentsEnabled() {
      return getEnv().FEATURE_COMMENTS ?? false
    },
  },
}
</script>

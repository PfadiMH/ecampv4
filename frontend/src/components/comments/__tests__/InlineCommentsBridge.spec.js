import { describe, expect, it } from 'vitest'
import InlineCommentsBridge from '@/components/comments/InlineCommentsBridge.vue'

const allAnchorIds = InlineCommentsBridge.computed.allAnchorIds

const root = (anchorId, activitySelf) => ({
  anchorId,
  activity: () => ({ _meta: { self: activitySelf } }),
})
const reply = () => ({ anchorId: null, parent: () => ({}) })

describe('InlineCommentsBridge.allAnchorIds', () => {
  // On an activity switch the previous activity's editors are still mounted while
  // the bridge already shows the new activity. If the known anchors were limited
  // to the current activity, those editors would strip (and save away) their marks.
  it('includes the anchors of every activity in the camp', () => {
    const ctx = {
      comments: {
        _meta: { loading: false },
        items: [root('a1', '/activities/A'), root('b1', '/activities/B'), reply()],
      },
      extraAnchorIds: ['draft1', null],
    }
    expect(allAnchorIds.call(ctx)).toEqual(['a1', 'b1', 'draft1'])
  })

  it('only has the draft/pending anchors while comments are loading', () => {
    const ctx = {
      comments: { _meta: { loading: true }, items: [] },
      extraAnchorIds: ['draft1'],
    }
    expect(allAnchorIds.call(ctx)).toEqual(['draft1'])
  })
})

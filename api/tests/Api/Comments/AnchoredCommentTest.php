<?php

namespace App\Tests\Api\Comments;

use ApiPlatform\Metadata\Post;
use App\Entity\Comment;
use App\Tests\Api\ECampApiTestCase;

/**
 * PfadiMH fork: inline (Google-Docs-style) comments anchored to a mark in a content
 * node's rich text (contentNode + anchorId + anchorText on the root comment).
 *
 * @internal
 */
class AnchoredCommentTest extends ECampApiTestCase {
    public const ANCHOR_ID = '7d68c4c2-db9e-465f-84ab-593c50989ad7';

    public function testCreateAnchoredCommentIsAllowed() {
        static::createClientWithCredentials()->request('POST', '/comments', ['json' => $this->getExampleWritePayload([
            'contentNode' => $this->getIriFor('columnLayout1'),
            'anchorId' => self::ANCHOR_ID,
        ])]);

        $this->assertResponseStatusCodeSame(201);
        $this->assertJsonContains([
            'anchorId' => self::ANCHOR_ID,
            '_links' => [
                'contentNode' => ['href' => $this->getIriFor('columnLayout1')],
                'author' => ['href' => $this->getIriFor('campCollaboration1manager')],
            ],
        ]);
    }

    public function testCreateAnchoredCommentRejectsContentNodeFromOtherCamp() {
        $response = static::createClientWithCredentials()->request('POST', '/comments', ['json' => $this->getExampleWritePayload([
            'contentNode' => $this->getIriFor('columnLayout1camp2'),
            'anchorId' => self::ANCHOR_ID,
        ])]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertStringContainsString(
            'contentNode: Must belong to the same camp.',
            $response->toArray(false)['detail']
        );
    }

    public function testCreateAnchoredCommentRejectsContentNodeFromOtherActivity() {
        // columnLayout3 belongs to activity2, which is in the same camp
        static::createClientWithCredentials()->request('POST', '/comments', ['json' => $this->getExampleWritePayload([
            'contentNode' => $this->getIriFor('columnLayout3'),
            'anchorId' => self::ANCHOR_ID,
        ])]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertJsonContains([
            'detail' => 'contentNode: The content node must belong to the same activity as the comment.',
        ]);
    }

    public function testCreateAnchoredCommentRequiresActivity() {
        static::createClientWithCredentials()->request('POST', '/comments', ['json' => $this->getExampleWritePayload([
            'contentNode' => $this->getIriFor('columnLayout1'),
            'anchorId' => self::ANCHOR_ID,
        ], ['activity'])]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertJsonContains([
            'detail' => 'contentNode: The content node must belong to the same activity as the comment.',
        ]);
    }

    public function testCreateAnchoredCommentRejectsAnchorIdWithoutContentNode() {
        static::createClientWithCredentials()->request('POST', '/comments', ['json' => $this->getExampleWritePayload([
            'anchorId' => self::ANCHOR_ID,
        ])]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertJsonContains([
            'detail' => 'contentNode: contentNode and anchorId must be set together.',
        ]);
    }

    public function testCreateAnchoredCommentRejectsContentNodeWithoutAnchorId() {
        static::createClientWithCredentials()->request('POST', '/comments', ['json' => $this->getExampleWritePayload([
            'contentNode' => $this->getIriFor('columnLayout1'),
        ])]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertJsonContains([
            'detail' => 'contentNode: contentNode and anchorId must be set together.',
        ]);
    }

    public function testCreateAnchoredCommentStoresAnchorText() {
        static::createClientWithCredentials()->request('POST', '/comments', ['json' => $this->getExampleWritePayload([
            'contentNode' => $this->getIriFor('columnLayout1'),
            'anchorId' => self::ANCHOR_ID,
            'anchorText' => 'the sentence that was commented on',
        ])]);

        $this->assertResponseStatusCodeSame(201);
        $this->assertJsonContains(['anchorText' => 'the sentence that was commented on']);
    }

    public function testCreateCommentValidatesAnchorTextMaxLength() {
        static::createClientWithCredentials()->request('POST', '/comments', ['json' => $this->getExampleWritePayload([
            'contentNode' => $this->getIriFor('columnLayout1'),
            'anchorId' => self::ANCHOR_ID,
            'anchorText' => str_repeat('a', 256),
        ])]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertJsonContains([
            'violations' => [[
                'propertyPath' => 'anchorText',
                'message' => 'This value is too long. It should have 255 characters or less.',
            ]],
        ]);
    }

    public function testCreateCommentValidatesAnchorIdMaxLength() {
        static::createClientWithCredentials()->request('POST', '/comments', ['json' => $this->getExampleWritePayload([
            'contentNode' => $this->getIriFor('columnLayout1'),
            'anchorId' => str_repeat('a', 37),
        ])]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertJsonContains([
            'violations' => [[
                'propertyPath' => 'anchorId',
                'message' => 'This value is too long. It should have 36 characters or less.',
            ]],
        ]);
    }

    public function testCreateReplyRejectsOwnAnchor() {
        $response = static::createClientWithCredentials()->request('POST', '/comments', ['json' => [
            'parent' => $this->getIriFor('comment1'),
            'textHtml' => 'reply',
            'contentNode' => $this->getIriFor('columnLayout1'),
            'anchorId' => self::ANCHOR_ID,
        ]]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertStringContainsString(
            'contentNode: Only the root comment of a thread can be anchored.',
            $response->toArray(false)['detail']
        );
    }

    public function testReplyToAnchoredCommentIsAllowed() {
        $root = $this->createAnchoredComment();
        static::createClientWithCredentials(['email' => static::$fixtures['user2member']->getEmail()])
            ->request('POST', '/comments', ['json' => [
                'parent' => $root['_links']['self']['href'],
                'textHtml' => 'reply',
            ]])
        ;

        $this->assertResponseStatusCodeSame(201);
        $this->assertJsonContains(['anchorId' => null]);
    }

    public function testPatchAnchorIsAllowedForNonAuthorCollaborator() {
        // re-anchoring an orphaned thread: any collaborator may attach the thread
        // to a (new) content node and refresh the anchorText snapshot
        $root = $this->createAnchoredComment();
        static::createClientWithCredentials(['email' => static::$fixtures['user2member']->getEmail()])
            ->request('PATCH', $root['_links']['self']['href'], [
                'json' => [
                    'contentNode' => $this->getIriFor('columnLayout1'),
                    'anchorText' => 'newly selected text',
                ],
                'headers' => ['Content-Type' => 'application/merge-patch+json'],
            ])
        ;

        $this->assertResponseStatusCodeSame(200);
        $this->assertJsonContains([
            'anchorText' => 'newly selected text',
            '_links' => ['contentNode' => ['href' => $this->getIriFor('columnLayout1')]],
        ]);
    }

    public function testPatchAnchorRejectsContentNodeFromOtherActivity() {
        $root = $this->createAnchoredComment();
        static::createClientWithCredentials()->request('PATCH', $root['_links']['self']['href'], [
            'json' => ['contentNode' => $this->getIriFor('columnLayout3')],
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
        ]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertJsonContains([
            'detail' => 'contentNode: The content node must belong to the same activity as the comment.',
        ]);
    }

    public function testDeletingTheAnchoringBlockKeepsTheThreadAsOrphan() {
        $root = $this->createAnchoredComment('storyboard1');
        static::createClientWithCredentials()->request('DELETE', $this->getIriFor('storyboard1'));
        $this->assertResponseStatusCodeSame(204);

        $response = static::createClientWithCredentials()->request('GET', $root['_links']['self']['href']);
        $this->assertResponseStatusCodeSame(200);
        $data = $response->toArray();
        $this->assertSame(self::ANCHOR_ID, $data['anchorId']);
        $this->assertSame('some commented text', $data['anchorText']);
        $this->assertNull($data['_links']['contentNode']);

        // the orphaned thread can still be resolved (validation must not require a content node)
        static::createClientWithCredentials()->request('PATCH', $root['_links']['self']['href'], [
            'json' => ['resolved' => true],
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
        ]);
        $this->assertResponseStatusCodeSame(200);
    }

    public function testDeletingTheActivityKeepsInlineThreads() {
        $root = $this->createAnchoredComment('storyboard1');
        static::createClientWithCredentials()->request('DELETE', $this->getIriFor('activity1'));
        $this->assertResponseStatusCodeSame(204);

        $response = static::createClientWithCredentials()->request('GET', $root['_links']['self']['href']);
        $this->assertResponseStatusCodeSame(200);
        $data = $response->toArray();
        $this->assertSame(self::ANCHOR_ID, $data['anchorId']);
        $this->assertNotNull($data['orphanDescription']);
    }

    public function getExampleWritePayload($attributes = [], $except = []) {
        return $this->getExamplePayload(
            Comment::class,
            Post::class,
            array_merge([
                'camp' => $this->getIriFor('camp1'),
                'activity' => $this->getIriFor('activity1'),
            ], $attributes),
            ['author', 'parent', 'contentNode', 'anchorId', 'anchorText'],
            $except
        );
    }

    private function createAnchoredComment(string $contentNode = 'columnLayout1'): array {
        return static::createClientWithCredentials()->request('POST', '/comments', ['json' => $this->getExampleWritePayload([
            'contentNode' => $this->getIriFor($contentNode),
            'anchorId' => self::ANCHOR_ID,
            'anchorText' => 'some commented text',
        ])])->toArray();
    }
}

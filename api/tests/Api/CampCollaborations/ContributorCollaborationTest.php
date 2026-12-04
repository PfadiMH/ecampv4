<?php

namespace App\Tests\Api\CampCollaborations;

use App\Tests\Api\ECampApiTestCase;

/**
 * PfadiMH fork: a contributor (Helfer/in) edits content like a member, but may not
 * manage collaborators: no invitations, no removals, no role changes (own or others').
 *
 * @internal
 */
class ContributorCollaborationTest extends ECampApiTestCase {
    public function testContributorCannotPromoteThemself() {
        $collaboration = $this->makeUser2Contributor();
        $this->asContributor()->request('PATCH', '/camp_collaborations/'.$collaboration->getId(), [
            'json' => ['role' => 'manager'],
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
        ]);

        $this->assertResponseStatusCodeSame(403);
    }

    public function testContributorCannotChangeOthersRole() {
        $this->makeUser2Contributor();
        $guest = static::getFixture('campCollaboration3guest');
        $this->asContributor()->request('PATCH', '/camp_collaborations/'.$guest->getId(), [
            'json' => ['role' => 'manager'],
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
        ]);

        $this->assertResponseStatusCodeSame(403);
    }

    public function testContributorCannotRemoveCollaborator() {
        $this->makeUser2Contributor();
        $guest = static::getFixture('campCollaboration3guest');
        $this->asContributor()->request('DELETE', '/camp_collaborations/'.$guest->getId());

        $this->assertResponseStatusCodeSame(403);
    }

    public function testContributorCannotInvite() {
        $this->makeUser2Contributor();
        $this->asContributor()->request('POST', '/camp_collaborations', ['json' => [
            'camp' => $this->getIriFor('camp1'),
            'inviteEmail' => 'someone.new@example.com',
            'role' => 'manager',
        ]]);

        $this->assertResponseStatusCodeSame(403);
    }

    public function testContributorCanStillEditOwnColor() {
        $collaboration = $this->makeUser2Contributor();
        $this->asContributor()->request('PATCH', '/camp_collaborations/'.$collaboration->getId(), [
            'json' => ['color' => '#123456'],
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
        ]);

        $this->assertResponseStatusCodeSame(200);
    }

    private function makeUser2Contributor() {
        $collaboration = static::getFixture('campCollaboration2member');
        static::createClientWithCredentials()->request('PATCH', '/camp_collaborations/'.$collaboration->getId(), [
            'json' => ['role' => 'contributor'],
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
        ]);
        $this->assertResponseStatusCodeSame(200);

        return $collaboration;
    }

    private function asContributor() {
        return static::createClientWithCredentials(['email' => static::$fixtures['user2member']->getEmail()]);
    }
}

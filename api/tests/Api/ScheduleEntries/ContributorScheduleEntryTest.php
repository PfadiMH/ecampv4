<?php

namespace App\Tests\Api\ScheduleEntries;

use App\Tests\Api\ECampApiTestCase;

/**
 * PfadiMH fork: a contributor (Helfer/in) may not move or retime schedule entries,
 * but may edit their other fields, such as the J+S Bewegungszeit.
 *
 * @internal
 */
class ContributorScheduleEntryTest extends ECampApiTestCase {
    public function testContributorCanSetBewegungszeit() {
        $this->makeUser2Contributor();
        $this->patchAsContributor(['ysPhysicalActivityDurationMinutes' => 45]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertJsonContains(['ysPhysicalActivityDurationMinutes' => 45]);
    }

    public function testContributorCannotRetime() {
        $this->makeUser2Contributor();
        $this->patchAsContributor(['start' => '2023-05-01T01:00:00+00:00', 'end' => '2023-05-01T02:00:00+00:00']);

        $this->assertResponseStatusCodeSame(403);
    }

    public function testContributorCannotMoveSideways() {
        $this->makeUser2Contributor();
        $this->patchAsContributor(['left' => 0.5, 'width' => 0.5]);

        $this->assertResponseStatusCodeSame(403);
    }

    public function testContributorCannotSneakRetimeWithBewegungszeit() {
        $this->makeUser2Contributor();
        $this->patchAsContributor(['ysPhysicalActivityDurationMinutes' => 45, 'end' => '2023-05-01T03:00:00+00:00']);

        $this->assertResponseStatusCodeSame(403);
    }

    public function testMemberCanRetime() {
        $scheduleEntry = static::getFixture('scheduleEntry1period1camp1');
        static::createClientWithCredentials(['email' => static::$fixtures['user2member']->getEmail()])
            ->request('PATCH', '/schedule_entries/'.$scheduleEntry->getId(), [
                'json' => ['left' => 0.5, 'width' => 0.5],
                'headers' => ['Content-Type' => 'application/merge-patch+json'],
            ])
        ;

        $this->assertResponseStatusCodeSame(200);
    }

    private function patchAsContributor(array $json): void {
        $scheduleEntry = static::getFixture('scheduleEntry1period1camp1');
        static::createClientWithCredentials(['email' => static::$fixtures['user2member']->getEmail()])
            ->request('PATCH', '/schedule_entries/'.$scheduleEntry->getId(), [
                'json' => $json,
                'headers' => ['Content-Type' => 'application/merge-patch+json'],
            ])
        ;
    }

    private function makeUser2Contributor(): void {
        $collaboration = static::getFixture('campCollaboration2member');
        static::createClientWithCredentials()->request('PATCH', '/camp_collaborations/'.$collaboration->getId(), [
            'json' => ['role' => 'contributor'],
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
        ]);
        $this->assertResponseStatusCodeSame(200);
    }
}

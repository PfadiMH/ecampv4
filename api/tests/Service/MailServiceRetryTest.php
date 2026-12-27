<?php

namespace App\Tests\Service;

use App\Entity\Camp;
use App\Entity\Profile;
use App\Entity\User;
use App\Service\MailService;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * @internal
 */
class MailServiceRetryTest extends TestCase {
    public function testRetriesOnceWhenServerClosedIdleConnection(): void {
        $mailer = $this->createMock(MailerInterface::class);
        $calls = 0;
        $mailer->expects(self::exactly(2))->method('send')->willReturnCallback(function () use (&$calls) {
            if (0 === $calls++) {
                throw new UnexpectedResponseException('Expected response code "250" but got code "421", with message "421 Timeout - closing connection".', 421);
            }
        });

        $this->createService($mailer)->sendInviteToCampMail($this->createUser(), $this->createCamp(), 'key', 'someone@example.com');
    }

    public function testDoesNotRetryOtherTransportErrors(): void {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send')->willThrowException(new TransportException('550 mailbox unavailable', 550));

        $this->expectException(\RuntimeException::class);
        $this->createService($mailer)->sendInviteToCampMail($this->createUser(), $this->createCamp(), 'key', 'someone@example.com');
    }

    public function testFailsWhenRetryFailsToo(): void {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::exactly(2))->method('send')->willThrowException(new TransportException('Connection to "mail:1025" has been closed unexpectedly.'));

        $this->expectException(\RuntimeException::class);
        $this->createService($mailer)->sendInviteToCampMail($this->createUser(), $this->createCamp(), 'key', 'someone@example.com');
    }

    private function createService(MailerInterface $mailer): MailService {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturn('subject');
        $twig = new Environment(new ArrayLoader([
            'emails/campCollaborationInvite.en.html.twig' => 'html',
            'emails/campCollaborationInvite.en.text.twig' => 'text',
        ]));

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($this->createUser());

        return new MailService($mailer, $translator, $twig, 'https://frontend.example.com', 'sender@example.com', 'Sender', $security);
    }

    private function createUser(): User {
        $user = new User();
        $user->profile = new Profile();
        $user->profile->email = 'inviter@example.com';
        $user->profile->firstname = 'Inviter';

        return $user;
    }

    private function createCamp(): Camp {
        $camp = new Camp();
        $camp->title = 'camp';
        $camp->organizer = 'organizer';

        return $camp;
    }
}

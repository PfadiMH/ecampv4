<?php

namespace App\Service;

use App\DTO\ResetPassword;
use App\Entity\Camp;
use App\Entity\Profile;
use App\Entity\User;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

class MailService {
    public const TRANSLATE_DOMAIN = 'email';

    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly TranslatorInterface $translator,
        private readonly Environment $twigEnironment,
        private readonly string $frontendBaseUrl,
        private readonly string $senderEmail,
        private readonly string $senderName,
        private readonly Security $security,
    ) {}

    public function sendInviteToCampMail(User $byUser, Camp $camp, string $key, string $emailToInvite): void {
        /** @var User $originator */
        $originator = $this->security->getUser();
        $originatorEmail = $originator->getEmail();
        $originatorName = $originator->getDisplayName();
        $email = new TemplatedEmail()
            ->from(new Address($this->senderEmail, $this->senderName))
            ->to(new Address($emailToInvite))
            ->replyTo(new Address($originatorEmail, $originatorName))
            ->subject($this->translator->trans('inviteToCamp.subject', ['campTitle' => $camp->title], self::TRANSLATE_DOMAIN, $byUser->profile->language))
            ->htmlTemplate($this->getTemplate('emails/campCollaborationInvite.{language}.html.twig', $byUser))
            ->textTemplate($this->getTemplate('emails/campCollaborationInvite.{language}.text.twig', $byUser))
            ->context([
                'by_user' => $byUser->getDisplayName(),
                'url' => "{$this->frontendBaseUrl}/camps/invitation/{$key}",
                'camp_title' => $camp->title,
                'camp_organizer' => $camp->organizer,
            ])
        ;

        try {
            $this->send($email);
        } catch (TransportExceptionInterface $e) {
            throw new \RuntimeException($e);
        }
    }

    public function sendUserActivationMail(User $user, string $key): void {
        $email = new TemplatedEmail()
            ->from(new Address($this->senderEmail, $this->senderName))
            ->to(new Address($user->getEmail()))
            ->subject($this->translator->trans('userActivation.subject', [], self::TRANSLATE_DOMAIN, $user->profile->language))
            ->htmlTemplate($this->getTemplate('emails/userActivation.{language}.html.twig', $user))
            ->textTemplate($this->getTemplate('emails/userActivation.{language}.text.twig', $user))
            ->context([
                'name' => $user->getDisplayName(),
                'url' => "{$this->frontendBaseUrl}/activate/{$user->getId()}/{$key}",
            ])
        ;

        try {
            $this->send($email);
        } catch (TransportExceptionInterface $e) {
            throw new \RuntimeException($e);
        }
    }

    public function sendPasswordResetLink(User $user, ResetPassword $data): void {
        $email = new TemplatedEmail()
            ->from(new Address($this->senderEmail, $this->senderName))
            ->to(new Address($user->getEmail()))
            ->subject($this->translator->trans('passwordReset.subject', [], self::TRANSLATE_DOMAIN, $user->profile->language))
            ->htmlTemplate($this->getTemplate('emails/passwordResetLink.{language}.html.twig', $user))
            ->textTemplate($this->getTemplate('emails/passwordResetLink.{language}.text.twig', $user))
            ->context([
                'name' => $user->getDisplayName(),
                'url' => "{$this->frontendBaseUrl}/reset-password/{$data->id}",
            ])
        ;

        try {
            $this->send($email);
        } catch (TransportExceptionInterface $e) {
            throw new \RuntimeException($e);
        }
    }

    public function sendEmailVerificationMail(User $user, Profile $data): void {
        $email = new TemplatedEmail()
            ->from(new Address($this->senderEmail, $this->senderName))
            ->to(new Address($data->untrustedEmail))
            ->subject($this->translator->trans('emailVerification.subject', [], self::TRANSLATE_DOMAIN, $user->profile->language))
            ->htmlTemplate($this->getTemplate('emails/verifyMailAdress.{language}.html.twig', $user))
            ->textTemplate($this->getTemplate('emails/verifyMailAdress.{language}.text.twig', $user))
            ->context([
                'name' => $user->getDisplayName(),
                'oldMail' => $data->email,
                'newMail' => $data->untrustedEmail,
                'url' => "{$this->frontendBaseUrl}/profile/verify-mail/{$data->untrustedEmailKey}",
            ])
        ;

        try {
            $this->send($email);
        } catch (TransportExceptionInterface $e) {
            throw new \RuntimeException($e);
        }
    }

    /**
     * Sends the email, retrying once if the SMTP server had closed the connection.
     *
     * The API runs in FrankenPHP worker mode, so the SMTP connection is kept open
     * between requests. When the server closes it while idle (e.g. "421 Timeout -
     * closing connection"), the next send fails. The transport resets itself after
     * that failure and reconnects on the next attempt, so a single retry suffices.
     *
     * @throws TransportExceptionInterface
     */
    private function send(TemplatedEmail $email): void {
        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $e) {
            if (!self::isDroppedConnection($e)) {
                throw $e;
            }
            $this->mailer->send($email);
        }
    }

    private static function isDroppedConnection(TransportExceptionInterface $e): bool {
        if ($e instanceof UnexpectedResponseException && 421 === $e->getCode()) {
            return true;
        }

        return str_contains($e->getMessage(), 'has been closed unexpectedly')
            || str_contains($e->getMessage(), 'Connection could not be established')
            || str_contains($e->getMessage(), 'Unable to write bytes on the wire');
    }

    private function getTemplate(string $templateName, User $user) {
        // TODO: Move this into some configuration
        $languageFallback = [
            'rm-CH-scout' => 'rm',
            'de-CH-scout' => 'de',
            'fr-CH-scout' => 'fr',
            'it-CH-scout' => 'it',
            'rm' => 'de',
        ];

        $language = $user->profile->language ?? 'en';

        while (true) {
            $template = str_replace('{language}', $language, $templateName);

            if ($this->twigEnironment->getLoader()->exists($template)) {
                return $template;
            }

            if (!isset($languageFallback[$language])) {
                $language = 'en';
            } else {
                $language = $languageFallback[$language];
            }
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Service\UserManager;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

final class EmailVerifier
{
    public function __construct(
        private readonly VerifyEmailHelperInterface $verifyEmailHelper,
        private readonly MailerInterface $mailer,
        private readonly UserManager $userManager,
        // привязан в services.yaml (bind: string $mailerFrom → %env(MAILER_FROM)%)
        private readonly string $mailerFrom,
    ) {
    }

    /**
     * Письмо уходит через Messenger (SendEmailMessage маршрутизируется в async).
     * В контексте только скаляры/даты — шаблон рендерится до постановки в очередь.
     */
    public function sendEmailConfirmation(string $verifyEmailRouteName, User $user): void
    {
        $signatureComponents = $this->verifyEmailHelper->generateSignature(
            $verifyEmailRouteName,
            (string) $user->getId(),
            (string) $user->getEmail(),
            ['id' => $user->getId()],
        );

        $email = (new TemplatedEmail())
            ->from(new Address($this->mailerFrom, 'DepGuard'))
            ->to((string) $user->getEmail())
            ->subject('Подтвердите email в DepGuard')
            ->htmlTemplate('emails/verify_email.html.twig')
            ->context([
                'signedUrl' => $signatureComponents->getSignedUrl(),
                'expiresAt' => $signatureComponents->getExpiresAt(),
                'userEmail' => (string) $user->getEmail(),
            ]);

        $this->mailer->send($email);
    }

    /**
     * @throws VerifyEmailExceptionInterface
     */
    public function handleEmailConfirmation(Request $request, User $user): void
    {
        $this->verifyEmailHelper->validateEmailConfirmationFromRequest(
            $request,
            (string) $user->getId(),
            (string) $user->getEmail(),
        );

        $this->userManager->verify($user);
    }
}

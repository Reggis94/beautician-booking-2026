<?php

namespace App\ProAuth\Infrastructure\Mailer;

use App\ProAuth\Application\Mailer\RegistrationEmailConfirmationMailerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Sends the registration email confirmation link, in English, through Symfony Mailer (MAILER_DSN). No Messenger bus is
 * installed, so MailerInterface::send() delivers synchronously.
 *
 * The mailer is injected lazily, so an invalid MAILER_DSN is thrown on send(), where the caller handles it as a
 * delivery failure, instead of while the controller arguments are resolved.
 *
 * The link is the confirmation page route on the configured DEFAULT_URI. ABSOLUTE_URL is not used on purpose: during
 * a request it takes the domain from the Host header, which a client controls. The token is put in the URL fragment
 * so it never reaches the server, its access logs or Referer headers: the confirmation page reads it from
 * window.location.hash.
 */
final class RegistrationEmailConfirmationMailer implements RegistrationEmailConfirmationMailerInterface
{
    public function __construct(
        #[Autowire(lazy: true)]
        private readonly MailerInterface $mailer,
        private readonly UrlGeneratorInterface $urlGenerator,
        #[Autowire('%env(DEFAULT_URI)%')]
        private readonly string $defaultUri,
        #[Autowire('%pro_auth.mailer_from_email%')]
        private readonly string $fromEmail,
        #[Autowire('%pro_auth.mailer_from_name%')]
        private readonly string $fromName
    ) {
    }

    public function sendEmailConfirmationLink(string $proEmail, string $confirmationToken): void
    {
        $confirmationUrl = rtrim($this->defaultUri, '/')
            . $this->urlGenerator->generate('pro_auth_confirm_email_page')
            . '#token=' . $confirmationToken;

        $email = (new TemplatedEmail())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($proEmail)
            ->subject('Confirm your email address')
            ->htmlTemplate('pro_auth/email/registration_email_confirmation.html.twig')
            ->textTemplate('pro_auth/email/registration_email_confirmation.txt.twig')
            ->context(['confirmation_url' => $confirmationUrl]);

        $this->mailer->send($email);
    }
}

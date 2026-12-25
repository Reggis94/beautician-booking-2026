<?php

namespace App\ProAuth\Application\Mailer;

interface RegistrationEmailConfirmationMailerInterface
{
    /**
     * Sends, synchronously, the English email a beautician gets after registering. Its link opens the email
     * confirmation page.
     *
     * Any exception means the email was not delivered. Implementations let the original exception through,
     * unwrapped, so the caller can log exactly what failed.
     *
     * @throws \Throwable
     */
    public function sendEmailConfirmationLink(string $proEmail, string $confirmationToken): void;
}

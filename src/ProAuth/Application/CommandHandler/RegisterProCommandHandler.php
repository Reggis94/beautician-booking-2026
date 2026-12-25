<?php

namespace App\ProAuth\Application\CommandHandler;

use App\ProAuth\Application\Command\RegisterProCommand;
use App\ProAuth\Application\Dao\ProRegistrationDaoInterface;
use App\ProAuth\Application\Exception\RegistrationBusyException;
use App\ProAuth\Application\Mailer\RegistrationEmailConfirmationMailerInterface;
use App\ProAuth\Application\Token\OpaqueToken;
use App\ProAuth\Application\Throttling\RegistrationRateLimit;
use Psr\Log\LoggerInterface;

/**
 * Creates an unconfirmed beautician account and emails its confirmation link, once.
 *
 * The outcome is never returned: the caller answers the same way for a new account, an email that is already
 * taken and an email that could not be delivered. A taken email changes no row and sends no email.
 */
final class RegisterProCommandHandler
{
    public function __construct(
        private readonly ProRegistrationDaoInterface $proRegistrationDao,
        private readonly RegistrationEmailConfirmationMailerInterface $registrationEmailConfirmationMailer,
        private readonly LoggerInterface $logger,
        private readonly RegistrationRateLimit $registrationRateLimit
    ) {
    }

    /** @throws RegistrationBusyException */
    public function __invoke(RegisterProCommand $command): void
    {
        $email = mb_strtolower(trim($command->email));
        $firstName = trim($command->firstName);
        $lastName = trim($command->lastName);

        $this->proRegistrationDao->beginTransaction();

        try {
            $this->proRegistrationDao->lockGlobalRegistration();
            $this->proRegistrationDao->lockEmailForRegistration($email);

            if ($this->proRegistrationDao->isEmailTaken($email)) {
                // Not reported to the caller: the response must not reveal that the email is taken.
                $this->proRegistrationDao->rollBack();

                return;
            }

            $at = $this->proRegistrationDao->currentRegistrationTime();
            $counts = $this->proRegistrationDao->countRegistrationsWithinWindows(
                $this->registrationRateLimit->hourlyWindowSeconds,
                $this->registrationRateLimit->dailyWindowSeconds,
                $at
            );
            if (!$this->registrationRateLimit->isAllowed($counts['hourly'], $counts['daily'])) {
                $this->proRegistrationDao->rollBack();

                return;
            }

            $confirmationToken = OpaqueToken::generate();
            $this->proRegistrationDao->createUnconfirmedPro($email, $firstName, $lastName, $confirmationToken);
            $this->proRegistrationDao->commit();
        } catch (\Throwable $exception) {
            $this->proRegistrationDao->rollBack();

            if ($exception instanceof RegistrationBusyException) {
                $this->logger->warning('Registration lock timed out.');
            }

            throw $exception;
        }

        // After the commit, so the lock is not held while the email is sent.
        $this->sendConfirmationEmail($email, $confirmationToken);
    }

    private function sendConfirmationEmail(string $email, string $confirmationToken): void
    {
        try {
            $this->registrationEmailConfirmationMailer->sendEmailConfirmationLink($email, $confirmationToken);
        } catch (\Throwable $exception) {
            // Any failure, not only a transport one: the response must stay the same as a sent email.
            // confirmation_token_sent_at stays NULL, which records the failed delivery. Never log the token, the
            // email address or the exception trace, whose arguments may contain them.
            // The exception is the original one thrown by the mailer (e.g. IncompleteDsnException,
            // HttpTransportException), so its class tells exactly what failed.
            $this->logger->error(
                'Email confirmation link delivery failed.',
                [
                    'exception_class' => $exception::class,
                    'exception_message' => $exception->getMessage(),
                    'previous_exception_classes' => $this->previousExceptionClasses($exception),
                ]
            );

            return;
        }

        $this->proRegistrationDao->markConfirmationEmailSent($confirmationToken);
    }

    /**
     * Lists the class of each exception nested in the given one, outermost first, e.g. the HTTP client exception
     * behind a Mailer TransportException. Messages are left out: only the outermost one is logged.
     *
     * @return list<class-string<\Throwable>>
     */
    private function previousExceptionClasses(\Throwable $exception): array
    {
        $classes = [];

        for ($previous = $exception->getPrevious(); $previous !== null; $previous = $previous->getPrevious()) {
            $classes[] = $previous::class;
        }

        return $classes;
    }
}

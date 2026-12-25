<?php

namespace App\ProAuth\Application\CommandHandler;

use App\ProAuth\Application\Command\ConfirmProEmailCommand;
use App\ProAuth\Application\Dao\ProRegistrationDaoInterface;
use App\ProAuth\Application\Exception\InvalidEmailConfirmationTokenException;

/**
 * Confirms a beautician's email address from the token of the emailed link. It neither signs the beautician in
 * nor consumes the token: the link stays reusable and confirming again keeps the first confirmation time.
 */
final class ConfirmProEmailCommandHandler
{
    public function __construct(private readonly ProRegistrationDaoInterface $proRegistrationDao)
    {
    }

    /**
     * @throws InvalidEmailConfirmationTokenException
     */
    public function __invoke(ConfirmProEmailCommand $command): void
    {
        $this->proRegistrationDao->beginTransaction();

        try {
            $this->proRegistrationDao->lockProByConfirmationToken($command->token);

            if (!$this->proRegistrationDao->isConfirmationTokenValid($command->token)) {
                throw new InvalidEmailConfirmationTokenException();
            }

            if (!$this->proRegistrationDao->isEmailConfirmedByToken($command->token)) {
                $this->proRegistrationDao->confirmEmail($command->token);
            }

            $this->proRegistrationDao->commit();
        } catch (\Throwable $exception) {
            $this->proRegistrationDao->rollBack();

            throw $exception;
        }
    }
}

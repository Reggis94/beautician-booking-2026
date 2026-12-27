<?php

namespace App\ProAuth\Application\CommandHandler;

use App\ProAuth\Application\Command\ConfirmLoginCommand;
use App\ProAuth\Application\Dao\LoginTokenDaoInterface;
use App\ProAuth\Application\Dao\SessionDaoInterface;
use App\ProAuth\Application\Exception\InvalidLoginTokenException;
use App\ProAuth\Application\Token\OpaqueToken;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class ConfirmLoginCommandHandler
{
    public function __construct(
        private readonly LoginTokenDaoInterface $loginTokenDao,
        private readonly SessionDaoInterface $sessionDao,
        #[Autowire('%pro_auth.login_token_lifetime_seconds%')]
        private readonly int $tokenLifetimeSeconds
    ) {
    }

    /**
     * Opens a new session from a login token that has not expired. The token is not consumed: until it expires it
     * can open other sessions, including in other browsers. Its expiry does not end the sessions already opened.
     *
     * @return string The new session identifier, generated independently from the login token.
     *
     * @throws InvalidLoginTokenException
     */
    public function __invoke(ConfirmLoginCommand $command): string
    {
        $proId = $this->loginTokenDao->findConfirmedProIdByValidToken(
            OpaqueToken::hash($command->token),
            $this->tokenLifetimeSeconds
        );

        if ($proId === null) {
            throw new InvalidLoginTokenException();
        }

        // Never keep a session identifier that existed before login (session fixation).
        $previousSessionId = $command->getPreviousSessionId();
        if ($previousSessionId !== null) {
            $this->sessionDao->revoke(OpaqueToken::hash($previousSessionId));
        }

        $sessionId = OpaqueToken::generate();
        $this->sessionDao->create($proId, OpaqueToken::hash($sessionId));

        return $sessionId;
    }
}

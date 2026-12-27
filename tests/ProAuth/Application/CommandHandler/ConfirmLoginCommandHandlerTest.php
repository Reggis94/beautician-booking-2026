<?php

namespace App\Tests\ProAuth\Application\CommandHandler;

use App\ProAuth\Application\Command\ConfirmLoginCommand;
use App\ProAuth\Application\CommandHandler\ConfirmLoginCommandHandler;
use App\ProAuth\Application\Exception\InvalidLoginTokenException;
use App\ProAuth\Application\Token\OpaqueToken;
use App\ProAuth\Infrastructure\Dao\LoginTokenDao;
use App\ProAuth\Infrastructure\Dao\SessionDao;
use App\Tests\DatabaseTestCase;
use Doctrine\DBAL\ParameterType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Who can sign in with a login token, for how long, and who can keep using a session (#67).
 */
final class ConfirmLoginCommandHandlerTest extends DatabaseTestCase
{
    private LoginTokenDao $loginTokenDao;
    private SessionDao $sessionDao;
    private ConfirmLoginCommandHandler $handler;
    private int $proId;
    private string $loginToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loginTokenDao = new LoginTokenDao($this->connection);
        $this->sessionDao = new SessionDao($this->connection);
        $this->handler = new ConfirmLoginCommandHandler($this->loginTokenDao, $this->sessionDao, 3600);
        $this->proId = (int) $this->connection->fetchOne(
            "INSERT INTO pro (email, confirmed_at) VALUES ('alice@example.com', NOW()) RETURNING id"
        );
        $this->loginToken = OpaqueToken::generate();
        $this->loginTokenDao->create(
            $this->proId,
            OpaqueToken::hash($this->loginToken),
            $this->loginTokenDao->currentTime()
        );
    }

    #[Test]
    public function a_login_token_opens_an_independent_session_each_time_it_is_used(): void
    {
        $firstSessionId = ($this->handler)(new ConfirmLoginCommand($this->loginToken));
        $secondSessionId = ($this->handler)(new ConfirmLoginCommand($this->loginToken));

        self::assertNotSame($firstSessionId, $secondSessionId);
        self::assertTrue($this->isSignedIn($firstSessionId));
        self::assertTrue($this->isSignedIn($secondSessionId));
    }

    #[Test]
    public function a_login_token_is_rejected_from_exactly_60_minutes_after_its_creation(): void
    {
        $tokenHash = OpaqueToken::hash($this->loginToken);
        // NOW() does not move during a transaction, so the limit can be checked to the microsecond.
        $this->connection->beginTransaction();

        $this->connection->executeStatement(
            "UPDATE pro_login_token SET created_at = NOW() - INTERVAL '60 minutes' + INTERVAL '1 microsecond'"
        );
        self::assertSame($this->proId, $this->loginTokenDao->findConfirmedProIdByValidToken($tokenHash, 3600));

        $this->connection->executeStatement(
            "UPDATE pro_login_token SET created_at = NOW() - INTERVAL '60 minutes'"
        );
        self::assertNull($this->loginTokenDao->findConfirmedProIdByValidToken($tokenHash, 3600));
    }

    #[Test]
    public function an_expired_login_token_opens_no_session_but_keeps_the_ones_already_open(): void
    {
        $sessionId = ($this->handler)(new ConfirmLoginCommand($this->loginToken));
        $this->connection->executeStatement(
            "UPDATE pro_login_token SET created_at = created_at - INTERVAL '60 minutes'"
        );

        $this->assertLoginIsRefused();
        self::assertTrue($this->isSignedIn($sessionId));
    }

    #[Test]
    public function a_login_token_whose_email_was_not_delivered_opens_no_session(): void
    {
        $this->loginTokenDao->markDeliveryFailed(OpaqueToken::hash($this->loginToken));

        $this->assertLoginIsRefused();
    }

    #[Test]
    public function an_unknown_login_token_opens_no_session(): void
    {
        $this->loginToken = OpaqueToken::generate();

        $this->assertLoginIsRefused();
    }

    #[Test]
    public function a_login_link_cannot_be_requested_for_an_unknown_email(): void
    {
        self::assertNull($this->loginTokenDao->findConfirmedProIdByEmail('unknown@example.com'));
    }

    #[Test]
    #[DataProvider('accountsWithoutAccess')]
    public function an_unconfirmed_or_deleted_account_has_no_access_even_with_a_token_or_a_session(string $change): void
    {
        $sessionId = ($this->handler)(new ConfirmLoginCommand($this->loginToken));
        self::assertSame($this->proId, $this->loginTokenDao->findConfirmedProIdByEmail('alice@example.com'));

        $this->connection->executeStatement(
            'UPDATE pro SET ' . $change . ' WHERE id = :pro_id',
            ['pro_id' => $this->proId],
            ['pro_id' => ParameterType::INTEGER]
        );

        self::assertNull($this->loginTokenDao->findConfirmedProIdByEmail('alice@example.com'));
        self::assertFalse($this->isSignedIn($sessionId));
        $this->assertLoginIsRefused();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function accountsWithoutAccess(): array
    {
        return [
            'unconfirmed' => ['confirmed_at = NULL'],
            'deleted' => ['deleted_at = NOW()'],
        ];
    }

    private function isSignedIn(string $sessionId): bool
    {
        return $this->sessionDao->findActiveProBySessionHash(OpaqueToken::hash($sessionId)) !== null;
    }

    private function assertLoginIsRefused(): void
    {
        $sessions = $this->countSessions();

        try {
            ($this->handler)(new ConfirmLoginCommand($this->loginToken));
            self::fail('The login token was accepted.');
        } catch (InvalidLoginTokenException) {
            self::assertSame($sessions, $this->countSessions());
        }
    }

    private function countSessions(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM pro_session');
    }
}

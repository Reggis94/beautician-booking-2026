<?php

namespace App\Tests\ProAuth\Application\CommandHandler;

use App\ProAuth\Application\Command\ConfirmProEmailCommand;
use App\ProAuth\Application\CommandHandler\ConfirmProEmailCommandHandler;
use App\ProAuth\Application\Exception\InvalidEmailConfirmationTokenException;
use App\ProAuth\Infrastructure\Dao\ProRegistrationDao;
use App\Tests\DatabaseTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Email confirmation rules, run against the real database: an email is confirmed once, however many times and however
 * concurrently its link is used, and only by the link of an active account.
 */
final class ConfirmProEmailCommandHandlerTest extends DatabaseTestCase
{
    private const FIRST_CONFIRMATION = '2026-01-15 10:00:00+00';

    private ProRegistrationDao $proRegistrationDao;
    private ConfirmProEmailCommandHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->proRegistrationDao = new ProRegistrationDao($this->connection);
        $this->handler = new ConfirmProEmailCommandHandler($this->proRegistrationDao);
        $this->proRegistrationDao->createUnconfirmedPro('alice@example.com', 'Alice', 'Martin', 'token-a');
    }

    #[Test]
    public function using_the_link_again_keeps_the_first_confirmation_time(): void
    {
        ($this->handler)(new ConfirmProEmailCommand('token-a'));
        self::assertNotNull($this->confirmedAtInUtc());
        $this->setFirstConfirmationTime();

        ($this->handler)(new ConfirmProEmailCommand('token-a'));

        self::assertSame(self::FIRST_CONFIRMATION, $this->confirmedAtInUtc());
    }

    #[Test]
    public function a_confirmation_concurrent_with_another_keeps_the_first_confirmation_time(): void
    {
        $otherConnection = $this->openOtherConnection();
        $otherHandler = new ConfirmProEmailCommandHandler(new ProRegistrationDao($otherConnection));

        // The first confirmation is in progress: account locked and confirmed, not committed yet.
        $this->proRegistrationDao->beginTransaction();
        $this->proRegistrationDao->lockProByConfirmationToken('token-a');
        $this->proRegistrationDao->confirmEmail('token-a');
        $this->setFirstConfirmationTime();

        // The second one has to wait for it instead of confirming in parallel.
        $this->assertWaitsForTheFirstTransaction($otherConnection, static function () use ($otherHandler): void {
            $otherHandler(new ConfirmProEmailCommand('token-a'));
        });

        // Once the first one is committed, the second one does not change confirmed_at.
        $this->proRegistrationDao->commit();
        $otherHandler(new ConfirmProEmailCommand('token-a'));
        self::assertSame(self::FIRST_CONFIRMATION, $this->confirmedAtInUtc());
    }

    #[Test]
    public function an_unknown_token_confirms_no_account(): void
    {
        $this->assertTokenIsRejected('unknown-token');

        self::assertNull($this->confirmedAtInUtc());
    }

    #[Test]
    public function the_link_of_a_deleted_account_confirms_nothing(): void
    {
        $this->connection->executeStatement('UPDATE pro SET deleted_at = NOW()');

        $this->assertTokenIsRejected('token-a');

        self::assertNull($this->confirmedAtInUtc());
    }

    /**
     * Catches the exception instead of expecting it, so the test can then check that no row changed.
     */
    private function assertTokenIsRejected(string $token): void
    {
        $rejection = null;

        try {
            ($this->handler)(new ConfirmProEmailCommand($token));
        } catch (InvalidEmailConfirmationTokenException $exception) {
            $rejection = $exception;
        }

        self::assertNotNull($rejection, 'The confirmation token was accepted.');
    }

    private function setFirstConfirmationTime(): void
    {
        $this->connection->executeStatement(
            'UPDATE pro SET confirmed_at = :confirmed_at',
            ['confirmed_at' => self::FIRST_CONFIRMATION]
        );
    }

    /**
     * Reads the only account of the test; null when it is not confirmed.
     */
    private function confirmedAtInUtc(): ?string
    {
        return $this->connection->fetchOne(
            "SELECT to_char(confirmed_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI:SS') || '+00' FROM pro"
        );
    }
}

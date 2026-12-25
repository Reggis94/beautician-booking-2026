<?php

namespace App\Tests\ProAuth\Infrastructure\Dao;

use App\ProAuth\Application\Exception\RegistrationBusyException;
use App\ProAuth\Infrastructure\Dao\ProRegistrationDao;
use App\Tests\DatabaseTestCase;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\Test;

/**
 * Beautician registration and email confirmation rules decided by the database: one active account per email,
 * no overwrite by a duplicate registration, and a confirmation that neither consumes the link nor expires.
 */
final class ProRegistrationDaoTest extends DatabaseTestCase
{
    private ProRegistrationDao $proRegistrationDao;

    protected function setUp(): void
    {
        parent::setUp();

        $this->proRegistrationDao = new ProRegistrationDao($this->connection);
    }

    #[Test]
    public function a_registration_creates_one_unconfirmed_account(): void
    {
        $proId = $this->register('alice@example.com', 'token-a');

        self::assertSame(
            [[
                'email' => 'alice@example.com',
                'firstname' => 'Alice',
                'lastname' => 'Martin',
                'confirmation_token' => 'token-a',
                'is_confirmed' => false,
            ]],
            $this->connection->fetchAllAssociative(
                'SELECT email, firstname, lastname, confirmation_token, confirmed_at IS NOT NULL AS is_confirmed
                   FROM pro'
            )
        );
        self::assertFalse($this->proRegistrationDao->isEmailConfirmed($proId));
    }

    #[Test]
    public function equivalent_email_addresses_cannot_create_duplicate_accounts(): void
    {
        $proId = $this->register('alice@example.com', 'token-a');
        $rejection = null;

        // Even if a write skipped the lock, the check and the normalization, the unique index refuses it.
        try {
            $this->register(' Alice@Example.com ', 'token-b');
        } catch (UniqueConstraintViolationException $exception) {
            $rejection = $exception;
        }

        self::assertNotNull($rejection, 'A second account was created for an equivalent email.');
        self::assertSame(
            [['id' => $proId, 'confirmation_token' => 'token-a']],
            $this->connection->fetchAllAssociative('SELECT id, confirmation_token FROM pro')
        );
    }

    #[Test]
    public function an_email_is_taken_by_an_active_account_with_an_equivalent_email(): void
    {
        $this->insertExistingPro(' Alice@Example.com ');

        self::assertTrue($this->proRegistrationDao->isEmailTaken('alice@example.com'));
        self::assertFalse($this->proRegistrationDao->isEmailTaken('bob@example.com'));
    }

    #[Test]
    public function a_deleted_account_keeps_only_its_exact_email_taken(): void
    {
        $this->insertExistingPro('alice@example.com');
        $this->insertExistingPro('Bob@Example.com');
        $this->connection->executeStatement('UPDATE pro SET deleted_at = NOW()');

        self::assertTrue($this->proRegistrationDao->isEmailTaken('alice@example.com'));
        self::assertFalse($this->proRegistrationDao->isEmailTaken('bob@example.com'));
    }

    #[Test]
    public function a_registration_concurrent_with_one_for_the_same_email_sees_it_as_taken(): void
    {
        $otherConnection = $this->openOtherConnection();
        $otherDao = new ProRegistrationDao($otherConnection);

        // The first registration is in progress: email locked and account inserted, not committed yet.
        $this->proRegistrationDao->beginTransaction();
        $this->proRegistrationDao->lockEmailForRegistration('alice@example.com');
        $this->register('alice@example.com', 'token-a');

        // The second one has to wait for the lock before it can check the email.
        $otherDao->beginTransaction();
        try {
            $otherDao->lockEmailForRegistration('alice@example.com');
            self::fail('The second registration bypassed the email lock.');
        } catch (RegistrationBusyException $exception) {
            self::assertSame('55P03', $exception->getPrevious()->getSQLState());
        }
        $otherDao->rollBack();

        // Once the first one is committed, the second one gets the lock and sees the email as taken.
        $this->proRegistrationDao->commit();
        $otherDao->beginTransaction();
        $otherDao->lockEmailForRegistration('alice@example.com');
        self::assertTrue($otherDao->isEmailTaken('alice@example.com'));
    }

    #[Test]
    public function confirming_marks_the_email_as_confirmed_without_consuming_the_link(): void
    {
        $proId = $this->register('alice@example.com', 'token-a');

        $this->proRegistrationDao->confirmEmail('token-a');

        self::assertTrue($this->proRegistrationDao->isEmailConfirmed($proId));
        self::assertTrue($this->proRegistrationDao->isConfirmationTokenValid('token-a'));
        self::assertSame(
            'token-a',
            $this->connection->fetchOne('SELECT confirmation_token FROM pro WHERE id = ?', [$proId])
        );
    }

    #[Test]
    public function a_link_confirms_however_long_ago_it_was_sent(): void
    {
        $proId = $this->register('alice@example.com', 'token-a');
        $this->connection->executeStatement(
            "UPDATE pro
                SET created_at = '2000-01-01 00:00:00+00', confirmation_token_sent_at = '2000-01-01 00:00:00+00'
              WHERE id = ?",
            [$proId]
        );

        self::assertTrue($this->proRegistrationDao->isConfirmationTokenValid('token-a'));
        $this->proRegistrationDao->confirmEmail('token-a');
        self::assertTrue($this->proRegistrationDao->isEmailConfirmed($proId));
    }

    #[Test]
    public function an_existing_account_without_a_link_is_not_confirmed(): void
    {
        $proId = $this->insertExistingPro('existing@example.com');

        self::assertFalse($this->proRegistrationDao->isEmailConfirmed($proId));
    }

    /**
     * Creates an account and returns its ID.
     */
    private function register(string $email, string $confirmationToken): int
    {
        $this->proRegistrationDao->createUnconfirmedPro($email, 'Alice', 'Martin', $confirmationToken);

        return (int) $this->connection->fetchOne(
            'SELECT id FROM pro WHERE confirmation_token = ?',
            [$confirmationToken]
        );
    }

    /**
     * An account created before registration existed, or by an administrator: no confirmation columns set.
     */
    private function insertExistingPro(string $email): int
    {
        return (int) $this->connection->fetchOne(
            'INSERT INTO pro (email, link_slug) VALUES (:email, :link_slug) RETURNING id',
            ['email' => $email, 'link_slug' => 'existing-' . substr(md5($email), 0, 6)]
        );
    }
}

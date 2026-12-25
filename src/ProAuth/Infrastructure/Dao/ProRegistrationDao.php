<?php

namespace App\ProAuth\Infrastructure\Dao;

use App\ProAuth\Application\Dao\ProRegistrationDaoInterface;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;

final class ProRegistrationDao implements ProRegistrationDaoInterface
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function beginTransaction(): void
    {
        $this->connection->beginTransaction();
    }

    public function commit(): void
    {
        $this->connection->commit();
    }

    public function rollBack(): void
    {
        $this->connection->rollBack();
    }

    public function lockEmailForRegistration(string $email): void
    {
        // An advisory lock, because there is no row to lock before the account exists. PostgreSQL releases it when the
        // transaction ends. Two emails with the same hash would only wait for each other.
        $this->connection->executeStatement(
            'SELECT pg_advisory_xact_lock(hashtextextended(:lock_name, 0))',
            ['lock_name' => 'pro-registration:' . $email],
            ['lock_name' => Types::STRING]
        );
    }

    public function isEmailTaken(string $email): bool
    {
        // Same rules as the unique constraints uq_pro_email and uq_pro_active_email_normalized.
        return (bool) $this->connection->fetchOne(
            'SELECT EXISTS (
                SELECT 1 FROM pro
                 WHERE email = :email
                    OR (LOWER(TRIM(email)) = :email AND deleted_at IS NULL)
             )',
            ['email' => $email],
            ['email' => Types::STRING]
        );
    }

    public function createUnconfirmedPro(
        string $email,
        string $firstName,
        string $lastName,
        string $confirmationToken
    ): void {
        // created_at keeps its NOW() default: a TIMESTAMPTZ instant, independent of the session timezone.
        $this->connection->executeStatement(
            'INSERT INTO pro (email, firstname, lastname, confirmation_token)
             VALUES (:email, :firstname, :lastname, :confirmation_token)',
            [
                'email' => $email,
                'firstname' => $firstName,
                'lastname' => $lastName,
                'confirmation_token' => $confirmationToken,
            ],
            [
                'email' => Types::STRING,
                'firstname' => Types::STRING,
                'lastname' => Types::STRING,
                'confirmation_token' => Types::STRING,
            ]
        );
    }

    public function markConfirmationEmailSent(string $confirmationToken): void
    {
        $this->connection->executeStatement(
            'UPDATE pro
                SET confirmation_token_sent_at = NOW()
              WHERE confirmation_token = :confirmation_token',
            ['confirmation_token' => $confirmationToken],
            ['confirmation_token' => Types::STRING]
        );
    }

    public function lockProByConfirmationToken(string $confirmationToken): void
    {
        $this->connection->executeStatement(
            'SELECT id FROM pro WHERE confirmation_token = :confirmation_token FOR UPDATE',
            ['confirmation_token' => $confirmationToken],
            ['confirmation_token' => Types::STRING]
        );
    }

    public function isConfirmationTokenValid(string $confirmationToken): bool
    {
        return (bool) $this->connection->fetchOne(
            'SELECT EXISTS (
                SELECT 1 FROM pro
                 WHERE confirmation_token = :confirmation_token
                   AND deleted_at IS NULL
             )',
            ['confirmation_token' => $confirmationToken],
            ['confirmation_token' => Types::STRING]
        );
    }

    public function isEmailConfirmedByToken(string $confirmationToken): bool
    {
        return (bool) $this->connection->fetchOne(
            'SELECT EXISTS (
                SELECT 1 FROM pro
                 WHERE confirmation_token = :confirmation_token
                   AND confirmed_at IS NOT NULL
             )',
            ['confirmation_token' => $confirmationToken],
            ['confirmation_token' => Types::STRING]
        );
    }

    public function confirmEmail(string $confirmationToken): void
    {
        $this->connection->executeStatement(
            'UPDATE pro
                SET confirmed_at = NOW()
              WHERE confirmation_token = :confirmation_token',
            ['confirmation_token' => $confirmationToken],
            ['confirmation_token' => Types::STRING]
        );
    }

    public function isEmailConfirmed(int $proId): bool
    {
        return (bool) $this->connection->fetchOne(
            'SELECT EXISTS (
                SELECT 1 FROM pro
                 WHERE id = :pro_id
                   AND confirmed_at IS NOT NULL
                   AND deleted_at IS NULL
             )',
            ['pro_id' => $proId],
            ['pro_id' => Types::INTEGER]
        );
    }
}

<?php

namespace App\ProAuth\Application\Dao;

/**
 * Beautician accounts and their email confirmation, stored in the `pro` table.
 *
 * Emails are passed normalized (trimmed, lowercase). Each method does one thing: the write methods check nothing, so
 * the caller locks, checks, then writes, all in one transaction (ADR 0025).
 * Registration reads and insertion also throw RegistrationBusyException on a lock timeout
 * while the transaction-local timeout set by the registration locks is active.
 */
interface ProRegistrationDaoInterface
{
    public function beginTransaction(): void;

    public function commit(): void;

    public function rollBack(): void;

    /**
     * Waits up to five seconds for global admission, inside the caller's transaction.
     *
     * @throws \App\ProAuth\Application\Exception\RegistrationBusyException
     */
    public function lockGlobalRegistration(): void;

    /** Database UTC instant sampled after acquiring the global lock, not the transaction start time. */
    public function currentRegistrationTime(): string;

    /** @return array{hourly: int, daily: int} Counts all states in (at - window, at]. */
    public function countRegistrationsWithinWindows(int $hourlySeconds, int $dailySeconds, string $at): array;

    /**
     * Makes any other registration of the same email wait until the current transaction ends.
     * Waits up to five seconds inside the caller's transaction.
     *
     * @throws \App\ProAuth\Application\Exception\RegistrationBusyException
     */
    public function lockEmailForRegistration(string $email): void;

    /**
     * Whether the email cannot be registered: an active account has the same normalized email, or any account,
     * deleted included, has exactly this email.
     */
    public function isEmailTaken(string $email): bool;

    /**
     * Creates an unconfirmed beautician account holding the confirmation token.
     *
     * The account has no public page link (link_slug) yet.
     */
    public function createUnconfirmedPro(
        string $email,
        string $firstName,
        string $lastName,
        string $confirmationToken
    ): void;

    /**
     * Records that the confirmation email of the given token was delivered.
     */
    public function markConfirmationEmailSent(string $confirmationToken): void;

    /**
     * Makes any other confirmation with the same token wait until the current transaction ends.
     */
    public function lockProByConfirmationToken(string $confirmationToken): void;

    /**
     * Whether an active beautician holds the token. It stays valid once the email is confirmed.
     */
    public function isConfirmationTokenValid(string $confirmationToken): bool;

    /**
     * Whether the email of the beautician holding the token is already confirmed.
     */
    public function isEmailConfirmedByToken(string $confirmationToken): bool;

    /**
     * Sets the confirmation time of the beautician holding the token to now.
     */
    public function confirmEmail(string $confirmationToken): void;

    /**
     * Whether the active beautician has confirmed their email address.
     */
    public function isEmailConfirmed(int $proId): bool;
}

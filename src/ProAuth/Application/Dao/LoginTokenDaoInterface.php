<?php

namespace App\ProAuth\Application\Dao;

/**
 * Login tokens, stored hashed in `pro_login_token`. Each row is also one accepted login link request, counted by the
 * rate limits.
 *
 * Instants (`$atUtc`) are database UTC times returned by currentTime(). The write methods check nothing: the caller
 * locks, checks, then writes, all in one transaction (ADR 0025).
 */
interface LoginTokenDaoInterface
{
    /**
     * Returns the ID of the active beautician with this normalized (trimmed, lowercase) email, once confirmed.
     */
    public function findConfirmedProIdByEmail(string $email): ?int;

    public function beginTransaction(): void;

    public function commit(): void;

    public function rollBack(): void;

    /**
     * Handles login link requests of all beauticians one after the other until the transaction ends, so concurrent
     * requests cannot exceed the per-account or global limits. Independent from the registration lock.
     *
     * Each lock wait of the transaction is then limited to five seconds.
     *
     * @throws \App\ProAuth\Application\Exception\LoginLinkBusyException
     */
    public function lockLoginLinkRequests(): void;

    /**
     * Database UTC instant when called, not when the transaction started.
     */
    public function currentTime(): string;

    /**
     * Number of login tokens created for the beautician in (atUtc - windowSeconds, atUtc].
     *
     * @throws \App\ProAuth\Application\Exception\LoginLinkBusyException
     */
    public function countTokensCreatedForProWithinWindow(int $proId, int $windowSeconds, string $atUtc): int;

    /**
     * Number of login tokens created for all beauticians in (atUtc - windowSeconds, atUtc].
     *
     * @throws \App\ProAuth\Application\Exception\LoginLinkBusyException
     */
    public function countTokensCreatedForAllProsWithinWindow(int $windowSeconds, string $atUtc): int;

    /**
     * @throws \App\ProAuth\Application\Exception\LoginLinkBusyException
     */
    public function create(int $proId, string $tokenHash, string $atUtc): void;

    /**
     * Makes a token unusable because its email was not delivered. The row is kept, so the request still counts in
     * the rate limits.
     */
    public function markDeliveryFailed(string $tokenHash): void;

    /**
     * Returns the beautician of a delivered token created less than the given number of seconds ago (database time),
     * when the beautician is active and confirmed. The token is not consumed.
     */
    public function findConfirmedProIdByValidToken(string $tokenHash, int $lifetimeSeconds): ?int;
}

<?php

namespace App\ProAuth\Application\Token;

/**
 * Cryptographically secure, unpredictable token of the emailed confirmation link.
 *
 * Stored as is, because it only confirms an email address. A token that gives access to an account (e.g. login) must
 * be stored hashed instead.
 */
final class OpaqueToken
{
    public const PATTERN = '/^[0-9a-f]{64}$/D';
    private const RANDOM_BYTES = 32;

    public static function generate(): string
    {
        return bin2hex(random_bytes(self::RANDOM_BYTES));
    }

    public static function isWellFormed(string $token): bool
    {
        return preg_match(self::PATTERN, $token) === 1;
    }
}

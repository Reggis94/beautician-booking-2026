<?php

namespace App\ProAuth\Application\Token;

/**
 * Cryptographically secure, unpredictable secrets: email confirmation tokens, login tokens and session identifiers,
 * each generated independently.
 *
 * Login tokens and session identifiers give access to an account, so only their SHA-256 hash is stored. The email
 * confirmation token only confirms an email address and is stored as is.
 */
final class OpaqueToken
{
    public const PATTERN = '/^[0-9a-f]{64}$/D';
    private const RANDOM_BYTES = 32;

    public static function generate(): string
    {
        return bin2hex(random_bytes(self::RANDOM_BYTES));
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function isWellFormed(string $token): bool
    {
        return preg_match(self::PATTERN, $token) === 1;
    }
}

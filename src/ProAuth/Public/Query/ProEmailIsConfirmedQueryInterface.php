<?php

namespace App\ProAuth\Public\Query;

/**
 * Email confirmation state of a beautician, for the domains that must refuse unconfirmed accounts (login and
 * protected routes, #67).
 */
interface ProEmailIsConfirmedQueryInterface
{
    /**
     * False for an unknown, deleted or unconfirmed beautician.
     */
    public function isProEmailConfirmed(int $proId): bool;
}

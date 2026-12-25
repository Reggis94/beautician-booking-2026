<?php

namespace App\ProAuth\Public\Query;

use App\ProAuth\Application\Dao\ProRegistrationDaoInterface;

final class ProEmailIsConfirmed implements ProEmailIsConfirmedQueryInterface
{
    public function __construct(private readonly ProRegistrationDaoInterface $proRegistrationDao)
    {
    }

    public function isProEmailConfirmed(int $proId): bool
    {
        return $this->proRegistrationDao->isEmailConfirmed($proId);
    }
}

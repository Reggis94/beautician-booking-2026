<?php

namespace App\ProAuth\Application\Command;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * A beautician's registration. Only these three fields are collected: no password, no customer-account fields.
 * Lengths match the `pro` columns.
 */
final class RegisterProCommand
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Email(normalizer: 'trim')]
        #[Assert\Length(max: 255, normalizer: 'trim')]
        public readonly string $email,
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 50, normalizer: 'trim')]
        public readonly string $firstName,
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 50, normalizer: 'trim')]
        public readonly string $lastName
    ) {
    }
}

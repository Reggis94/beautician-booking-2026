<?php

namespace App\ProAuth\Application\Command;

use App\ProAuth\Application\Token\OpaqueToken;
use Symfony\Component\Validator\Constraints as Assert;

final class ConfirmProEmailCommand
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Regex(pattern: OpaqueToken::PATTERN)]
        public readonly string $token
    ) {
    }
}

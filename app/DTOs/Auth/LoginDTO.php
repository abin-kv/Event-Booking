<?php

declare(strict_types=1);

namespace App\DTOs\Auth;

use SensitiveParameter;

final readonly class LoginDTO
{
    public function __construct(
        public string $email,
        #[SensitiveParameter]
        public string $password,
        public string $deviceName = 'api-token',
    ) {}
}

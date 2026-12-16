<?php

declare(strict_types=1);

namespace App\DTOs\Auth;

use App\Enums\UserRole;
use SensitiveParameter;

final readonly class RegisterDTO
{
    public function __construct(
        public string $name,
        public string $email,
        #[SensitiveParameter]
        public string $password,
        public UserRole $role,
        public ?string $phoneNumber = null,
        public ?string $place = null,
        public string $deviceName = 'api-token',
    ) {}
}

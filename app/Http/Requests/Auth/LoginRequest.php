<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\DTOs\Auth\LoginDTO;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function toDto(): LoginDTO
    {
        /** @var array{email: string, password: string, device_name?: string|null} $validated */
        $validated = $this->validated();

        return new LoginDTO(
            email: $validated['email'],
            password: $validated['password'],
            deviceName: $validated['device_name'] ?? 'api-token',
        );
    }
}

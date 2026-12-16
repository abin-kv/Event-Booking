<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\DTOs\Auth\RegisterDTO;
use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone_number' => ['nullable', 'string', 'max:20'],
            'place' => ['nullable', 'string', 'max:255'],
            'role' => ['required', 'string', Rule::in(UserRole::registerable())],
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function toDto(): RegisterDTO
    {
        /** @var array{
         *     name: string,
         *     email: string,
         *     password: string,
         *     role: string,
         *     phone_number?: string|null,
         *     place?: string|null,
         *     device_name?: string|null
         * } $validated
         */
        $validated = $this->validated();

        return new RegisterDTO(
            name: $validated['name'],
            email: $validated['email'],
            password: $validated['password'],
            role: UserRole::from($validated['role']),
            phoneNumber: $validated['phone_number'] ?? null,
            place: $validated['place'] ?? null,
            deviceName: $validated['device_name'] ?? 'api-token',
        );
    }
}

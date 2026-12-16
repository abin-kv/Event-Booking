<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\Auth\LoginDTO;
use App\DTOs\Auth\RegisterDTO;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

class AuthService
{
    /**
     * @return array{user: User, token: string}
     */
    public function register(RegisterDTO $dto): array
    {
        $user = User::create([
            'name' => $dto->name,
            'email' => strtolower(trim($dto->email)),
            'phone_number' => $dto->phoneNumber,
            'place' => $dto->place,
            'role' => $dto->role,
            'password' => $dto->password,
        ]);

        $token = $user->createToken($dto->deviceName)->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
        ];
    }

    /**
     * @return array{user: User, token: string}
     */
    public function login(LoginDTO $dto): array
    {
        $user = User::where('email', strtolower(trim($dto->email)))->first();

        if (! $user instanceof User || ! Hash::check($dto->password, $user->password)) {
            throw new AuthenticationException('Invalid email or password.');
        }

        $token = $user->createToken($dto->deviceName)->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
        ];
    }

    public function logout(User $user): void
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
    }

    /**
     * @return list<array{id: int|string, name: string, is_current: bool, last_used_at: string|null, created_at: string|null}>
     */
    public function listTokens(User $user): array
    {
        $currentToken = $user->currentAccessToken();
        $currentId = $currentToken instanceof PersonalAccessToken ? $currentToken->id : null;

        return $user->tokens()
            ->select(['id', 'name', 'last_used_at', 'created_at'])
            ->get()
            ->map(static fn (PersonalAccessToken $token): array => [
                'id' => $token->id,
                'name' => $token->name,
                'is_current' => $token->id === $currentId,
                'last_used_at' => $token->last_used_at?->toISOString(),
                'created_at' => $token->created_at?->toISOString(),
            ])
            ->all();
    }

    public function revokeToken(User $user, int $tokenId): bool
    {
        return $user->tokens()->where('id', $tokenId)->delete() > 0;
    }
}

<?php

namespace App\Services;

use App\Exceptions\Auth\InvalidCredentialsException;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthService
{
    public function __construct()
    {
        Auth::shouldUse('api');
    }

    public function register(
        string $username,
        string $firstName,
        string $lastName,
        string $email,
        string $password,
        string $birthdate
    ): array {
        $user = User::create([
            'username' => $username,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $email,
            'password' => $password,
            'birthdate' => $birthdate,
        ]);

        return $this->getAuthResponse($user);
    }

    public function login(string $email, string $password): array
    {
        $user = User::where('email', $email)->first();

        if (!$user || !Hash::check($password, $user->password)) {
            throw new InvalidCredentialsException();
        }

        return $this->getAuthResponse($user);
    }

    /** Revokes only the Sanctum token used for this request. */
    public function logout(): void
    {
        $token = Auth::user()?->currentAccessToken();
        if ($token && method_exists($token, 'delete')) {
            $token->delete();
        }
    }

    private function getAuthResponse(User $user): array
    {
        return [
            'user' => $user,
            'token' => $user->createToken('api')->plainTextToken,
            'token_type' => 'bearer',
            // Null unless SANCTUM_TOKEN_EXPIRATION is configured.
            'expires_in' => config('sanctum.expiration')
                ? (int) config('sanctum.expiration') * 60
                : null,
        ];
    }
}

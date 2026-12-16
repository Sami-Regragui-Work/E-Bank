<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;

class AuthController extends Controller
{
    public function __construct(private AuthService $authService)
    {
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        $result = $this->authService->register(
            $data['username'],
            $data['first_name'],
            $data['last_name'],
            $data['email'],
            $data['password'],
            $data['birthdate'],
        );

        return $this->tokenResponse($result, 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $data = $request->validated();

        return $this->tokenResponse(
            $this->authService->login($data['email'], $data['password'])
        );
    }

    /**
     * Deliberately outside the auth:api middleware: an expired-but-refreshable
     * token must still reach AuthService::refresh(). A missing/invalid token
     * raises a JWT exception, rendered as 401 in bootstrap/app.php.
     */
    public function refresh(): JsonResponse
    {
        return $this->tokenResponse($this->authService->refresh());
    }

    public function logout(): JsonResponse
    {
        $this->authService->logout();

        return response()->json(['message' => 'Successfully logged out.']);
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function tokenResponse(array $result, int $status = 200): JsonResponse
    {
        $data = [
            'token' => $result['token'],
            'token_type' => $result['token_type'],
            'expires_in' => $result['expires_in'] ?? null,
        ];

        if (isset($result['user'])) {
            $data = ['user' => new UserResource($result['user'])] + $data;
        }

        return response()->json(['data' => $data], $status);
    }
}

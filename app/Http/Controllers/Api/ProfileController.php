<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;

class ProfileController extends Controller
{
    public function __construct(private UserService $userService)
    {
    }

    public function show(): UserResource
    {
        return new UserResource($this->userService->getProfile());
    }

    public function update(UpdateProfileRequest $request): UserResource
    {
        $data = $request->validated();

        return new UserResource($this->userService->updateProfile(
            $data['first_name'],
            $data['last_name'],
            $data['birthdate'] ?? null,
        ));
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $data = $request->validated();

        $this->userService->changePassword($data['current_password'], $data['password']);

        return response()->json(['message' => 'Password updated.']);
    }
}

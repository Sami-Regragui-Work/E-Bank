<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BlockAccountRequest;
use App\Http\Resources\AccountResource;
use App\Http\Resources\BlockedAccountResource;
use App\Models\Account;
use App\Services\AdminService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** All actions sit behind the auth:sanctum + admin middleware (routes/api.php). */
class AdminAccountController extends Controller
{
    public function __construct(private AdminService $adminService)
    {
    }

    public function index(): AnonymousResourceCollection
    {
        return AccountResource::collection($this->adminService->listAccounts());
    }

    public function block(BlockAccountRequest $request, Account $account): BlockedAccountResource
    {
        return new BlockedAccountResource(
            $this->adminService->blockAccount($account, $request->validated('reason'))
        );
    }

    public function unblock(Account $account): AccountResource
    {
        return new AccountResource($this->adminService->unblockAccount($account));
    }

    public function close(Account $account): AccountResource
    {
        return new AccountResource($this->adminService->closeAccount($account));
    }
}

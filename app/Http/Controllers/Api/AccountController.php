<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAccountRequest;
use App\Http\Requests\StoreCoOwnerRequest;
use App\Http\Resources\AccountResource;
use App\Http\Resources\AccountUserResource;
use App\Models\Account;
use App\Services\AccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AccountController extends Controller
{
    public function __construct(private AccountService $accountService)
    {
    }

    /** Accounts the authenticated user belongs to. */
    public function index(): AnonymousResourceCollection
    {
        return AccountResource::collection($this->accountService->listAccounts());
    }

    public function store(StoreAccountRequest $request): JsonResponse
    {
        $data = $request->validated();

        $account = $this->accountService->createAccount(
            $data['type'],
            $data['guardian_id'] ?? null,
            $data['minor_user_id'] ?? null,
        );

        return (new AccountResource($account))->response()->setStatusCode(201);
    }

    /** 404 when the authenticated user is not a member of the account. */
    public function show(int $account): AccountResource
    {
        return new AccountResource($this->accountService->getAccount($account));
    }

    /** Current balance of an account the authenticated user belongs to. */
    public function balance(int $account): JsonResponse
    {
        $model = $this->accountService->getAccount($account);

        return response()->json(['data' => [
            'account_id' => $model->id,
            'rib' => $model->RIB,
            'balance' => $model->balance,
            'status' => $model->status,
        ]]);
    }

    public function addCoOwner(StoreCoOwnerRequest $request, Account $account): JsonResponse
    {
        $membership = $this->accountService->addCoOwner($account, (int) $request->validated('user_id'));

        return (new AccountUserResource($membership))->response()->setStatusCode(201);
    }

    public function removeCoOwner(Account $account, int $user): AccountResource
    {
        return new AccountResource($this->accountService->removeCoOwner($account, $user));
    }

    public function convertMinor(Account $account): AccountResource
    {
        return new AccountResource($this->accountService->convertMinorToCurrent($account));
    }

    public function requestClosure(Account $account): AccountResource
    {
        return new AccountResource($this->accountService->requestClosure($account));
    }
}

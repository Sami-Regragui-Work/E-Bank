<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\Account\UnauthorizedAccountAccessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\AmountRequest;
use App\Http\Requests\StoreTransferRequest;
use App\Http\Resources\DepositResource;
use App\Http\Resources\TransferResource;
use App\Http\Resources\WithdrawalResource;
use App\Models\Account;
use App\Services\DepositService;
use App\Services\TransferService;
use App\Services\WithdrawalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TransactionController extends Controller
{
    public function __construct(
        private DepositService $depositService,
        private WithdrawalService $withdrawalService,
        private TransferService $transferService,
    ) {
    }

    public function deposits(Request $request, Account $account): AnonymousResourceCollection
    {
        $this->ensureMember($request, $account);

        return DepositResource::collection(
            $account->deposits()->latest('created_at')->latest('id')->get()
        );
    }

    /** Any authenticated user may deposit into an active account (existing rule). */
    public function storeDeposit(AmountRequest $request, Account $account): JsonResponse
    {
        $deposit = $this->depositService->makeDeposit(
            $account->id,
            (float) $request->validated('amount'),
        );

        return (new DepositResource($deposit))->response()->setStatusCode(201);
    }

    public function withdrawals(Request $request, Account $account): AnonymousResourceCollection
    {
        $this->ensureMember($request, $account);

        return WithdrawalResource::collection(
            $account->withdrawals()->latest('created_at')->latest('id')->get()
        );
    }

    public function storeWithdrawal(AmountRequest $request, Account $account): JsonResponse
    {
        $withdrawal = $this->withdrawalService->makeWithdrawal(
            $account->id,
            (float) $request->validated('amount'),
        );

        return (new WithdrawalResource($withdrawal))->response()->setStatusCode(201);
    }

    /** Incoming and outgoing transfers of the account, newest first. */
    public function transfers(Request $request, Account $account): AnonymousResourceCollection
    {
        $this->ensureMember($request, $account);

        $transfers = $account->outgoingTransfers()
            ->orWhere('receiver_account_id', $account->id)
            ->latest('created_at')->latest('id')->get();

        return TransferResource::collection($transfers);
    }

    public function storeTransfer(StoreTransferRequest $request, Account $account): JsonResponse
    {
        $data = $request->validated();

        $transfer = $this->transferService->initiateTransfer(
            $account->id,
            (int) $data['receiver_account_id'],
            (float) $data['amount'],
        );

        return (new TransferResource($transfer))->response()->setStatusCode(201);
    }

    private function ensureMember(Request $request, Account $account): void
    {
        if (!$account->users()->where('user_id', $request->user('api')->id)->exists()) {
            throw new UnauthorizedAccountAccessException();
        }
    }
}

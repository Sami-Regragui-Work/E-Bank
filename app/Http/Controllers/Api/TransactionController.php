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
            isset($data['receiver_account_id']) ? (int) $data['receiver_account_id'] : null,
            (float) $data['amount'],
            isset($data['beneficiary_id']) ? (int) $data['beneficiary_id'] : null,
        );

        return (new TransferResource($transfer))->response()->setStatusCode(201);
    }

    /**
     * Unified history: deposits, withdrawals and incoming/outgoing transfers
     * merged newest-first. Amounts are signed from this account's point of
     * view (credit positive, debit negative).
     */
    public function history(Request $request, Account $account): JsonResponse
    {
        $this->ensureMember($request, $account);

        $entries = collect()
            ->concat($account->deposits()->get()->map(fn ($d) => [
                'id' => $d->id, 'type' => 'DEPOSIT', 'direction' => 'CREDIT',
                'amount' => $d->amount, 'status' => 'COMPLETED',
                'counterparty_account_id' => null,
                'created_at' => $d->created_at?->toISOString(),
            ]))
            ->concat($account->withdrawals()->get()->map(fn ($wd) => [
                'id' => $wd->id, 'type' => 'WITHDRAWAL', 'direction' => 'DEBIT',
                'amount' => '-'.$wd->amount, 'status' => 'COMPLETED',
                'counterparty_account_id' => null,
                'created_at' => $wd->created_at?->toISOString(),
            ]))
            ->concat(\App\Models\Transfer::where('sender_account_id', $account->id)
                ->orWhere('receiver_account_id', $account->id)->get()
                ->map(fn ($tr) => [
                    'id' => $tr->id, 'type' => 'TRANSFER',
                    'direction' => $tr->sender_account_id === $account->id ? 'DEBIT' : 'CREDIT',
                    'amount' => $tr->sender_account_id === $account->id ? '-'.$tr->amount : $tr->amount,
                    'status' => $tr->status,
                    'counterparty_account_id' => $tr->sender_account_id === $account->id
                        ? $tr->receiver_account_id : $tr->sender_account_id,
                    'created_at' => $tr->created_at?->toISOString(),
                ]))
            // Newest first; type breaks same-second ties deterministically.
            ->sortByDesc(fn ($e) => [$e['created_at'], match ($e['type']) {
                'TRANSFER' => 3, 'WITHDRAWAL' => 2, default => 1,
            }])->values();

        return response()->json(['data' => $entries]);
    }

    private function ensureMember(Request $request, Account $account): void
    {
        if (!$account->users()->where('user_id', $request->user()->id)->exists()) {
            throw new UnauthorizedAccountAccessException();
        }
    }
}

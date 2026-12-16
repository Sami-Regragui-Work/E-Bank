<?php

namespace App\Services;

use App\Exceptions\Account\{DailyLimitExceededException, InsufficientBalanceException, MonthlyWithdrawalLimitException, GuardianRequiredException};
use App\Exceptions\Transfer\SameAccountTransferException;
use App\Models\{Account, Beneficiary, Transfer, User};
use App\Repositories\AccountUserRepository;
use Illuminate\Support\Facades\{Auth, DB};

class TransferService
{
    public function __construct(private AccountUserRepository $accountUserRepo)
    {
        Auth::shouldUse('api');
    }

    /**
     * Atomic transfer: both account rows are locked (in id order, to avoid
     * deadlocks) inside one transaction, every balance/limit check runs
     * against the locked rows, and debit + credit + record commit or roll
     * back together.
     */
    public function initiateTransfer(int $fromAccountId, ?int $receiverAccountId, float $amount, ?int $beneficiaryId = null): Transfer
    {
        $sender = Auth::user();

        if ($receiverAccountId === null) {
            $beneficiary = Beneficiary::where('user_id', $sender->id)->findOrFail($beneficiaryId);
            // A beneficiary whose RIB is not a local account cannot receive
            // an internal transfer yet; surface that as a 404 on the account.
            $receiverAccountId = Account::where('RIB', $beneficiary->rib)->firstOrFail()->id;
        }

        if ($fromAccountId === $receiverAccountId) {
            throw new SameAccountTransferException();
        }

        return DB::transaction(function () use ($fromAccountId, $receiverAccountId, $amount, $sender) {
            $locked = Account::whereIn('id', [$fromAccountId, $receiverAccountId])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $fromAccount = $locked->get($fromAccountId);
            $receiverAccount = $locked->get($receiverAccountId);

            // Source must be an ACTIVE account of the sender, destination ACTIVE.
            if (!$fromAccount || !$fromAccount->isActive()
                || !$fromAccount->users()->where('user_id', $sender->id)->exists()) {
                abort(404);
            }
            if (!$receiverAccount || !$receiverAccount->isActive()) {
                abort(404);
            }

            $this->validateTransfer($fromAccount, $amount, $sender);

            $transfer = Transfer::create([
                'sender_id' => $sender->id,
                'sender_account_id' => $fromAccount->id,
                'receiver_account_id' => $receiverAccount->id,
                'amount' => $amount,
                'status' => Transfer::STATUS_PENDING,
            ]);

            $fromAccount->decrement('balance', $amount);
            $receiverAccount->increment('balance', $amount);
            $transfer->update(['status' => Transfer::STATUS_COMPLETED]);

            return $transfer->fresh(['senderAccount', 'receiverAccount']);
        });
    }

    private function validateTransfer(Account $fromAccount, float $amount, User $sender): void
    {
        $todayTransfers = $fromAccount->outgoingTransfers()
            ->whereDate('created_at', today())
            ->where('status', Transfer::STATUS_COMPLETED)
            ->sum('amount');

        $todayLimit = $fromAccount->daily_transaction_limit;
        if (($todayTransfers + $amount) > $todayLimit) {
            throw new DailyLimitExceededException();
        }

        $overdraft = $fromAccount->type->overdraft_limit ?? 0;
        if (($fromAccount->balance - $amount) < -$overdraft) {
            throw new InsufficientBalanceException();
        }

        if ($fromAccount->isMinor() && !$this->accountUserRepo->isGuardian($sender, $fromAccount)) {
            throw new GuardianRequiredException();
        }

        $monthlyWithdrawals = $fromAccount->outgoingTransfers()
            ->whereYear('created_at', today()->year)
            ->whereMonth('created_at', today()->month)
            ->where('status', Transfer::STATUS_COMPLETED)
            ->count();

        $monthlyLimit = $fromAccount->monthly_withdrawal_limit;
        if ($monthlyLimit > 0 && $monthlyWithdrawals >= $monthlyLimit) {
            throw new MonthlyWithdrawalLimitException();
        }
    }
}

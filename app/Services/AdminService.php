<?php

namespace App\Services;

use App\Exceptions\Account\{AccountClosedException, NonZeroBalanceException, PendingClosureConsentException, AccountNotActiveException, AccountNotBlockedException};
use App\Models\{Account, AccountUser, BlockedAccount, Role};
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class AdminService
{
    /** Every account, for the admin listing endpoint. */
    public function listAccounts(): Collection
    {
        return Account::with('type')->orderBy('id')->get();
    }

    public function blockAccount(Account $account, string $reason): BlockedAccount
    {
        if (!$account->isActive()) {
            throw new AccountNotActiveException();
        }

        return DB::transaction(function () use ($account, $reason) {
            $account->update(['status' => Account::STATUS_BLOCKED]);

            return BlockedAccount::updateOrCreate(
                ['account_id' => $account->id],
                [
                    'admin_id' => auth('api')->id(),
                    'blocked_at' => now(),
                    'reason' => $reason,
                    'fee_failed' => false,
                ]
            )->fresh(['account.type']);
        });
    }

    public function unblockAccount(Account $account): Account
    {
        if (!$account->isBlocked()) {
            throw new AccountNotBlockedException();
        }

        return DB::transaction(function () use ($account) {
            $account->update(['status' => Account::STATUS_ACTIVE]);
            $account->blockedAccount()->delete();

            return $account->fresh(['type', 'users']);
        });
    }

    public function closeAccount(Account $account): Account
    {
        if ($account->isClosed()) {
            throw new AccountClosedException();
        }

        if ((float) $account->balance !== 0.0) {
            throw new NonZeroBalanceException();
        }

        $pendingCount = AccountUser::where('account_id', $account->id)
            ->whereHas('role', fn($q) => $q->where('name', Role::OWNER))
            ->where('accept_closure', false)
            ->count();

        if ($pendingCount > 0) {
            throw new PendingClosureConsentException();
        }

        return DB::transaction(function () use ($account) {
            $account->update(['status' => Account::STATUS_CLOSED]);
            return $account->fresh(['type', 'users']);
        });
    }
}

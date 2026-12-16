<?php

namespace App\Services;

use App\Exceptions\Account\{MinorCannotCreateException, UnauthorizedAccountAccessException};
use App\Models\{Account, AccountUser, Role, Type, User};
use App\Repositories\AccountUserRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\{Auth, DB};

class AccountService
{
    public function __construct(private AccountUserRepository $accountUserRepo)
    {
        Auth::shouldUse('api');
    }

    /** Accounts the authenticated user belongs to (any role). */
    public function listAccounts(): Collection
    {
        return Auth::user()->accounts()->with('type')->orderBy('accounts.id')->get();
    }

    /** One account the authenticated user belongs to, or 404. */
    public function getAccount(int $accountId): Account
    {
        return Account::forUser(Auth::user())->with(['type', 'users'])->findOrFail($accountId);
    }

    public function createAccount(string $typeName, ?int $guardianId = null, ?int $minorUserId = null): Account
    {
        /**
         * @var User $owner
         */
        $owner = Auth::user();

        if ($owner->isMinor()) {
            throw new MinorCannotCreateException();
        }

        $type = Type::where('name', $typeName)->firstOrFail();

        if ($type->isMinor() && !$guardianId) {
            throw new MinorCannotCreateException();
        }

        // Resolve and validate the other members before writing anything,
        // so a rejected guardian/minor never leaves a half-created account.
        $guardian = null;
        $minor = null;

        if ($type->isMinor()) {
            $guardian = User::findOrFail($guardianId);
            if ($guardian->isMinor() || $guardian->id === $owner->id) {
                throw new MinorCannotCreateException();
            }

            if ($minorUserId !== null) {
                $minor = User::findOrFail($minorUserId);
                if (!$minor->isMinor() || $minor->id === $owner->id || $minor->id === $guardian->id) {
                    throw new MinorCannotCreateException();
                }
            }
        }

        return DB::transaction(function () use ($owner, $type, $guardian, $minor) {
            $account = Account::create([
                'RIB' => $this->generateRIB(),
                'type_id' => $type->id,
                'daily_transaction_limit' => $type->default_daily_transaction_limit,
                'monthly_withdrawal_limit' => $type->default_monthly_withdrawal_limit,
                'balance' => 0.00,
            ]);

            $account->users()->attach($owner->id, ['role_id' => $this->roleId(Role::OWNER)]);

            if ($guardian !== null) {
                $account->users()->attach($guardian->id, ['role_id' => $this->roleId(Role::GUARDIAN)]);
            }

            if ($minor !== null) {
                $account->users()->attach($minor->id, ['role_id' => $this->roleId(Role::MINOR)]);
            }

            return $account->fresh(['type', 'users']);
        });
    }

    public function addCoOwner(Account $account, int $userId): AccountUser
    {
        $this->validateCoOwnerAddition($account, $userId);

        $user = User::findOrFail($userId);
        $account->users()->attach($user->id, ['role_id' => $this->roleId(Role::OWNER)]);

        return AccountUser::with(['user', 'role'])
            ->where('account_id', $account->id)
            ->where('user_id', $userId)
            ->firstOrFail();
    }

    public function removeCoOwner(Account $account, int $userId): Account
    {
        $this->validateCoOwnerRemoval($account, $userId);

        $account->users()->detach($userId);
        return $account->fresh(['type', 'users']);
    }

    public function convertMinorToCurrent(Account $account): Account
    {
        $minorUser = $this->validateMinorConversion($account);

        return DB::transaction(function () use ($account, $minorUser) {
            $account->update([
                'type_id' => Type::where('name', Type::CURRENT)->firstOrFail()->id,
            ]);

            // The now-adult minor becomes an owner of the converted account.
            $account->users()->updateExistingPivot($minorUser->id, [
                'role_id' => $this->roleId(Role::OWNER),
            ]);

            return $account->fresh(['type', 'users']);
        });
    }

    public function requestClosure(Account $account): Account
    {
        $user = Auth::user();
        $this->validateClosureRequest($account, $user);

        $account->users()->updateExistingPivot($user->id, ['accept_closure' => true]);

        return $account->fresh(['type', 'users']);
    }

    private function validateCoOwnerAddition(Account $account, int $userId): void
    {
        if (!$this->accountUserRepo->isOwner(Auth::user(), $account)) {
            throw new UnauthorizedAccountAccessException();
        }

        if ($account->type->isMinor()) {
            throw new UnauthorizedAccountAccessException();
        }

        if ($userId === Auth::id()) {
            throw new UnauthorizedAccountAccessException();
        }

        if ($account->users()->where('user_id', $userId)->exists()) {
            throw new UnauthorizedAccountAccessException();
        }
    }

    private function validateCoOwnerRemoval(Account $account, int $userId): void
    {
        if (!$this->accountUserRepo->isOwner(Auth::user(), $account)) {
            throw new UnauthorizedAccountAccessException();
        }

        $target = User::findOrFail($userId);
        if (!$this->accountUserRepo->isOwner($target, $account)) {
            throw new UnauthorizedAccountAccessException();
        }

        $ownerCount = AccountUser::where('account_id', $account->id)
            ->whereHas('role', fn($q) => $q->where('name', Role::OWNER))
            ->count();
        if ($ownerCount <= 1) {
            throw new UnauthorizedAccountAccessException();
        }
    }

    private function validateMinorConversion(Account $account): User
    {
        if (!$account->type->isMinor()) {
            throw new UnauthorizedAccountAccessException();
        }

        $caller = Auth::user();
        if (!$this->accountUserRepo->isOwner($caller, $account)
            && !$this->accountUserRepo->isGuardian($caller, $account)) {
            throw new UnauthorizedAccountAccessException();
        }

        $minorMembership = AccountUser::with('user')
            ->where('account_id', $account->id)
            ->whereHas('role', fn($q) => $q->where('name', Role::MINOR))
            ->first();
        $minorUser = $minorMembership?->user;
        if (!$minorUser || $minorUser->age() < 18) {
            throw new UnauthorizedAccountAccessException();
        }

        $guardianMembership = AccountUser::where('account_id', $account->id)
            ->whereHas('role', fn($q) => $q->where('name', Role::GUARDIAN))
            ->first();
        if (!$guardianMembership || !$guardianMembership->accept_closure) {
            throw new UnauthorizedAccountAccessException();
        }

        return $minorUser;
    }

    private function validateClosureRequest(Account $account, User $user): void
    {
        // Owners consent to closure; a guardian's consent flag is also what
        // convertMinorToCurrent() checks, so guardians may set theirs too.
        if (!$this->accountUserRepo->isOwner($user, $account)
            && !$this->accountUserRepo->isGuardian($user, $account)) {
            throw new UnauthorizedAccountAccessException();
        }

        $accountUser = $account->users()->where('user_id', $user->id)->first();
        if (!$accountUser || $accountUser->pivot->accept_closure) {
            throw new UnauthorizedAccountAccessException();
        }
    }

    /** Roles are referenced by name in code; the pivot stores the numeric id. */
    private function roleId(string $roleName): int
    {
        return Role::where('name', $roleName)->firstOrFail()->id;
    }

    private function generateRIB(): string
    {
        $bankCode = '170';
        do {
            $agencyCode = str_pad((string) random_int(1, 999), 3, '0', STR_PAD_LEFT);
            $accountNumber = str_pad((string) random_int(1, 9999999999999999), 16, '0', STR_PAD_LEFT);
            $key = str_pad((string) random_int(1, 99), 2, '0', STR_PAD_LEFT);
            $rib = "{$bankCode}{$agencyCode}{$accountNumber}{$key}";
        } while (Account::where('RIB', $rib)->exists());

        return $rib;
    }
}

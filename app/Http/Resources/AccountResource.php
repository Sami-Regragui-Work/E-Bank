<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Account
 */
class AccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rib' => $this->RIB,
            'balance' => $this->balance,
            'daily_transaction_limit' => $this->daily_transaction_limit,
            'monthly_withdrawal_limit' => $this->monthly_withdrawal_limit,
            'status' => $this->status,
            'type' => $this->whenLoaded('type', fn () => [
                'id' => $this->type->id,
                'name' => $this->type->name,
                'overdraft_limit' => $this->type->overdraft_limit,
                'monthly_fee' => $this->type->monthly_fee,
                'interest_rate' => $this->type->interest_rate,
            ]),
            'members' => $this->whenLoaded('users', fn () => $this->users->map(fn ($member) => [
                'id' => $member->id,
                'username' => $member->username,
                'role' => $member->pivot?->role?->name,
                'accept_closure' => (bool) ($member->pivot?->accept_closure ?? false),
            ])->all()),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}

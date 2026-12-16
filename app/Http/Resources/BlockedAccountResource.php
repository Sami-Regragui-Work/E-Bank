<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\BlockedAccount
 */
class BlockedAccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'account_id' => $this->account_id,
            'admin_id' => $this->admin_id,
            'blocked_at' => $this->blocked_at?->toISOString(),
            'reason' => $this->reason,
            'fee_failed' => (bool) $this->fee_failed,
            'account' => new AccountResource($this->whenLoaded('account')),
        ];
    }
}

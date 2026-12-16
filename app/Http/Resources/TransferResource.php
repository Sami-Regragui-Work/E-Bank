<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Transfer
 */
class TransferResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sender_id' => $this->sender_id,
            'sender_account_id' => $this->sender_account_id,
            'receiver_account_id' => $this->receiver_account_id,
            'amount' => $this->amount,
            'status' => $this->status,
            'sender_account' => new AccountResource($this->whenLoaded('senderAccount')),
            'receiver_account' => new AccountResource($this->whenLoaded('receiverAccount')),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}

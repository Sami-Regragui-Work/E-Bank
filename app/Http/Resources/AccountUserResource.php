<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\AccountUser
 */
class AccountUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'account_id' => $this->account_id,
            'user' => new UserResource($this->whenLoaded('user')),
            'role' => $this->whenLoaded('role', fn () => $this->role->name),
            'accept_closure' => (bool) $this->accept_closure,
        ];
    }
}

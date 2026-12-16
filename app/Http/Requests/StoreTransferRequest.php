<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Destination is either a local account id or one of the sender's saved
     * beneficiaries (resolved to a local account by RIB) — exactly one.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'receiver_account_id' => [
                'required_without:beneficiary_id', 'prohibits:beneficiary_id',
                'nullable', 'integer', 'exists:accounts,id',
            ],
            'beneficiary_id' => [
                'required_without:receiver_account_id', 'nullable', 'integer',
                Rule::exists('beneficiaries', 'id')->where('user_id', $this->user()->id),
            ],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999.99'],
        ];
    }
}

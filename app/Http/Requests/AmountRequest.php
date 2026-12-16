<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Shared by deposits and withdrawals: a single positive amount. */
class AmountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('api') !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // decimal(12,2) columns: at most 10 integer digits.
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999.99'],
        ];
    }
}

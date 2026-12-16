<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBeneficiaryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'rib' => [
                'required', 'string', 'min:8', 'max:24', 'regex:/^[A-Za-z0-9]+$/',
                Rule::unique('beneficiaries', 'rib')
                    ->where('user_id', $this->user()->id)
                    ->ignore($this->route('beneficiary')),
            ],
            'bank_name' => ['nullable', 'string', 'max:100'],
        ];
    }
}

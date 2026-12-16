<?php

namespace App\Http\Requests;

use App\Models\Type;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAccountRequest extends FormRequest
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
            'type' => ['required', 'string', Rule::in([Type::CURRENT, Type::SAVINGS, Type::MINOR])],
            // A MINOR account needs an adult guardian; the minor member is
            // optional but, when given, must belong to a MINOR account.
            'guardian_id' => [
                'nullable', 'integer', 'exists:users,id',
                'required_if:type,'.Type::MINOR,
                'prohibited_unless:type,'.Type::MINOR,
            ],
            'minor_user_id' => [
                'nullable', 'integer', 'exists:users,id',
                'prohibited_unless:type,'.Type::MINOR,
            ],
        ];
    }
}

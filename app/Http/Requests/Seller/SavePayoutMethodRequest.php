<?php

namespace App\Http\Requests\Seller;

use App\Enums\PayoutMethodType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePayoutMethodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->isSeller();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(PayoutMethodType::class)],
            'label' => ['required', 'string', 'min:2', 'max:80'],
            'account_identifier' => ['required', 'string', 'min:4', 'max:120'],
            'complete_onboarding' => ['nullable', 'boolean'],
        ];
    }
}

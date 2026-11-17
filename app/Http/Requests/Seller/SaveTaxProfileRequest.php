<?php

namespace App\Http\Requests\Seller;

use Illuminate\Foundation\Http\FormRequest;

class SaveTaxProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && ! $this->user()->isStaff();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tax_classification' => ['required', 'string', 'in:individual,business'],
            'legal_name' => ['required', 'string', 'min:2', 'max:120'],
            'country_code' => ['required', 'string', 'size:2'],
            'tax_id' => ['required', 'string', 'min:4', 'max:40'],
            'address_line1' => ['required', 'string', 'min:4', 'max:180'],
            'city' => ['required', 'string', 'min:2', 'max:80'],
            'postal_code' => ['required', 'string', 'min:2', 'max:24'],
            'is_us_person' => ['required', 'boolean'],
            'certify_w8' => ['accepted'],
        ];
    }
}

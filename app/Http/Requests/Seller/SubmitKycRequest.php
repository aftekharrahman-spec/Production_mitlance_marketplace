<?php

namespace App\Http\Requests\Seller;

use App\Enums\KycDocumentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubmitKycRequest extends FormRequest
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
        $requiresBack = $this->input('document_type') !== KycDocumentType::Passport->value;

        return [
            'document_type' => ['required', Rule::enum(KycDocumentType::class)],
            'document_number' => ['required', 'string', 'min:4', 'max:40'],
            'country_code' => ['required', 'string', 'size:2'],
            'front' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:6144'],
            'back' => [$requiresBack ? 'required' : 'nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:6144'],
            'selfie' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:6144'],
        ];
    }
}

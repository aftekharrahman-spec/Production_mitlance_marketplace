<?php

namespace App\Http\Requests\Gigs;

use Illuminate\Foundation\Http\FormRequest;

class Step5GalleryRequest extends FormRequest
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
            'media_order' => ['nullable', 'array', 'max:10'],
            'media_order.*' => ['integer'],
            'originality_declared' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'originality_declared.accepted' => __('Please confirm your materials are original and do not infringe copyright.'),
        ];
    }
}

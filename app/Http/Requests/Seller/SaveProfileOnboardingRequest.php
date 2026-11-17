<?php

namespace App\Http\Requests\Seller;

use Illuminate\Foundation\Http\FormRequest;

class SaveProfileOnboardingRequest extends FormRequest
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
            'display_name' => ['required', 'string', 'min:2', 'max:80'],
            'tagline' => ['required', 'string', 'min:10', 'max:80'],
            'bio' => ['required', 'string', 'min:150', 'max:600'],
            'country_code' => ['required', 'string', 'size:2'],
            'timezone' => ['required', 'string', 'timezone:all'],
            'languages' => ['required', 'array', 'min:1', 'max:6'],
            'languages.*.language' => ['required', 'string', 'max:40'],
            'languages.*.level' => ['required', 'string', 'in:Basic,Conversational,Fluent,Native'],
        ];
    }
}

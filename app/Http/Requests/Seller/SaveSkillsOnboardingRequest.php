<?php

namespace App\Http\Requests\Seller;

use Illuminate\Foundation\Http\FormRequest;

class SaveSkillsOnboardingRequest extends FormRequest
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
            'skills' => ['required', 'array', 'min:1', 'max:15'],
            'skills.*.skill_id' => ['required', 'integer', 'distinct', 'exists:skills,id'],
            'skills.*.experience_level' => ['required', 'string', 'in:beginner,intermediate,expert'],
            'education' => ['nullable', 'array', 'max:5'],
            'education.*.school' => ['required_with:education.*', 'string', 'max:100'],
            'education.*.degree' => ['required_with:education.*', 'string', 'max:60'],
            'education.*.title' => ['required_with:education.*', 'string', 'max:80'],
            'education.*.year' => ['required_with:education.*', 'string', 'max:10'],
            'certifications' => ['nullable', 'array', 'max:5'],
            'certifications.*.name' => ['required_with:certifications.*', 'string', 'max:100'],
            'certifications.*.issuer' => ['required_with:certifications.*', 'string', 'max:80'],
            'certifications.*.year' => ['required_with:certifications.*', 'string', 'max:10'],
            'portfolio_urls' => ['nullable', 'array', 'max:5'],
            'portfolio_urls.*' => ['required', 'url', 'max:255'],
        ];
    }
}

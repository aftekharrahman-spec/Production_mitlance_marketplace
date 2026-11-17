<?php

namespace App\Http\Requests\Gigs;

use App\Enums\GigRequirementType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class Step4RequirementsRequest extends FormRequest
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
            'requirements' => ['nullable', 'array', 'max:15'],
            'requirements.*.question' => ['required', 'string', 'min:5', 'max:400'],
            'requirements.*.type' => ['required', Rule::enum(GigRequirementType::class)],
            'requirements.*.options' => ['nullable', 'array', 'max:10'],
            'requirements.*.options.*' => ['nullable', 'string', 'max:100'],
            'requirements.*.allow_multiple' => ['nullable', 'boolean'],
            'requirements.*.is_required' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                foreach ((array) $this->input('requirements', []) as $index => $req) {
                    if (($req['type'] ?? null) === GigRequirementType::MultipleChoice->value) {
                        $options = array_values(array_filter(
                            array_map(fn ($o) => is_string($o) ? trim($o) : '', (array) ($req['options'] ?? [])),
                            fn ($o) => $o !== '',
                        ));

                        if (count($options) < 2) {
                            $validator->errors()->add(
                                "requirements.{$index}.options",
                                __('Multiple choice questions require at least 2 answer options.'),
                            );
                        }
                    }
                }
            },
        ];
    }
}

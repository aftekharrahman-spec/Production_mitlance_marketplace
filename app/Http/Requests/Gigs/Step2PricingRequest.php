<?php

namespace App\Http\Requests\Gigs;

use App\Enums\GigExtraType;
use App\Enums\GigPackageTier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class Step2PricingRequest extends FormRequest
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
        $tierRule = [
            'name' => ['required', 'string', 'min:2', 'max:35'],
            'description' => ['required', 'string', 'min:5', 'max:100'],
            'delivery_days' => ['required', 'integer', 'min:1', 'max:90'],
            'revisions' => ['nullable', 'integer', 'min:0', 'max:10'],
            'price_dollars' => ['required', 'integer', 'min:5', 'max:10000'],
            'features' => ['nullable', 'array'],
        ];

        $threeActive = $this->boolean('has_three_packages');

        $rules = [
            'has_three_packages' => ['required', 'boolean'],
            'packages' => ['required', 'array'],
            'extras' => ['nullable', 'array', 'max:10'],
            'extras.*.type' => ['required', Rule::enum(GigExtraType::class)],
            'extras.*.package_tier' => ['nullable', Rule::enum(GigPackageTier::class)],
            'extras.*.title' => ['required', 'string', 'min:2', 'max:40'],
            'extras.*.description' => ['nullable', 'string', 'max:120'],
            'extras.*.price_dollars' => ['required', 'integer', 'min:5', 'max:2000'],
            'extras.*.extra_days' => ['required', 'integer', 'min:-30', 'max:30'],
            'extras.*.is_enabled' => ['nullable', 'boolean'],
        ];

        foreach ($tierRule as $field => $fieldRules) {
            $rules["packages.basic.{$field}"] = $fieldRules;
            if ($threeActive) {
                $rules["packages.standard.{$field}"] = $fieldRules;
                $rules["packages.premium.{$field}"] = $fieldRules;
            }
        }

        return $rules;
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->boolean('has_three_packages')) {
                    return;
                }

                $basic = (int) $this->input('packages.basic.price_dollars', 0);
                $standard = (int) $this->input('packages.standard.price_dollars', 0);
                $premium = (int) $this->input('packages.premium.price_dollars', 0);

                if ($standard < $basic) {
                    $validator->errors()->add('packages.standard.price_dollars', __('Standard price must be greater than or equal to Basic price.'));
                }

                if ($premium < $standard) {
                    $validator->errors()->add('packages.premium.price_dollars', __('Premium price must be greater than or equal to Standard price.'));
                }
            },
        ];
    }
}

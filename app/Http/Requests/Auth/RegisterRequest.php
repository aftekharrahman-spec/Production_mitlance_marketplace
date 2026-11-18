<?php

namespace App\Http\Requests\Auth;

use App\Enums\AccountMode;
use App\Models\PlatformSetting;
use App\Models\RegistrationEvent;
use App\Models\User;
use App\Rules\Username;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'username' => is_string($this->username) ? strtolower(trim($this->username)) : $this->username,
            'email' => is_string($this->email) ? strtolower(trim($this->email)) : $this->email,
            'intent' => $this->intent ?? AccountMode::Buyer->value,
            'referral_code' => is_string($this->referral_code) && trim($this->referral_code) !== ''
                ? strtoupper(trim($this->referral_code))
                : null,
            'country_code' => is_string($this->country_code) && trim($this->country_code) !== ''
                ? strtoupper(trim($this->country_code))
                : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'username' => ['required', 'string', new Username, Rule::unique(User::class)],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)],
            'password' => ['required', 'confirmed', Password::defaults()],
            'intent' => ['required', Rule::enum(AccountMode::class)],
            'country_code' => ['nullable', 'string', 'size:2'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'currency' => ['nullable', 'string', 'size:3'],
            'referral_code' => ['nullable', 'string', 'max:24'],
            'terms_accepted' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $email = is_string($this->input('email')) ? strtolower(trim($this->input('email'))) : '';

                if ($email !== '' && PlatformSetting::isEmailDomainBlocked($email)) {
                    $validator->errors()->add(
                        'email',
                        __('Disposable or temporary email domains are not allowed. Please use a permanent email address.')
                    );

                    RegistrationEvent::query()->create([
                        'email' => $email,
                        'username' => is_string($this->input('username')) ? $this->input('username') : null,
                        'intent' => (string) ($this->input('intent') ?: 'buyer'),
                        'provider' => 'email',
                        'country_code' => is_string($this->input('country_code')) ? $this->input('country_code') : null,
                        'status' => 'blocked_domain',
                        'ip_address' => $this->ip(),
                        'user_agent' => substr((string) $this->userAgent(), 0, 250),
                        'created_at' => now(),
                    ]);
                }

                $authSettings = PlatformSetting::authSettings();
                if ($authSettings['require_terms_acceptance'] && $this->exists('terms_accepted') && ! $this->boolean('terms_accepted')) {
                    $validator->errors()->add(
                        'terms_accepted',
                        __('You must accept the Mitlance Terms of Service and Privacy Policy to create an account.')
                    );
                }

                $refCode = $this->input('referral_code');
                if (is_string($refCode) && $refCode !== '' && $authSettings['referral_program_enabled']) {
                    $referrerExists = User::query()->where('referral_code', $refCode)->exists();
                    if (! $referrerExists) {
                        $validator->errors()->add('referral_code', __('That referral code could not be found. Leave it blank or check the code.'));
                    }
                }
            },
        ];
    }
}

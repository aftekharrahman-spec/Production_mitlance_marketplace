<?php

namespace App\Http\Requests\Gigs;

use App\Rules\NoContactInfo;
use App\Services\HtmlSanitizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class Step3DescriptionRequest extends FormRequest
{
    public const MIN_CHARS = 700;

    public const MAX_CHARS = 1200;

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
            'description_html' => ['required', 'string', 'max:12000', new NoContactInfo],
            'faqs' => ['nullable', 'array', 'max:10'],
            'faqs.*.question' => ['required', 'string', 'min:5', 'max:100', new NoContactInfo],
            'faqs.*.answer' => ['required', 'string', 'min:5', 'max:300', new NoContactInfo],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(HtmlSanitizer $sanitizer): array
    {
        return [
            function (Validator $validator) use ($sanitizer): void {
                $clean = $sanitizer->sanitize((string) $this->input('description_html', ''));
                $length = mb_strlen($sanitizer->toPlainText($clean));

                if ($length < self::MIN_CHARS || $length > self::MAX_CHARS) {
                    $validator->errors()->add(
                        'description_html',
                        __('Description must be between :min and :max characters (currently :count).', [
                            'min' => self::MIN_CHARS,
                            'max' => self::MAX_CHARS,
                            'count' => $length,
                        ]),
                    );
                }
            },
        ];
    }
}

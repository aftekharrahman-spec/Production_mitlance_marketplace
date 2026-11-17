<?php

namespace App\Http\Requests\Gigs;

use App\Enums\GigMediaType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UploadGigMediaRequest extends FormRequest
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
        $type = $this->input('type');

        $fileRules = match ($type) {
            GigMediaType::Image->value => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            GigMediaType::Video->value => ['required', 'file', 'mimetypes:video/mp4,video/quicktime', 'max:51200'],
            GigMediaType::Pdf->value => ['required', 'file', 'mimetypes:application/pdf', 'max:10240'],
            default => ['required', 'file'],
        };

        return [
            'type' => ['required', Rule::enum(GigMediaType::class)],
            'file' => $fileRules,
            'client_duration' => ['nullable', 'integer', 'min:0', 'max:3600'],
        ];
    }
}

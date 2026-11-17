<?php

namespace App\Http\Requests\Gigs;

use App\Models\Category;
use App\Rules\NoContactInfo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class Step1OverviewRequest extends FormRequest
{
    private const BANNED_TAGS = ['fiverr', 'upwork', 'freelancer', 'whatsapp', 'telegram', 'paypal', 'crypto'];

    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->isSeller();
    }

    protected function prepareForValidation(): void
    {
        $title = is_string($this->title) ? preg_replace('/\s+/', ' ', trim($this->title)) : '';
        if (is_string($title) && $title !== '' && preg_match('/^i will\b/i', $title)) {
            $title = 'I will '.ltrim(substr($title, 6));
        }

        $tags = is_array($this->tags)
            ? array_values(array_filter(array_map(fn ($t) => is_string($t) ? trim($t) : '', $this->tags), fn ($t) => $t !== ''))
            : [];

        $this->merge([
            'title' => $title,
            'tags' => $tags,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:15', 'max:80', 'starts_with:I will ', new NoContactInfo],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'subcategory_id' => ['required', 'integer', 'exists:categories,id'],
            'service_type_id' => ['nullable', 'integer', 'exists:categories,id'],
            'metadata' => ['nullable', 'array'],
            'tags' => ['required', 'array', 'min:1', 'max:5'],
            'tags.*' => ['required', 'string', 'min:2', 'max:20', 'regex:/^[a-zA-Z0-9 ]+$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.starts_with' => __('Your gig title must begin with "I will ".'),
            'title.min' => __('Your gig title must be at least 15 characters (including "I will ").'),
            'tags.*.regex' => __('Search tags may only contain letters, numbers, and spaces.'),
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->validateCategoryHierarchy($validator);
                $this->validateTags($validator);
            },
        ];
    }

    private function validateCategoryHierarchy(Validator $validator): void
    {
        $categoryId = (int) $this->input('category_id');
        $subcategoryId = (int) $this->input('subcategory_id');
        $serviceTypeId = $this->input('service_type_id') ? (int) $this->input('service_type_id') : null;

        $category = Category::query()->where('id', $categoryId)->where('level', 1)->where('is_active', true)->first();
        if (! $category) {
            $validator->errors()->add('category_id', __('Please select a valid category.'));

            return;
        }

        $subcategory = Category::query()
            ->with(['metadataAttributes.options', 'children'])
            ->where('id', $subcategoryId)
            ->where('parent_id', $category->id)
            ->where('level', 2)
            ->where('is_active', true)
            ->first();

        if (! $subcategory) {
            $validator->errors()->add('subcategory_id', __('Selected subcategory does not belong to the chosen category.'));

            return;
        }

        if ($subcategory->service_type_required && $subcategory->children->isNotEmpty() && ! $serviceTypeId) {
            $validator->errors()->add('service_type_id', __('Please select a service type for this subcategory.'));
        }

        if ($serviceTypeId) {
            $validService = $subcategory->children->firstWhere('id', $serviceTypeId);
            if (! $validService) {
                $validator->errors()->add('service_type_id', __('Selected service type is invalid for this subcategory.'));
            }
        }

        // Validate dynamic subcategory metadata attributes.
        $submitted = is_array($this->input('metadata')) ? $this->input('metadata') : [];
        foreach ($subcategory->metadataAttributes as $attribute) {
            $selected = array_values(array_unique(array_map('intval', (array) ($submitted[$attribute->id] ?? []))));
            $validOptionIds = $attribute->options->pluck('id')->all();

            foreach ($selected as $optId) {
                if (! in_array($optId, $validOptionIds, true)) {
                    $validator->errors()->add("metadata.{$attribute->id}", __('Invalid option selected for :attr.', ['attr' => $attribute->name]));
                }
            }

            if ($attribute->is_required && count($selected) < max(1, $attribute->min_selections)) {
                $validator->errors()->add("metadata.{$attribute->id}", __('Please select at least :min option(s) for :attr.', [
                    'min' => max(1, $attribute->min_selections),
                    'attr' => $attribute->name,
                ]));
            }

            if ($attribute->selection_type === 'single' && count($selected) > 1) {
                $validator->errors()->add("metadata.{$attribute->id}", __('Select only 1 option for :attr.', ['attr' => $attribute->name]));
            } elseif (count($selected) > $attribute->max_selections) {
                $validator->errors()->add("metadata.{$attribute->id}", __('Select at most :max options for :attr.', [
                    'max' => $attribute->max_selections,
                    'attr' => $attribute->name,
                ]));
            }
        }
    }

    private function validateTags(Validator $validator): void
    {
        $tags = (array) $this->input('tags', []);
        $seen = [];

        foreach ($tags as $tag) {
            $lower = strtolower((string) $tag);
            if (isset($seen[$lower])) {
                $validator->errors()->add('tags', __('Search tags must be unique.'));

                return;
            }
            $seen[$lower] = true;

            if (in_array($lower, self::BANNED_TAGS, true)) {
                $validator->errors()->add('tags', __('":tag" is not permitted as a search tag.', ['tag' => $tag]));

                return;
            }
        }
    }
}

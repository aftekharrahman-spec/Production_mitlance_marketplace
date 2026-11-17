<?php

namespace Database\Factories;

use App\Enums\GigStatus;
use App\Models\Category;
use App\Models\Gig;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Gig>
 */
class GigFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = 'I will '.Str::lower(fake()->sentence(5));
        $title = Str::limit(rtrim($title, '.'), 75, '');
        $plain = fake()->paragraphs(4, true);
        while (mb_strlen($plain) < 750) {
            $plain .= ' '.fake()->paragraph(3);
        }
        $plain = Str::limit($plain, 1100, '');

        return [
            'user_id' => User::factory()->seller(),
            'category_id' => Category::query()->where('level', 1)->value('id'),
            'subcategory_id' => Category::query()->where('level', 2)->value('id'),
            'service_type_id' => null,
            'title' => $title,
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(5)),
            'description_html' => '<p>'.e($plain).'</p>',
            'description_text' => $plain,
            'has_three_packages' => true,
            'status' => GigStatus::Draft,
            'current_step' => 1,
            'completed_steps' => [],
            'min_price_cents' => 2500,
        ];
    }

    public function active(): static
    {
        return $this->state(fn () => [
            'status' => GigStatus::Active,
            'completed_steps' => [1, 2, 3, 4, 5],
            'current_step' => 6,
            'originality_declared_at' => now(),
            'published_at' => now(),
        ]);
    }
}

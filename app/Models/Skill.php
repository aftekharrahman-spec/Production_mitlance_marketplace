<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property int $id
 * @property int|null $category_id
 * @property string $name
 * @property string $slug
 * @property bool $is_active
 * @property-read Pivot|null $pivot
 */
class Skill extends Model
{
    protected $fillable = ['category_id', 'name', 'slug', 'is_active'];

    protected $attributes = ['is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsToMany<SellerProfile, $this>
     */
    public function sellerProfiles(): BelongsToMany
    {
        return $this->belongsToMany(SellerProfile::class, 'seller_skill')
            ->withPivot('experience_level')
            ->withTimestamps();
    }
}

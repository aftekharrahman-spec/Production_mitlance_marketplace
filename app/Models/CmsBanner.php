<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $title
 * @property string|null $subtitle
 * @property string|null $cta_label
 * @property string|null $cta_url
 * @property string $placement
 * @property string $tone
 * @property bool $is_active
 * @property int $sort_order
 */
class CmsBanner extends Model
{
    protected $fillable = [
        'title',
        'subtitle',
        'cta_label',
        'cta_url',
        'placement',
        'tone',
        'is_active',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}

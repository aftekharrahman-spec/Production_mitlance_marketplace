<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property string $tax_classification
 * @property string $legal_name
 * @property string $country_code
 * @property string $tax_id_last4
 * @property string $tax_id_encrypted
 * @property string $address_line1
 * @property string $city
 * @property string $postal_code
 * @property bool $is_us_person
 * @property CarbonImmutable $w8_certified_at
 */
class TaxProfile extends Model
{
    protected $fillable = [
        'user_id',
        'tax_classification',
        'legal_name',
        'country_code',
        'tax_id_last4',
        'tax_id_encrypted',
        'address_line1',
        'city',
        'postal_code',
        'is_us_person',
        'w8_certified_at',
    ];

    protected $hidden = ['tax_id_encrypted'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tax_id_encrypted' => 'encrypted',
            'is_us_person' => 'boolean',
            'w8_certified_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

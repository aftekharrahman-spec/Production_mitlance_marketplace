<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property string|null $company_name
 * @property string|null $vat_id
 * @property string|null $country_code
 * @property string|null $address_line1
 * @property string|null $city
 * @property string|null $postal_code
 */
class BillingProfile extends Model
{
    protected $fillable = [
        'user_id',
        'company_name',
        'vat_id',
        'country_code',
        'address_line1',
        'city',
        'postal_code',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

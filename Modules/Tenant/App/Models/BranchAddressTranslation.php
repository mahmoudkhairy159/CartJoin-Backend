<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Per-locale text for a branch address.
 *
 * Unlike `TenantBranchTranslation` this model is **not** sluggable — an address
 * is never addressed by slug, and `label` is a display name rather than an
 * identifier.
 */
class BranchAddressTranslation extends Model
{
    use HasFactory;

    protected $table = 'branch_address_translations';

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'branch_address_id',
        'locale',
        'address',
        'label',
    ];

    public $timestamps = false;
}

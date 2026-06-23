<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Models;

use Illuminate\Database\Eloquent\Model;

class LoyaltyProgramTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'loyalty_program_translations';

    protected $fillable = [
        'loyalty_program_id',
        'locale',
        'name',
        'slug',
        'description',
    ];
}

<?php

declare(strict_types=1);

namespace Modules\Currency\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CurrencyTranslation extends Model
{
    protected $table = 'currency_translations';

    public $timestamps = false;

    protected $fillable = [
        'currency_id',
        'locale',
        'name',
    ];

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_id');
    }
}

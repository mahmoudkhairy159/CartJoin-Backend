<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Models;

use Illuminate\Database\Eloquent\Model;

class InvoiceItemTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'invoice_item_translations';

    protected $fillable = [
        'invoice_item_id',
        'locale',
        'name',
        'description',
    ];
}

<?php

namespace Modules\Maintenance\App\Models;

use Illuminate\Database\Eloquent\Model;

class OfficeTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'office_translations';

    protected $fillable = [
        'office_id',
        'locale',
        'title',
    ];

    public function office()
    {
        return $this->belongsTo(Office::class, 'office_id');
    }
}


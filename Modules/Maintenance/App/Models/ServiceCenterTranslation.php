<?php

namespace Modules\Maintenance\App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceCenterTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'service_center_translations';

    protected $fillable = [
        'service_center_id',
        'locale',
        'title',
    ];

    public function serviceCenter()
    {
        return $this->belongsTo(ServiceCenter::class, 'service_center_id');
    }
}

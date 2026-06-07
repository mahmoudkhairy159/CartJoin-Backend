<?php

namespace Modules\Maintenance\App\Models;

use Illuminate\Database\Eloquent\Model;

class CarWashTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'car_wash_translations';

    protected $fillable = [
        'car_wash_id',
        'locale',
        'title',
    ];

    public function carWash()
    {
        return $this->belongsTo(CarWash::class, 'car_wash_id');
    }
}


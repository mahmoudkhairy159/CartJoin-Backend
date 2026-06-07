<?php

namespace Modules\Maintenance\App\Models;

use Illuminate\Database\Eloquent\Model;

class GasStationTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'gas_station_translations';

    protected $fillable = [
        'gas_station_id',
        'locale',
        'title',
    ];

    public function gasStation()
    {
        return $this->belongsTo(GasStation::class, 'gas_station_id');
    }
}

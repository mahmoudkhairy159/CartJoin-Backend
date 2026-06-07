<?php

namespace Modules\Vehicle\App\Models;

use Cviebrock\EloquentSluggable\Sluggable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VehicleModelTypeTranslation extends Model
{
    use HasFactory, Sluggable;

    protected $fillable = ['title', 'description', 'slug'];

    public $timestamps = false;

    public function sluggable(): array
    {
        return [
            'slug' => [
                'source' => ['title', 'id'],
                'separator' => '-',
            ],
        ];
    }
}

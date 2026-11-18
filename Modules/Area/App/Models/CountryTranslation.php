<?php

declare(strict_types=1);

namespace Modules\Area\App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CountryTranslation extends Model
{
    use HasFactory;

    protected $fillable = ['name'];

    protected $table = 'country_translations';

    public $timestamps = false;
}

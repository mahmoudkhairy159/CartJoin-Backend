<?php

declare(strict_types=1);

namespace Modules\Tax\App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TaxTranslation extends Model
{
    use HasFactory;

    protected $table = 'tax_translations';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = ['name'];

    /**
     * Translation rows do not track timestamps.
     */
    public $timestamps = false;
}

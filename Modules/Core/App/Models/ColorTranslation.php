<?php

declare(strict_types=1);

namespace Modules\Core\App\Models;

use Illuminate\Database\Eloquent\Model;

class ColorTranslation extends Model
{
    /**
     * Indicates if the model should be timestamped.
     *
     * @var bool
     */
    public $timestamps = false;

    protected $fillable = [
        'color_id',
        'locale',
        'title',
    ];

    public function color()
    {
        return $this->belongsTo(Color::class);
    }
}

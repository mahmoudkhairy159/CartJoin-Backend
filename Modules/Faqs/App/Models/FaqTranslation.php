<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FaqTranslation extends Model
{
    protected $table = 'faq_translations';

    public $timestamps = false;

    protected $fillable = [
        'faq_id',
        'locale',
        'question',
        'answer',
    ];

    public function faq(): BelongsTo
    {
        return $this->belongsTo(Faq::class, 'faq_id');
    }
}

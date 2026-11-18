<?php

declare(strict_types=1);

namespace Modules\Core\App\Models;

use App\Traits\UploadFileTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\App\Enums\ConfigValueType;

class CoreConfig extends Model
{
    use HasFactory, UploadFileTrait;

    /**
     * Type vocabulary.
     *
     * These constants are now thin aliases of Modules\Core\App\Enums\
     * ConfigValueType, which is the single source of truth shared with the
     * Settings module's registry. They are kept because `config/core_config.php`,
     * the seeders and existing tests all reference them; new code should use
     * the enum directly.
     */
    const TYPE_FILE = ConfigValueType::FILE->value;

    const TYPE_STRING = ConfigValueType::STRING->value;

    const TYPE_BOOLEAN = ConfigValueType::BOOLEAN->value;

    const TYPE_NUMBER = ConfigValueType::NUMBER->value;

    protected $fillable = [
        'type',
        'display_name',
        'value',
        'key',
        'section',
    ];

    const SECTION_TYPE_GENERAL = 'general';

    const SECTION_TYPE_CONTACTS = 'contacts';

    const SECTION_TYPE_MOBILE = 'mobile';

    const SECTION_TYPE_CLIENT_MOBILE = 'client_mobile';

    const SECTION_TYPE_TERMS = 'terms';

    const SECTION_TYPE_CLIENT_TERMS = 'client_terms';

    const FILES_DIRECTORY = 'configs';

    protected $appends = ['url'];

    /**
     * Public URL of a FILE-typed config's stored path.
     *
     * The type guard matters: without it every row's `value` — including a
     * whole HTML terms-of-service blob — was pushed through the file-URL
     * builder on each serialization, producing a meaningless storage URL for
     * non-file configs. `getConfigs()`/`getConfigsBySections()` only ever read
     * `->url` for TYPE_FILE rows, so returning null elsewhere is invisible to
     * them and correct for anything reading the attribute directly.
     */
    protected function getUrlAttribute()
    {
        if ($this->type !== ConfigValueType::FILE->value) {
            return null;
        }

        return $this->value ? $this->getFileUrl($this->value) : null;
    }
}

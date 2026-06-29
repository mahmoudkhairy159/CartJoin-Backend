<?php

namespace Modules\Core\App\Models;

use App\Traits\UploadFileTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CoreConfig extends Model
{
    use HasFactory, UploadFileTrait;

    const TYPE_FILE = 'file';

    const TYPE_STRING = 'string';

    const TYPE_BOOLEAN = 'boolean';

    const TYPE_NUMBER = 'number';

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

    const SECTION_TYPE_CREDENTIALS = 'credentials';

    const SECTION_TYPE_TERMS = 'terms';

    const SECTION_TYPE_CLIENT_TERMS = 'client_terms';

    const FILES_DIRECTORY = 'configs';

    protected $appends = ['url', 'logo_light_url', 'logo_url'];

    protected function getUrlAttribute()
    {
        return $this->value ? $this->getFileUrl($this->value) : null;
    }

    public function getLogoLightUrlAttribute()
    {
        return $this->key === 'logo_light' ? $this->getFileUrl($this->value) : null;
    }

    public function getLogoUrlAttribute()
    {
        return $this->key === 'logo' ? $this->getFileUrl($this->value) : null;
    }
}

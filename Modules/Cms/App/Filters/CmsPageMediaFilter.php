<?php

declare(strict_types=1);

namespace Modules\Cms\App\Filters;

use EloquentFilter\ModelFilter;

class CmsPageMediaFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('file_name', "%$search%")
                ->orWhereLike('alt_text', "%$search%")
                ->orWhereLike('mime_type', "%$search%")
                ->orWhereHas('cmsPage', function ($q) use ($search) {
                    $q->whereLike('slug', "%$search%")
                        ->orWhereTranslationLike('title', "%$search%");
                });
        });
    }

    public function cmsPageId($id)
    {
        return $this->where('cms_page_id', $id);
    }

    public function disk($disk)
    {
        return $this->where('disk', $disk);
    }

    public function mimeType($mime)
    {
        return $this->where('mime_type', $mime);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}

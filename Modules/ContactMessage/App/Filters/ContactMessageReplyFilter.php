<?php

declare(strict_types=1);

namespace Modules\ContactMessage\App\Filters;

use EloquentFilter\ModelFilter;

class ContactMessageReplyFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('body', "%$search%")
                ->orWhereHas('contactMessage', function ($q) use ($search) {
                    $q->whereLike('name', "%$search%")
                        ->orWhereLike('email', "%$search%")
                        ->orWhereLike('phone', "%$search%")
                        ->orWhereLike('subject', "%$search%");
                });
        });
    }

    public function contactMessageId($id): static
    {
        return $this->where('contact_message_id', $id);
    }

    public function replierType($type): static
    {
        return $this->where('replier_type', $type);
    }

    public function replierId($id): static
    {
        return $this->where('replier_id', $id);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}

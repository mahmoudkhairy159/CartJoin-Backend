<?php

namespace Modules\Core\App\Events;


use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\Core\App\Models\ContactMessage;

class ContactMessageCreated
{
    use Dispatchable, SerializesModels;

    public ContactMessage $message;

    public function __construct(ContactMessage $message)
    {
        $this->message = $message;
    }
}

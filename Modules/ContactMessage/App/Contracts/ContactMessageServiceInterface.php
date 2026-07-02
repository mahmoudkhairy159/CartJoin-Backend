<?php

declare(strict_types=1);

namespace Modules\ContactMessage\App\Contracts;

use Illuminate\Database\Eloquent\Model;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface ContactMessageServiceInterface extends BaseServiceInterface
{
    /**
     * Update the status (and optional feedback) of a contact message.
     * Sets the `updated_by` to the currently authenticated admin/tenant.
     */
    public function updateStatus(int $id, array $data): Model;
}

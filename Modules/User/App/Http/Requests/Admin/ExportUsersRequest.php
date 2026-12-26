<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\Admin;

use Modules\BaseModule\App\Http\Requests\ExportFilterRequest;

final class ExportUsersRequest extends ExportFilterRequest
{
    protected const IDS = ['customerTenantId', 'tenantId', 'userGroupId', 'createdBy', 'updatedBy'];
    protected const FLAGS = ['isActive', 'blocked', 'verified', 'deletedByUser', 'registeredCustomer'];
    protected const DATE_RANGE = 'createdBetween';

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'pickerName' => ['nullable', 'string', 'max:500'],
        ];
    }
}

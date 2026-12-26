<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Http\Requests;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\ListDateRange;
use Illuminate\Validation\Rule;
use Modules\Admin\App\Models\Admin;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\SupportTicket\App\Enums\SupportTicketPriority;
use Modules\SupportTicket\App\Enums\SupportTicketStatus;
use Modules\SupportTicket\App\Enums\SupportTicketTopic;
use Modules\SupportTicket\App\Models\SupportTicket;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Modules\VendorAdmin\App\Models\VendorAdmin;

final class ListSupportTicketsRequest extends ListQueryRequest
{
    public function authorize(): bool
    {
        if (! $this->routeIs('admin-api.*')) {
            abort_if(app(TenantContextInterface::class)->id() === null, 404);
        }

        return true;
    }

    public function validationData(): array
    {
        $data = parent::validationData();
        foreach (['unassigned', 'slaOverdue', 'unrouted'] as $flag) {
            if (is_string($data[$flag] ?? null)) {
                $data[$flag] = filter_var($data[$flag], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $data[$flag];
            }
        }
        if (is_string($data['sortDirection'] ?? null)) {
            $data['sortDirection'] = strtolower($data['sortDirection']);
        }

        return $data;
    }

    public function rules(): array
    {
        $rules = [
            ...parent::rules(),
            'search' => ['nullable', 'string'],
            'status' => ['nullable', 'integer', Rule::enum(SupportTicketStatus::class)],
            'priority' => ['nullable', 'integer', Rule::enum(SupportTicketPriority::class)],
            'topic' => ['nullable', 'integer', Rule::enum(SupportTicketTopic::class)],
            ...$this->idRules('orderId'),
            ...ListDateRange::rules(),
            'sortBy' => ['nullable', 'string', Rule::in(SupportTicket::SORTABLE_COLUMNS)],
            'sortDirection' => ['nullable', 'string', 'in:asc,desc'],
        ];
        if ($this->routeIs('user-api.*')) {
            return $rules;
        }

        $operators = [Admin::class, TenantAdmin::class, VendorAdmin::class];
        $rules += [
            'creatorType' => ['nullable', 'string', Rule::in([...$operators, User::class])],
            'assignedType' => ['nullable', 'string', Rule::in([...$operators, 'admin', 'Admin', 'tenant_admin', 'TenantAdmin'])],
            ...$this->idRules('creatorId', 'assignedId'),
            'unassigned' => ['nullable', 'boolean'],
            'slaOverdue' => ['nullable', 'boolean'],
        ];
        if ($this->routeIs('admin-api.*')) {
            $rules += [
                'tenantId' => ['nullable', 'required_with:tenant_id', 'integer', 'min:1', 'same:tenant_id'],
                ...$this->idRules('reviewedBy'),
                'unrouted' => ['nullable', 'boolean'],
            ];
        }

        return $rules;
    }
}

<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Requests\User\Invoice;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Order\App\Models\Order;

final class CancelOrderRequest extends BaseFormRequest
{
    private Order $target;

    public function authorize(): bool
    {
        $tenantId = app(TenantContextInterface::class)->id() ?? throw new TenantContextMissing(static::class);
        $invoices = app(InvoiceServiceInterface::class);
        $invoice = $invoices->findForUser((int) $this->user('user-api')->getAuthIdentifier(), $tenantId, (int) $this->route('invoice'));
        abort_unless($invoice, 404, __('invoice::app.errors.not-found'));

        $order = $invoices->findOrderForBuyer($invoice, (int) $this->route('order'));
        abort_unless($order, 404, __('order::app.errors.not-found'));
        $this->target = $order;

        return true;
    }

    public function targetOrder(): Order
    {
        return $this->target;
    }

    public function rules(): array
    {
        return ['reason' => ['nullable', 'string', 'max:1000']];
    }
}

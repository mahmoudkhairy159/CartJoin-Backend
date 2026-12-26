<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Requests\Tenant\Order;

use App\Contracts\Tenancy\TenantContextInterface;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Models\Order;

final class CancelOrderRequest extends BaseFormRequest
{
    private Order $target;

    public function authorize(): bool
    {
        $id = (string) $this->route('id');
        abort_unless(ctype_digit($id) && (string) (int) $id === ltrim($id, '0'), 404, __('order::app.errors.not-found'));

        $this->target = app(OrderServiceInterface::class)->findOneForTenant(
            (int) app(TenantContextInterface::class)->id(),
            (int) $id,
        );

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

<?php

declare(strict_types=1);

namespace Modules\Order\App\Observers;

use Illuminate\Support\Facades\DB;
use Modules\Order\App\Contracts\OrderOperationsReceiptRepositoryInterface;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderStatusHistory;
use Modules\Order\App\Services\OrderOperationsProducerContext;

final readonly class OrderOperationsObserver
{
    public function __construct(private OrderOperationsReceiptRepositoryInterface $repository, private OrderOperationsProducerContext $context) {}

    public function created(Order|OrderStatusHistory $model): void
    {
        if ($model instanceof Order) {
            $this->repository->retainPlacement($model);
            if (DB::transactionLevel() > 0) {
                $this->context->rememberPlacement((int) $model->tenant_id, (int) $model->id);
            }
        } else {
            $this->repository->retainHistory($model, $this->context->isSystem(), $this->context->checkedNoHandoff());
        }
    }
}

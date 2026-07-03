<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Services;

use Exception;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\FlashSale\App\Contracts\FlashSaleServiceInterface;
use Modules\FlashSale\App\Enums\FlashSaleStatus;
use Modules\FlashSale\App\Events\FlashSaleEnded;
use Modules\FlashSale\App\Events\FlashSaleStarted;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Repositories\FlashSaleRepository;

class FlashSaleService extends BaseService implements FlashSaleServiceInterface
{
    public function __construct(
        private readonly FlashSaleRepository $flashSaleRepository,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->flashSaleRepository;
    }

    /** @throws Exception */
    public function activate(FlashSale $flashSale): FlashSale
    {
        if (! $flashSale->isDraft()) {
            throw new Exception(__('flashsale::app.flash-sales.invalid-status-transition'));
        }

        $flashSale->update(['status' => FlashSaleStatus::ACTIVE]);
        event(new FlashSaleStarted($flashSale->fresh()));

        return $flashSale->fresh();
    }

    /** @throws Exception */
    public function end(FlashSale $flashSale): FlashSale
    {
        if (! $flashSale->isActive()) {
            throw new Exception(__('flashsale::app.flash-sales.invalid-status-transition'));
        }

        $flashSale->update(['status' => FlashSaleStatus::ENDED]);
        event(new FlashSaleEnded($flashSale->fresh()));

        return $flashSale->fresh();
    }

    /** @throws Exception */
    public function cancel(FlashSale $flashSale): FlashSale
    {
        if (! $flashSale->isDraft() && ! $flashSale->isActive()) {
            throw new Exception(__('flashsale::app.flash-sales.invalid-status-transition'));
        }

        $wasActive = $flashSale->isActive();
        $flashSale->update(['status' => FlashSaleStatus::CANCELLED]);

        if ($wasActive) {
            event(new FlashSaleEnded($flashSale->fresh()));
        }

        return $flashSale->fresh();
    }

    public function activateScheduled(): void
    {
        FlashSale::where('status', FlashSaleStatus::DRAFT)
            ->whereNotNull('starts_at')
            ->where('starts_at', '<=', now())
            ->each(function (FlashSale $flashSale) {
                $flashSale->update(['status' => FlashSaleStatus::ACTIVE]);
                event(new FlashSaleStarted($flashSale));
            });
    }

    public function endExpired(): void
    {
        FlashSale::where('status', FlashSaleStatus::ACTIVE)
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', now())
            ->each(function (FlashSale $flashSale) {
                $flashSale->update(['status' => FlashSaleStatus::ENDED]);
                event(new FlashSaleEnded($flashSale));
            });
    }
}

<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Services;

use Exception;
use Illuminate\Support\Facades\DB;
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
        $events = [];

        $flashSale = DB::transaction(function () use ($flashSale, &$events) {
            $row = FlashSale::where('id', $flashSale->id)->lockForUpdate()->first();

            if (! $row->isDraft()) {
                throw new Exception(__('flashsale::app.flash-sales.invalid-status-transition'));
            }

            $row->update(['status' => FlashSaleStatus::ACTIVE]);
            $events[] = new FlashSaleStarted($row->fresh());

            return $row->fresh();
        });

        // Dispatch lifecycle events only after commit
        foreach ($events as $event) {
            event($event);
        }

        return $flashSale;
    }

    /** @throws Exception */
    public function end(FlashSale $flashSale): FlashSale
    {
        $events = [];

        $flashSale = DB::transaction(function () use ($flashSale, &$events) {
            $row = FlashSale::where('id', $flashSale->id)->lockForUpdate()->first();

            if (! $row->isActive()) {
                throw new Exception(__('flashsale::app.flash-sales.invalid-status-transition'));
            }

            $row->update(['status' => FlashSaleStatus::ENDED]);
            $events[] = new FlashSaleEnded($row->fresh());

            return $row->fresh();
        });

        foreach ($events as $event) {
            event($event);
        }

        return $flashSale;
    }

    /** @throws Exception */
    public function cancel(FlashSale $flashSale): FlashSale
    {
        $events = [];

        $flashSale = DB::transaction(function () use ($flashSale, &$events) {
            $row = FlashSale::where('id', $flashSale->id)->lockForUpdate()->first();

            if (! $row->isDraft() && ! $row->isActive()) {
                throw new Exception(__('flashsale::app.flash-sales.invalid-status-transition'));
            }

            $wasActive = $row->isActive();
            $row->update(['status' => FlashSaleStatus::CANCELLED]);

            if ($wasActive) {
                $events[] = new FlashSaleEnded($row->fresh());
            }

            return $row->fresh();
        });

        foreach ($events as $event) {
            event($event);
        }

        return $flashSale;
    }

    public function activateScheduled(): void
    {
        FlashSale::where('status', FlashSaleStatus::DRAFT)
            ->whereNotNull('starts_at')
            ->where('starts_at', '<=', now())
            ->each(function (FlashSale $flashSale) {
                // Each row gets its own transaction so one contended row
                // cannot stall the batch. A row already transitioned by a
                // concurrent manual action is skipped (re-check under lock).
                try {
                    $events = [];

                    DB::transaction(function () use ($flashSale, &$events) {
                        $row = FlashSale::where('id', $flashSale->id)->lockForUpdate()->first();

                        if (! $row->isDraft()) {
                            return; // Already activated by someone else — skip
                        }

                        $row->update(['status' => FlashSaleStatus::ACTIVE]);
                        $events[] = new FlashSaleStarted($row->fresh());
                    });

                    // Dispatch lifecycle events only after commit
                    foreach ($events as $event) {
                        event($event);
                    }
                } catch (\Throwable $e) {
                    // Log but continue processing remaining sales.
                    report($e);
                }
            });
    }

    public function endExpired(): void
    {
        FlashSale::where('status', FlashSaleStatus::ACTIVE)
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', now())
            ->each(function (FlashSale $flashSale) {
                try {
                    $events = [];

                    DB::transaction(function () use ($flashSale, &$events) {
                        $row = FlashSale::where('id', $flashSale->id)->lockForUpdate()->first();

                        if (! $row->isActive()) {
                            return; // Already ended/cancelled — skip
                        }

                        $row->update(['status' => FlashSaleStatus::ENDED]);
                        $events[] = new FlashSaleEnded($row->fresh());
                    });

                    foreach ($events as $event) {
                        event($event);
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            });
    }
}

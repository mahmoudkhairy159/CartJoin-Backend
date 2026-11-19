<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Contracts;

use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\FlashSale\App\Models\FlashSale;

interface FlashSaleServiceInterface extends BaseServiceInterface
{
    public function activate(FlashSale $flashSale): FlashSale;

    public function end(FlashSale $flashSale): FlashSale;

    public function cancel(FlashSale $flashSale): FlashSale;

    public function moderate(int $id, string $action, string $reason): FlashSale;

    public function scheduleTimezone(): string;

    public function activateScheduled(): void;

    public function endExpired(): void;
}

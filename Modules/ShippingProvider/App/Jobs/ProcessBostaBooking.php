<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\ShippingProvider\App\Contracts\BostaBookingServiceInterface;

final class ProcessBostaBooking implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $bookingId)
    {
        $this->onQueue('default');
    }

    public function handle(BostaBookingServiceInterface $bookings): void
    {
        $bookings->process($this->bookingId);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Reports\App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final readonly class MerchantLifecyclePeriod
{
    public function __construct(public string $from, public string $to, public string $asOf) {}

    public static function fromInput(array $input): self
    {
        $cutoff = CarbonImmutable::now('UTC')->startOfDay();
        $from = (string) ($input['from_month'] ?? $cutoff->startOfMonth()->subMonths(11)->format('Y-m'));
        $to = (string) ($input['to_month'] ?? $cutoff->format('Y-m'));
        try {
            $start = CarbonImmutable::createFromFormat('!Y-m', $from, 'UTC');
            $end = CarbonImmutable::createFromFormat('!Y-m', $to, 'UTC');
            if ($start->format('Y-m') !== $from || $end->format('Y-m') !== $to || $end->lt($start)
                || $end->gt($cutoff->startOfMonth()) || $start->diffInMonths($end) > 11) {
                throw new \InvalidArgumentException;
            }
        } catch (\Throwable) {
            throw ValidationException::withMessages(['from_month' => [__('reports::app.lifecycle.window-invalid')]]);
        }

        return new self($start->toDateString(), $end->endOfMonth()->toDateString(), $cutoff->format('Y-m-d H:i:s'));
    }
}

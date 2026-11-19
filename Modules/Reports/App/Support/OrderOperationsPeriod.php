<?php

declare(strict_types=1);

namespace Modules\Reports\App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/** UTC windows for independent placement, cancellation-event and commitment-due populations. */
final readonly class OrderOperationsPeriod
{
    public function __construct(public string $from, public string $to, public string $asOf) {}

    public static function fromInput(array $input): self
    {
        $cutoff = CarbonImmutable::now('UTC')->startOfDay();
        $from = (string) ($input['from'] ?? $cutoff->subDays(30)->toDateString());
        $to = (string) ($input['to'] ?? $cutoff->subDay()->toDateString());
        try {
            $start = CarbonImmutable::createFromFormat('!Y-m-d', $from, 'UTC');
            $end = CarbonImmutable::createFromFormat('!Y-m-d', $to, 'UTC');
            if ($start->toDateString() !== $from || $end->toDateString() !== $to || $end->lt($start)
                || $end->gte($cutoff) || $start->diffInDays($end) > 92) {
                throw new \InvalidArgumentException;
            }
        } catch (\Throwable) {
            throw ValidationException::withMessages(['from' => [__('reports::app.operations.window-invalid')]]);
        }

        return new self($from, $to, $cutoff->format('Y-m-d H:i:s'));
    }
}

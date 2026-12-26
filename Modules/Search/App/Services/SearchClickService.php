<?php

declare(strict_types=1);

namespace Modules\Search\App\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use JsonException;
use Modules\Search\App\Contracts\SearchClickServiceInterface;
use Modules\Search\App\Contracts\SearchQueryLogRepositoryInterface;

final readonly class SearchClickService implements SearchClickServiceInterface
{
    public function __construct(private SearchQueryLogRepositoryInterface $repository) {}

    public function proof(int $tenantId, int $journeyId, string $eventId, array $productIds): string
    {
        return Crypt::encryptString(json_encode([
            'tenant' => $tenantId,
            'journey' => $journeyId,
            'event' => $eventId,
            'ids' => $productIds,
            'expires' => now()->addMinutes(15)->timestamp,
        ], JSON_THROW_ON_ERROR));
    }

    public function record(int $tenantId, int $journeyId, string $proof, int $productId): bool
    {
        try {
            $claims = json_decode(Crypt::decryptString($proof), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return false;
        }

        if (($claims['tenant'] ?? null) !== $tenantId || ($claims['journey'] ?? null) !== $journeyId
            || ($claims['expires'] ?? 0) <= now()->timestamp || ! is_array($claims['ids'] ?? null)) {
            return false;
        }

        $position = array_search($productId, $claims['ids'], true);
        if ($position === false) {
            return false;
        }

        $this->repository->recordClick($tenantId, $claims['event'], $productId, $position + 1);

        return true;
    }
}

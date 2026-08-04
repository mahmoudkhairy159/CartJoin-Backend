<?php

declare(strict_types=1);

namespace Modules\Currency\App\Services;

use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Currency\App\Contracts\CurrencyServiceInterface;
use Modules\Currency\App\Models\Currency;
use Modules\Currency\App\Repositories\CurrencyRepository;

class CurrencyService extends BaseService implements CurrencyServiceInterface
{
    public function __construct(
        protected CurrencyRepository $currencyRepository
    ) {
        $this->model = new Currency;
    }

    protected function getRepository(): CustomBaseRepository
    {
        return $this->currencyRepository;
    }

    /**
     * Stamp the acting platform admin on the new currency record, then delegate
     * to the repository. The translatable name (locale arrays) flows through to
     * Eloquent's Translatable create() unchanged.
     *
     * @throws Exception
     */
    public function createOne(array $data): Model
    {
        $data['created_by'] = Auth::guard('admin-api')->id();

        $record = $this->currencyRepository->createOne($data);

        if (! $record) {
            throw new Exception(__('basemodule::app.create-failed'));
        }

        return $record;
    }

    /**
     * @throws Exception
     */
    public function updateOne(array $data, int $id): bool
    {
        $data['updated_by'] = Auth::guard('admin-api')->id();

        $updated = $this->currencyRepository->updateOne($data, $id);

        if (! $updated) {
            throw new Exception(__('basemodule::app.update-failed'));
        }

        return (bool) $updated;
    }

    /**
     * @throws Exception
     */
    public function findByCode(string $code)
    {
        $currency = $this->currencyRepository->findByCode($code);

        if (! $currency) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        return $currency;
    }

    /**
     * @throws Exception
     */
    public function activate(int $id): bool
    {
        return $this->currencyRepository->activate($id);
    }

    /**
     * @throws Exception
     */
    public function deactivate(int $id): bool
    {
        return $this->currencyRepository->deactivate($id);
    }

    public function listDropdown(array $filters = [], array $with = [], array $selected = [], int $perPage = 10, array $withCount = []): LengthAwarePaginator
    {
        return $this->currencyRepository
            ->getAll($filters, $with, $selected, withCount: $withCount)
            ->paginate($perPage);
    }

    /**
     * Resolve a currency by preferred code, falling back to the first row if
     * the preferred code doesn't exist. Never throws. REQ-056-002 — consumed
     * by Modules\Cart\App\Services\CartService instead of Cart querying the
     * Currency model directly (constitution Principle II).
     */
    public function findDefault(string $preferredCode): ?Currency
    {
        return $this->currencyRepository->findDefault($preferredCode);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Currency\App\Services;

use App\Support\ApiPagination;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Currency\App\Contracts\CurrencyServiceInterface;
use Modules\Currency\App\Exceptions\CurrencyInUseException;
use Modules\Currency\App\Models\Currency;
use Modules\Currency\App\Repositories\CurrencyRepository;
use Modules\Currency\App\Support\CurrencyReferenceGuard;

class CurrencyService extends BaseService implements CurrencyServiceInterface
{
    public function __construct(
        protected CurrencyRepository $currencyRepository
    ) {}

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

        return parent::createOne($data);
    }

    /**
     * @throws Exception
     */
    public function updateOne(array $data, int $id): bool
    {
        $data['updated_by'] = Auth::guard('admin-api')->id();

        return parent::updateOne($data, $id);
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

    /**
     * Hard-delete is only allowed when no restrictOnDelete FK references exist.
     * Prefer {@see deactivate()} for operational retirement of a currency code.
     *
     * @throws Exception when the currency is not found
     * @throws CurrencyInUseException when tenant_settings or another table still references the row
     */
    public function deleteOne(int $id): bool
    {
        if ($this->currencyRepository->getOneById($id) === null) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        $referenceCount = CurrencyReferenceGuard::referenceCount($id);

        if ($referenceCount > 0) {
            throw new CurrencyInUseException(
                __('currency::app.admin.currencies.cannot-delete-in-use', ['count' => $referenceCount])
            );
        }

        return parent::deleteOne($id);
    }

    public function listDropdown(array $filters = [], array $with = [], array $selected = [], int $perPage = 10, array $withCount = []): LengthAwarePaginator
    {
        $with[] = 'translations:id,currency_id,locale,name';

        return $this->currencyRepository
            ->getAll($filters, $with, $selected, withCount: $withCount)
            ->paginate(ApiPagination::limit($perPage));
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

    public function findActivePayable(?int $preferredId, string $fallbackCode): ?Currency
    {
        return $this->currencyRepository->findActivePayable($preferredId, $fallbackCode);
    }
}

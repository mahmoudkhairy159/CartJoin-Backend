<?php

declare(strict_types=1);

namespace Modules\Currency\App\Contracts;

use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Currency\App\Models\Currency;

interface CurrencyRepositoryInterface extends CrudRepositoryInterface
{
    public function findByCode(string $code): ?Currency;

    public function findDefault(string $preferredCode): ?Currency;

    public function findActivePayable(?int $preferredId, string $fallbackCode): ?Currency;

    public function activate(int $id): bool;

    public function deactivate(int $id): bool;
}

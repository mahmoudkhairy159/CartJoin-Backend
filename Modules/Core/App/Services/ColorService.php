<?php

declare(strict_types=1);

namespace Modules\Core\App\Services;

use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Core\App\Contracts\ColorServiceInterface;

class ColorService extends BaseService implements ColorServiceInterface
{
    public function __construct(protected CrudRepositoryInterface $colorRepository) {}

    protected function getRepository(): CrudRepositoryInterface
    {
        return $this->colorRepository;
    }
}

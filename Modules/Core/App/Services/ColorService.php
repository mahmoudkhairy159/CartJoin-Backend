<?php

declare(strict_types=1);

namespace Modules\Core\App\Services;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Core\App\Contracts\ColorServiceInterface;
use Modules\Core\App\Repositories\ColorRepository;

class ColorService extends BaseService implements ColorServiceInterface
{
    public function __construct(protected ColorRepository $colorRepository) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->colorRepository;
    }
}

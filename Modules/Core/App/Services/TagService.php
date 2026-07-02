<?php

declare(strict_types=1);

namespace Modules\Core\App\Services;

use Illuminate\Database\Eloquent\Model;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Core\App\Contracts\TagServiceInterface;
use Modules\Core\App\Repositories\TagRepository;

class TagService extends BaseService implements TagServiceInterface
{
    public function __construct(
        protected TagRepository $tagRepository
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->tagRepository;
    }

    public function createOne(array $data): Model
    {
        $data['created_by'] = auth('admin-api')->id();

        return parent::createOne($data);
    }

    public function updateOne(array $data, int $id): bool
    {
        $data['updated_by'] = auth('admin-api')->id();

        return parent::updateOne($data, $id);
    }
}

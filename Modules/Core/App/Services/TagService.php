<?php

declare(strict_types=1);

namespace Modules\Core\App\Services;

use Illuminate\Database\Eloquent\Model;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Core\App\Contracts\TagServiceInterface;

class TagService extends BaseService implements TagServiceInterface
{
    public function __construct(
        protected CrudRepositoryInterface $tagRepository
    ) {}

    protected function getRepository(): CrudRepositoryInterface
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

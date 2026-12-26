<?php

declare(strict_types=1);

namespace Modules\BaseModule\Tests\Feature;

use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Brand\App\Models\Brand;
use Modules\Brand\App\Repositories\BrandRepository;
use ReflectionMethod;
use Tests\TestCase;

final class CrudRepositoryContractTest extends TestCase
{
    public function test_shared_workflows_depend_on_a_repository_contract(): void
    {
        $type = (new ReflectionMethod(BaseService::class, 'getRepository'))->getReturnType();
        $this->assertSame(CrudRepositoryInterface::class, (string) $type);
        $this->assertInstanceOf(CrudRepositoryInterface::class, app(BrandRepository::class));
    }

    public function test_service_workflows_accept_an_adapter_without_the_prettus_base_class(): void
    {
        $repository = $this->createMock(CrudRepositoryInterface::class);
        $service = new class($repository) extends BaseService
        {
            public function __construct(private readonly CrudRepositoryInterface $repository) {}

            protected function getRepository(): CrudRepositoryInterface
            {
                return $this->repository;
            }
        };
        $model = new Brand;
        $repository->expects($this->once())->method('createOne')->with(['code' => 'test'])->willReturn($model);
        $repository->expects($this->once())->method('getOneById')->with(17, ['translations'], ['id'], [])->willReturn($model);
        $repository->expects($this->once())->method('updateOne')->with(['active' => true], 17)->willReturn(true);
        $repository->expects($this->once())->method('deleteOne')->with(17)->willReturn(true);

        $this->assertSame($model, $service->createOne(['code' => 'test']));
        $this->assertSame($model, $service->findOneById(17, ['translations'], ['id']));
        $this->assertTrue($service->updateOne(['active' => true], 17));
        $this->assertTrue($service->deleteOne(17));
    }
}

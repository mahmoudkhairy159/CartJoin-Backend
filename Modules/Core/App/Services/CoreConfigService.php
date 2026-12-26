<?php

declare(strict_types=1);

namespace Modules\Core\App\Services;

use Modules\Core\App\Contracts\CoreConfigRepositoryInterface;
use Modules\Core\App\Contracts\CoreConfigServiceInterface;
use Modules\Core\App\Repositories\CoreConfigRepository;

/**
 * Service-layer wrapper around CoreConfigRepository.
 *
 * REQ-022-001: CoreConfig read/update flows go through a Service implementing
 * CoreConfigServiceInterface, mirroring the Controller -> ServiceInterface ->
 * Service -> Repository -> Model layering used by Color/Tag. This class is a
 * deliberate thin delegate — it preserves CoreConfigRepository's exact public
 * surface so controllers and API consumers see zero behavior change.
 */
class CoreConfigService implements CoreConfigServiceInterface
{
    public function __construct(
        protected CoreConfigRepositoryInterface $coreConfigRepository
    ) {}

    public function getConfigs(): array
    {
        return $this->coreConfigRepository->getConfigs();
    }

    public function getValue(string $key): string|bool|float|int|null
    {
        return $this->coreConfigRepository->getValue($key);
    }

    public function updateConfigs(array $requestConfigs, ?int $expectedRevision = null): bool
    {
        return $this->coreConfigRepository->updateConfigs($requestConfigs, $expectedRevision);
    }

    public function getAllTenantConfigs(): array
    {
        return $this->coreConfigRepository->getAllTenantConfigs();
    }

    public function getAllClientConfigs(): array
    {
        return $this->coreConfigRepository->getAllClientConfigs();
    }

    public function getWebTenantConfigs(): array
    {
        return $this->coreConfigRepository->getWebTenantConfigs();
    }

    public function getMobileTenantConfigs(): array
    {
        return $this->coreConfigRepository->getMobileTenantConfigs();
    }

    public function getWebClientConfigs(): array
    {
        return $this->coreConfigRepository->getWebClientConfigs();
    }

    public function getMobileClientConfigs(): array
    {
        return $this->coreConfigRepository->getMobileClientConfigs();
    }

    public function getClientTermsConfigs(): array
    {
        return $this->coreConfigRepository->getClientTermsConfigs();
    }

    public function getTenantTermsConfigs(): array
    {
        return $this->coreConfigRepository->getTenantTermsConfigs();
    }
}

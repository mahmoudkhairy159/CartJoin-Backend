<?php

declare(strict_types=1);

namespace Modules\Core\App\Contracts;

interface CoreConfigServiceInterface
{
    /**
     * Admin surface: read all platform configs merged with the config blueprint.
     *
     * @return array<string, mixed>
     */
    public function getConfigs(): array;

    /**
     * Admin surface: persist a set of config updates.
     *
     * @param  array<string, mixed>  $requestConfigs
     */
    public function updateConfigs(array $requestConfigs): bool;

    /**
     * Tenant surface: general/contacts/mobile sections for storefront tenants.
     *
     * @return array<string, mixed>
     */
    public function getAllTenantConfigs(): array;

    /**
     * User surface: general/contacts/client_mobile sections for storefront clients.
     *
     * @return array<string, mixed>
     */
    public function getAllClientConfigs(): array;

    /**
     * @return array<string, mixed>
     */
    public function getWebTenantConfigs(): array;

    /**
     * @return array<string, mixed>
     */
    public function getMobileTenantConfigs(): array;

    /**
     * @return array<string, mixed>
     */
    public function getWebClientConfigs(): array;

    /**
     * @return array<string, mixed>
     */
    public function getMobileClientConfigs(): array;

    /**
     * Admin surface: tenant-scoped terms (privacy / terms / cancellation).
     *
     * @return array{privacy_policy: mixed, terms_of_services: mixed, cancellation_policy: mixed}
     */
    public function getTermsConfigs(): array;

    /**
     * Admin/Tenant surface: client-facing terms.
     *
     * @return array{privacy_policy: mixed, terms_of_services: mixed, cancellation_policy: mixed}
     */
    public function getClientTermsConfigs(): array;

    /**
     * Tenant/User surface: tenant terms.
     *
     * @return array{privacy_policy: mixed, terms_of_services: mixed, cancellation_policy: mixed}
     */
    public function getTenantTermsConfigs(): array;
}

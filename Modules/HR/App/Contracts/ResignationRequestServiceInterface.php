<?php

declare(strict_types=1);

namespace Modules\HR\App\Contracts;

use Modules\HR\App\Enums\ResignationRequestStatusEnum;

interface ResignationRequestServiceInterface
{
    /**
     * Get paginated list of resignation requests with filtering and relationships.
     */
    public function list(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15,
        array $withCount = []
    );

    /**
     * Get paginated list of resignation requests for a specific driver.
     */
    public function listByDriverId(
        int $driverId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15,
        array $withCount = []
    );

    /**
     * Create a new resignation request.
     */
    public function create(array $data);

    /**
     * Find a resignation request by ID with relationships.
     */
    public function find(
        int $id,
        array $with = [],
        array $selected = [],
        array $withCount = []
    );

    /**
     * Update a resignation request.
     */
    public function update(int $id, array $data);

    /**
     * Delete a resignation request.
     */
    public function delete(int $id);

    /**
     * Approve a resignation request.
     */
    public function approve(int $id, int $reviewedBy, ?string $hrComments = null);

    /**
     * Reject a resignation request.
     */
    public function reject(int $id, int $reviewedBy, ?string $hrComments = null);

    /**
     * Get resignation requests by status.
     */
    public function getByStatus(
        ResignationRequestStatusEnum $status,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15,
        array $withCount = []
    );

    /**
     * Get pending resignation requests.
     */
    public function getPending(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15,
        array $withCount = []
    );

    /**
     * Get approved resignation requests.
     */
    public function getApproved(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15,
        array $withCount = []
    );

    /**
     * Get rejected resignation requests.
     */
    public function getRejected(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15,
        array $withCount = []
    );

    /**
     * Get resignation request statistics.
     */
    public function getStatistics(array $filters = []): array;

   
    /**
     * Export resignation requests.
     */
    public function exportResignationRequests(array $filters = [], int $chunkSize = 1000);
}

<?php

declare(strict_types=1);

namespace Modules\HR\App\Contracts;

use Modules\HR\App\Enums\LeaveRequestStatusEnum;

interface LeaveRequestServiceInterface
{
    /**
     * Get paginated list of leave requests with filtering and relationships.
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
     * Get paginated list of leave requests for a specific driver.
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
     * Create a new leave request.
     */
    public function create(array $data);

    /**
     * Find a leave request by ID with relationships.
     */
    public function find(
        int $id,
        array $with = [],
        array $selected = [],
        array $withCount = []
    );

    /**
     * Update a leave request.
     */
    public function update(int $id, array $data);

    /**
     * Delete a leave request.
     */
    public function delete(int $id);

    /**
     * Approve a leave request.
     */
    public function approve(int $id, int $reviewedBy, ?string $hrComments = null);

    /**
     * Reject a leave request.
     */
    public function reject(int $id, int $reviewedBy, ?string $hrComments = null);

    /**
     * Get leave requests by status.
     */
    public function getByStatus(
        LeaveRequestStatusEnum $status,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15,
        array $withCount = []
    );

    /**
     * Get pending leave requests.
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
     * Get approved leave requests.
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
     * Get rejected leave requests.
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
     * Get cancelled leave requests.
     */
    public function getCancelled(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15,
        array $withCount = []
    );

    /**
     * Get leave request statistics.
     */
    public function getStatistics(array $filters = []): array;

    /**
     * Export leave requests.
     */
    public function exportLeaveRequests(array $filters = [], int $chunkSize = 1000);
}

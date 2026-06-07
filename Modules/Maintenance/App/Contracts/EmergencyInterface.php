<?php

namespace Modules\Maintenance\App\Contracts;

interface EmergencyInterface
{
    // Admin
    public function list(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15
    );

    public function find(
        int $id,
        array $with = [],
        array $selected = []
    );

    // Driver
    public function driverList(
        int $driverId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15
    );

    public function driverFind(
        int $driverId,
        int $id,
        array $with = [],
        array $selected = []
    );

    public function driverFindByTripId(
        int $driverId,
        int $tripId,
        array $with = [],
        array $selected = []
    );

    public function submit(int $driverId, array $data);

    // Admin actions
    public function acknowledge(int $id, int $adminId);

    public function assignServiceCenter(int $id, array $data);

    public function assignSupporter(int $id, array $data);

    public function resolve(int $id, int $adminId);

    public function export(array $filters = [], int $chunkSize = 1000);
}

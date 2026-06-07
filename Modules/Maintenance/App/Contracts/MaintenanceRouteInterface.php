<?php

namespace Modules\Maintenance\App\Contracts;

interface MaintenanceRouteInterface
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

    public function store(array $data);

    public function update(int $id, array $data);

    public function destroy(int $id);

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

    public function request(int $driverId, array $data);

    public function start(int $driverId, int $id, array $data);

    public function end(int $driverId, int $id, array $data);

    public function cancel(int $driverId, int $id);

    // Admin actions
    public function accept(int $id, array $data = []);

    public function reject(int $id, array $data);

    public function export(array $filters = [], int $chunkSize = 1000);
}

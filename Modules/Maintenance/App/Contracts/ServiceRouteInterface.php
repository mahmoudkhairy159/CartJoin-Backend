<?php

namespace Modules\Maintenance\App\Contracts;

interface ServiceRouteInterface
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

    public function start(int $driverId, array $data);

    public function end(int $driverId, int $id, array $data);

    public function cancel(int $driverId, int $id);

    public function export(array $filters = [], int $chunkSize = 1000);
}

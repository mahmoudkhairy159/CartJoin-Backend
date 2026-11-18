<?php

declare(strict_types=1);

return [
    'name' => 'Vendor',

    // PERF-001: named queues for export/import-preview jobs (never the default queue).
    'queues' => [
        'exports' => 'exports',
        'imports' => 'imports',
    ],

    // Hours a completed export/import-preview job's result stays downloadable.
    'export_job_expiry_hours' => 24,

    'export_disk' => 'local',
];

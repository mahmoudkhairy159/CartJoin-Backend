<?php

declare(strict_types=1);

namespace Modules\BaseModule\Tests\Feature;

use Illuminate\Database\Eloquent\Model;

/**
 * Throwaway Eloquent model bound to the ad-hoc test table used by
 * CustomBaseRepositoryLoggingTest (no factory needed).
 */
class BaseModuleTestRecord extends Model
{
    protected $table = 'base_module_test_records';

    protected $guarded = [];
}

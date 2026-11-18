<?php

declare(strict_types=1);

use App\Helpers\Core;
use App\Helpers\IpInfo;

if (! function_exists('core')) {
    /**
     * Core helper.
     *
     * @return App\Helpers\Helpers\Core
     */
    function core()
    {
        return app()->make(Core::class);
    }
}

if (! function_exists('ipInfo')) {
    /**
     * Core helper.
     *
     * @return App\Helpers\Helpers\IpInfo
     */
    function ipInfo()
    {
        return app()->make(IpInfo::class);
    }
}

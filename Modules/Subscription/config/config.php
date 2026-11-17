<?php

declare(strict_types=1);

return ['name' => 'Subscription', 'test_adapter_enabled' => env('SUBSCRIPTION_TEST_ADAPTER_ENABLED', in_array(env('APP_ENV', 'production'), ['local', 'testing'], true))];

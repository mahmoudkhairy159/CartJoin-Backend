<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Exceptions;

use InvalidArgumentException;

final class UnsafeWebhookUrlException extends InvalidArgumentException {}

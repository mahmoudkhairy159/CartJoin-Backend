<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\Exceptions;

use RuntimeException;

/** A translated, customer-facing reason for declining a wishlist action. */
final class WishlistActionRejected extends RuntimeException {}

<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\Exceptions;

use RuntimeException;

/**
 * Thrown when a wishlist item (variant) is not found in the buyer's wishlist.
 * Carries a localized message but is typed so callers can branch on the class
 * (not on a localized string) for 404-vs-422 classification.
 */
class WishlistItemNotFoundException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(__('wishlist::app.wishlist.items.not-found'));
    }
}

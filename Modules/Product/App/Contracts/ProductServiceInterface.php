<?php

declare(strict_types=1);

namespace Modules\Product\App\Contracts;

use Illuminate\Database\Eloquent\Model;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface ProductServiceInterface extends BaseServiceInterface
{
    /**
     * Move a product to ACTIVE status and stamp published_at = now().
     */
    public function publish(int $id): Model;

    /**
     * Move a product to INACTIVE status (manually deactivated).
     */
    public function unpublish(int $id): Model;

    /**
     * Vendor surface: move a product from DRAFT to UNDER_REVIEW.
     */
    public function submitForReview(int $id): Model;
}

<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Http\Controllers;

use Exception;
use Illuminate\Http\JsonResponse;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Pricing\App\Contracts\ProductPriceServiceInterface;
use Modules\Pricing\App\Exceptions\PriceVariantUnavailable;

abstract class ScopedProductPriceController extends BaseController
{
    abstract protected function getService(): ProductPriceServiceInterface;

    protected function requirePriceOwnership(int $id): void
    {
        abort_unless($this->getService()->hasPrice($id), 404, $this->notFoundMessage());
    }

    protected function internalServerErrorResponse(Exception $e): JsonResponse
    {
        if ($e instanceof PriceVariantUnavailable) {
            $message = __('pricing::app.product-price.variant-not-found');

            return $this->errorResponse(['variant_id' => [$message]], $message, 404);
        }

        return parent::internalServerErrorResponse($e);
    }
}

<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Requests\User;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\FlashSale\App\Contracts\FlashSaleStorefrontInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ShowStorefrontSaleRequest extends StorefrontSaleRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'products_page' => ['sometimes', 'integer', 'min:1'],
            'products_per_page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function pageSize(): int
    {
        return min(50, (int) $this->validated('products_per_page', 24));
    }

    protected function failedValidation(Validator $validator): void
    {
        // Keep hidden sales indistinguishable from missing ones without a second lookup on valid reads.
        try {
            $this->container->make(FlashSaleStorefrontInterface::class)
                ->visibleSale($this->storeId(), (string) $this->route('slug'));
        } catch (ModelNotFoundException|NotFoundHttpException $error) {
            throw new NotFoundHttpException(previous: $error, headers: ['Cache-Control' => 'private, no-store']);
        }

        parent::failedValidation($validator);
    }
}

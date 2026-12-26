<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Requests\Vendor;

use Modules\Invoice\App\Http\Requests\InvoiceListRequest;

final class InvoiceIndexRequest extends InvoiceListRequest
{
    public function authorize(): bool
    {
        return $this->user('vendor-api') !== null;
    }
}

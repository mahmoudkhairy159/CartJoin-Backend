<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Requests\Tenant\PriceList;

use Modules\PriceList\App\Support\PriceListCsvFormat;

final class StartPriceListCsvImportRequest extends PriceListCsvRevisionRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'file' => ['required', 'file', 'extensions:csv', 'max:'.PriceListCsvFormat::MAX_FILE_KIB],
        ];
    }
}

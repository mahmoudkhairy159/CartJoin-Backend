<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Requests\Tenant\ProviderRateQuote;

use Modules\BaseModule\App\Http\Requests\FlaggedListQueryRequest;

final class ListProviderRateQuotesRequest extends FlaggedListQueryRequest
{
    public function rules(): array
    {
        return parent::rules() + $this->idRules('providerId');
    }
}

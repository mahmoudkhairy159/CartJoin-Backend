<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class CreditNoteIndexRequest extends ListQueryRequest
{
    public function validationData(): array
    {
        $data = parent::validationData();

        // A malformed scalar trace reference historically yields an empty
        // page. Preserve that response without passing arrays into SQL.
        foreach (['orderId', 'refundId'] as $key) {
            $value = $data[$key] ?? null;
            if (is_scalar($value)) {
                $data[$key] = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
            }
        }

        return $data;
    }

    public function rules(): array
    {
        $traceId = ['nullable', 'integer', 'min:0'];

        return [
            ...parent::rules(),
            ...$this->idRules('tenantId', 'invoiceId'),
            'orderId' => $traceId,
            'refundId' => $traceId,
            'issuedAtFrom' => ['nullable', 'string', 'date'],
            'issuedAtTo' => ['nullable', 'string', 'date'],
        ];
    }
}

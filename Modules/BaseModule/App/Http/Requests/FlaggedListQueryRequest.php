<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Http\Requests;

use App\Support\ListDateRange;

abstract class FlaggedListQueryRequest extends ListQueryRequest
{
    protected const FLAG = 'isActive';

    public function validationData(): array
    {
        $data = parent::validationData();
        $value = $data[static::FLAG] ?? null;
        if (in_array($value, ['true', 'false'], true)) {
            // EloquentFilter must receive an explicit zero for a negative filter.
            $data[static::FLAG] = $value === 'true' ? '1' : '0';
        }

        return $data;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...ListDateRange::rules(),
            static::FLAG => ['nullable', 'boolean'],
        ];
    }
}

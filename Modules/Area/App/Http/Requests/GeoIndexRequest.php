<?php

declare(strict_types=1);

namespace Modules\Area\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class GeoIndexRequest extends ListQueryRequest
{
    public function validationData(): array
    {
        $data = parent::validationData();
        // Preserve the existing precedence when a client sends both spellings.
        foreach (['country_id' => 'countryId', 'state_id' => 'stateId'] as $snake => $camel) {
            if (isset($data[$snake])) {
                $data[$camel] = $data[$snake];
            }
        }

        return $data;
    }

    public function rules(): array
    {
        $controller = $this->route()->getControllerClass();

        return [
            ...parent::rules(),
            ...$this->idRules(...$controller::GEO_ID_FILTERS),
        ];
    }
}

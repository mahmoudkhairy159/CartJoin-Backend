<?php

declare(strict_types=1);

namespace App\Traits;

trait AdminDropdownResourceTrait
{
    /**
     * @return array<string, mixed>
     */
    protected function adminDropdownFields(string $name, bool $includeImage = false, ?string $imageUrl = null): array
    {
        $fields = [
            'id' => $this->id,
            'name' => $name,
        ];

        if ($includeImage) {
            $fields['image_url'] = $imageUrl;
        }

        return $fields;
    }
}

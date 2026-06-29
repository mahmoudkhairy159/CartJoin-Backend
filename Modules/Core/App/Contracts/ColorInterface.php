<?php

namespace Modules\Core\App\Contracts;

use Modules\Core\App\Models\Color;

interface ColorInterface
{
    public function index(array $filters);

    public function store(array $data): Color;

    public function update(int $id, array $data);

    public function delete(int $id);
}

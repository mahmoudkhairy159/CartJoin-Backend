<?php

declare(strict_types=1);

namespace Modules\Core\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Core\App\Models\Color;

class ColorRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return Color::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    /**
     * Colors have no timestamps (Color::$timestamps = false), so the inherited
     * created_at default sort raises "Unknown column 'colors.created_at'" and
     * every list/dropdown read 500s. Sort by primary key instead — stable and
     * matches insertion order closely enough for a swatch list.
     */
    protected function applyDefaultSorting(Builder $query, Model $model, string $direction): void
    {
        $query->orderBy($this->qualifyOrderColumn($query, $model, $model->getKeyName()), $direction);
    }
}

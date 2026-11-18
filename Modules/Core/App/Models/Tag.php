<?php

declare(strict_types=1);

namespace Modules\Core\App\Models;

use App\Traits\HasActiveScope;
use EloquentFilter\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Admin\App\Models\Admin;
use Modules\Core\App\Filters\TagFilter;

class Tag extends Model
{
    use Filterable,
        HasActiveScope,
        HasFactory;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = ['name', 'is_active', 'created_by', 'updated_by'];

    protected $casts = [];

    public function modelFilter()
    {
        return $this->provideFilter(TagFilter::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(Admin::class, 'updated_by');
    }
}

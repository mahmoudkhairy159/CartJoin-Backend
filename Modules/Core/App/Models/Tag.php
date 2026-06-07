<?php

namespace Modules\Core\App\Models;

use App\Traits\HasActiveScope;
use Modules\Admin\App\Models\Admin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use EloquentFilter\Filterable;
use Modules\Core\App\Filters\TagFilter;

class Tag extends Model
{
    use HasFactory,
        Filterable,
        HasActiveScope;
    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = ['name', 'status', 'created_by', 'updated_by'];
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
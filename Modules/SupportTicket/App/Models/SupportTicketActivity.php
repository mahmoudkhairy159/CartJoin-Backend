<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\SupportTicket\App\Enums\SupportTicketActivityType;

final class SupportTicketActivity extends Model
{
    public $timestamps = false;

    protected $fillable = ['actor_type', 'actor_id', 'type', 'details', 'created_at'];

    protected $casts = ['type' => SupportTicketActivityType::class, 'details' => 'array', 'created_at' => 'datetime'];
}

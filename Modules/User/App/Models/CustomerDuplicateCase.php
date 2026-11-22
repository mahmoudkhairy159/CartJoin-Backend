<?php

declare(strict_types=1);

namespace Modules\User\App\Models;

use Illuminate\Database\Eloquent\Model;

final class CustomerDuplicateCase extends Model
{
    protected $fillable = ['first_customer_id', 'second_customer_id'];

    protected $casts = [
        'surviving_customer_id' => 'integer',
        'first_proof_version' => 'integer',
        'second_proof_version' => 'integer',
        'proof_expires_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];
}

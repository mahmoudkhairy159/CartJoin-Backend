<?php

declare(strict_types=1);

namespace Modules\Auth\App\Models;

use Illuminate\Database\Eloquent\Model;

final class VerifiedCustomerSocialLink extends Model
{
    protected $fillable = ['user_id', 'google_subject_hash'];

    protected $hidden = ['google_subject_hash'];
}

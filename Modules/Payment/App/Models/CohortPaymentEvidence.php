<?php

declare(strict_types=1);

namespace Modules\Payment\App\Models;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use Illuminate\Database\Eloquent\Model;

final class CohortPaymentEvidence extends Model
{
    use BelongsToCurrentTenant;
    use ImmutableTenantAssignment;

    protected $table = 'cohort_payment_evidence';

    public $timestamps = false;

    protected $guarded = ['*'];
}

<?php
declare(strict_types=1);
namespace Modules\GiftCard\App\Enums;
use Modules\GiftCard\App\Enums\Concerns\HasEnumHelpers;
enum GiftCardPolicyStatus: int { use HasEnumHelpers; case ACTIVE=1; case INACTIVE=2; }

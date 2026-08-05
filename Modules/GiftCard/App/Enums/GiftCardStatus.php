<?php
declare(strict_types=1);
namespace Modules\GiftCard\App\Enums;
use Modules\GiftCard\App\Enums\Concerns\HasEnumHelpers;
enum GiftCardStatus: int { use HasEnumHelpers; case PENDING_PAYMENT=1; case PENDING_ACTIVATION=2; case ACTIVE=3; case DEPLETED=4; case EXPIRED=5; case CANCELLED=6; case SUSPENDED=7; }

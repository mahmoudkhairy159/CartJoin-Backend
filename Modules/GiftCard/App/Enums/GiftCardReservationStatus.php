<?php
declare(strict_types=1);
namespace Modules\GiftCard\App\Enums;
use Modules\GiftCard\App\Enums\Concerns\HasEnumHelpers;
enum GiftCardReservationStatus: int { use HasEnumHelpers; case ACTIVE=1; case CONSUMED=2; case RELEASED=3; case EXPIRED=4; }

<?php
declare(strict_types=1);
namespace Modules\GiftCard\App\Enums;
use Modules\GiftCard\App\Enums\Concerns\HasEnumHelpers;
enum GiftCardType: int { use HasEnumHelpers; case PURCHASED = 1; case COMPENSATORY = 2; }

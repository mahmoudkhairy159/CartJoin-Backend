<?php
declare(strict_types=1);
namespace Modules\GiftCard\App\Enums;
use Modules\GiftCard\App\Enums\Concerns\HasEnumHelpers;
enum GiftCardTransactionType: int { use HasEnumHelpers; case ACTIVATION_CREDIT=1; case COMPENSATORY_CREDIT=2; case REDEMPTION_DEBIT=3; case RESTORATION_CREDIT=4; case ADJUSTMENT_CREDIT=5; case ADJUSTMENT_DEBIT=6; case EXPIRY_DEBIT=7; case CANCELLATION_DEBIT=8; }

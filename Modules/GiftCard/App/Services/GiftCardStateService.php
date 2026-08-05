<?php
declare(strict_types=1);
namespace Modules\GiftCard\App\Services;
use Illuminate\Validation\ValidationException;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Models\GiftCard;
final class GiftCardStateService
{
    private const TRANSITIONS=[1=>[2,6],2=>[3,6],3=>[4,5,6,7],7=>[3,6],4=>[3],5=>[],6=>[]];
    public function transition(GiftCard $card,GiftCardStatus $to): void
    {
        $from=$card->lifecycle_status instanceof GiftCardStatus?$card->lifecycle_status->value:(int)$card->lifecycle_status;
        if ($from===$to->value) return;
        if (!in_array($to->value,self::TRANSITIONS[$from]??[],true)) throw ValidationException::withMessages(['status'=>__('giftcard::app.invalid_state_transition')]);
        $card->forceFill(['lifecycle_status'=>$to->value,$this->timestampField($to)=>now(),'lock_version'=>$card->lock_version+1])->save();
    }
    private function timestampField(GiftCardStatus $status): string { return match($status){ GiftCardStatus::ACTIVE=>'activated_at', GiftCardStatus::DEPLETED=>'depleted_at', GiftCardStatus::EXPIRED=>'expires_at', GiftCardStatus::CANCELLED=>'cancelled_at', GiftCardStatus::SUSPENDED=>'suspended_at', default=>'updated_at' }; }
}

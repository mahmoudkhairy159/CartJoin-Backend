<?php
declare(strict_types=1);
namespace Modules\GiftCard\App\Services;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Models\GiftCardTransaction;
final class GiftCardLedgerService
{
    public function append(GiftCard $card,GiftCardTransactionType $type,string $signedAmount,string $idempotencyKey,?string $sourceEventKey=null,array $metadata=[]): GiftCardTransaction
    {
        return DB::transaction(function() use($card,$type,$signedAmount,$idempotencyKey,$sourceEventKey,$metadata): GiftCardTransaction {
            $locked=GiftCard::query()->where('tenant_id',$card->tenant_id)->whereKey($card->id)->lockForUpdate()->firstOrFail();
            $existing=GiftCardTransaction::query()->where('tenant_id',$locked->tenant_id)->where('idempotency_key',$idempotencyKey)->first();
            if($existing) return $existing;
            $before=(string)$locked->current_balance; $after=bcadd($before,$signedAmount,2);
            if(bccomp($after,'0.00',2)<0) throw ValidationException::withMessages(['amount'=>__('giftcard::app.insufficient_balance')]);
            $transaction=GiftCardTransaction::query()->create(['tenant_id'=>$locked->tenant_id,'gift_card_id'=>$locked->id,'currency_id'=>$locked->currency_id,'type'=>str_starts_with($signedAmount,'-')?2:1,'entry_type'=>$type->value,'amount'=>$signedAmount,'balance_before'=>$before,'balance_after'=>$after,'idempotency_key'=>$idempotencyKey,'source_event_key'=>$sourceEventKey,'effective_at'=>now(),'metadata'=>$metadata]);
            $locked->forceFill(['current_balance'=>$after,'lock_version'=>$locked->lock_version+1])->save();
            return $transaction;
        },3);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Resources\Tenant;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Wallet\App\Models\WalletAdjustmentRequest;

/** @mixin WalletAdjustmentRequest */
final class WalletAdjustmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $fields = array_intersect_key($this->resource->attributesToArray(), array_flip([
            'id', 'public_id', 'tenant_id', 'currency_id', 'direction', 'amount', 'status',
            'reason_code', 'note', 'requested_by_type', 'requested_by_id', 'decided_by_type',
            'decided_by_id', 'decision_note', 'ledger_entry_id', 'requested_at', 'decided_at',
            'posted_at', 'expires_at', 'failed_at', 'failure_code', 'created_at', 'updated_at',
        ]));
        $hasAccount = $this->resource->relationLoaded('walletAccount');
        $account = $hasAccount ? $this->resource->getRelation('walletAccount') : null;
        $inScope = $hasAccount ? $account !== null : ($this->resource->account_in_scope ?? true);
        $fields['wallet_account_id'] = $inScope ? $this->wallet_account_id : null;

        if ($hasAccount) {
            $user = $account?->relationLoaded('user') ? $account->getRelation('user') : null;
            $fields['wallet_account'] = $account ? [
                'public_id' => $account->public_id,
                'user' => $user?->only(['id', 'name', 'email']),
            ] : null;
        }

        return $fields;
    }
}

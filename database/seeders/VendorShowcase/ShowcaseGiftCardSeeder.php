<?php

declare(strict_types=1);

namespace Database\Seeders\VendorShowcase;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\GiftCard\App\Enums\GiftCardPolicyStatus;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use Modules\GiftCard\App\Enums\GiftCardType;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Models\GiftCardPolicy;
use Modules\GiftCard\App\Models\GiftCardTransaction;
use Modules\GiftCard\App\Services\GiftCardCodeService;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;

/**
 * A real, spendable gift card for the showcase customer.
 *
 * Every showcase order (`ShowcaseOrderSeeder`) already commits
 * `gift_card_total => '0.00'`, so retroactively redeeming this card
 * against one of those orders would make the order's own totals
 * inconsistent with a new `order_gift_card_redemptions` row. Instead this
 * seeds a card the customer purchased/received and has NOT yet spent: a
 * fully valid, non-empty `gift_cards` + `gift_card_transactions` row set
 * (the activation credit) that leaves `order_gift_card_redemptions`
 * untouched (0 rows) — the correct state for an un-redeemed card.
 *
 * Field shapes mirror `GiftCardIssuanceService::issue()` /
 * `GiftCardLedgerService::append()` (the real issuance/ledger code paths)
 * so this row is indistinguishable from one issued through the app.
 */
class ShowcaseGiftCardSeeder extends Seeder
{
    use ReportsSeederStatistics;

    private const IDEMPOTENCY_KEY_PREFIX = 'showcase-giftcard-issue-';

    private const AMOUNT = '250.00';

    public function run(): void
    {
        $tenant = Tenant::query()->where('code', ShowcaseCatalogSeeder::TENANT_CODE)->first();

        if (! $tenant) {
            $this->command?->warn('ShowcaseGiftCardSeeder: anchor tenant not found.');

            return;
        }

        $customerId = Order::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('order_number', 'like', 'SHOWCASE-%')
            ->orderBy('id')
            ->value('user_id');

        $currencyId = TenantSetting::withoutGlobalScopes()->where('tenant_id', $tenant->id)->value('currency_id');

        $policy = GiftCardPolicy::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('card_type', GiftCardType::PURCHASED->value)
            ->where('status', GiftCardPolicyStatus::ACTIVE->value)
            ->first();

        if ($customerId === null || $currencyId === null || $policy === null) {
            $this->command?->warn('ShowcaseGiftCardSeeder: run ShowcaseOrderSeeder/TenantSetting/GiftCardSeeder first.');

            return;
        }

        $codes = new GiftCardCodeService;
        $idempotencyKey = self::IDEMPOTENCY_KEY_PREFIX.$tenant->id;

        $card = GiftCard::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('idempotency_key', $idempotencyKey)->first();
        $cardCreated = false;

        if ($card === null) {
            $raw = $codes->generate();

            $card = GiftCard::withoutGlobalScopes()->create([
                'tenant_id' => $tenant->id,
                'public_id' => (string) Str::uuid(),
                'code_digest' => $codes->digest((int) $tenant->id, $raw),
                'code_prefix' => $codes->prefix($raw),
                'code_last_four' => $codes->lastFour($raw),
                'type' => GiftCardType::PURCHASED->value,
                'card_type' => GiftCardType::PURCHASED->value,
                'initial_balance' => self::AMOUNT,
                'current_balance' => '0.00',
                'currency_id' => $currencyId,
                'status' => GiftCardStatus::ACTIVE->value,
                'purchaser_user_id' => $customerId,
                'owner_user_id' => $customerId,
                'recipient_name' => 'Karim Nabil',
                'gift_message' => 'Loyal-customer bonus gift card — vendor showcase demo data.',
                'policy_snapshot' => $policy->toArray(),
                'idempotency_key' => $idempotencyKey,
                'purchase_source_key' => 'showcase-giftcard-purchase-'.$tenant->id,
                'lifecycle_status' => GiftCardStatus::ACTIVE->value,
                'expires_at' => now()->addDays((int) $policy->expiry_days),
                'activated_at' => now(),
            ]);

            // Encrypted delivery secret cache, matching GiftCardIssuanceService's
            // real flow — never persisted in plaintext on the row itself.
            Cache::put(
                'gift-card-delivery:'.$card->public_id,
                Crypt::encryptString($raw),
                now()->addHours(720)
            );

            $cardCreated = true;
        }

        $transactionIdempotencyKey = 'showcase-giftcard-activation-'.$tenant->id;
        $transaction = GiftCardTransaction::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('idempotency_key', $transactionIdempotencyKey)
            ->first();

        if ($transaction === null) {
            $before = (string) $card->current_balance;
            $after = bcadd($before, self::AMOUNT, 2);

            $transaction = GiftCardTransaction::withoutGlobalScopes()->create([
                'tenant_id' => $tenant->id,
                'gift_card_id' => $card->id,
                'currency_id' => $currencyId,
                'type' => 1, // credit
                'entry_type' => GiftCardTransactionType::ACTIVATION_CREDIT->value,
                'amount' => self::AMOUNT,
                'balance_before' => $before,
                'balance_after' => $after,
                'idempotency_key' => $transactionIdempotencyKey,
                'source_event_key' => 'showcase-giftcard-activation-event-'.$tenant->id,
                'notes' => 'Activation credit for the showcase vendor bonus gift card.',
                'effective_at' => $card->activated_at ?? now(),
            ]);

            $card->forceFill(['current_balance' => $after])->save();
        }

        $this->seedStatistics('ShowcaseGiftCardSeeder', [
            'Tenant' => $tenant->code,
            'Customer user_id' => $customerId,
            'Gift card id' => $card->id,
            'Gift card created' => $cardCreated ? 'yes' : 'no (existing)',
            'Gift card balance' => $card->current_balance,
            'Activation transaction id' => $transaction->id,
            'order_gift_card_redemptions rows' => 'intentionally 0 — see class docblock',
        ]);
    }
}

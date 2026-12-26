<?php

declare(strict_types=1);

namespace Modules\User\App\Repositories;

use App\Scopes\NotSelfDeletedScope;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Notification\App\Contracts\NotificationPushEndpointRepositoryInterface;
use Modules\Payment\App\Enums\PaymentIntentStatusCode;
use Modules\User\App\Contracts\CustomerAccountDispositionRepositoryInterface;
use Modules\User\App\Enums\UserExportJobType;
use Modules\User\App\Models\CustomerDuplicateCase;
use Modules\User\App\Models\User;

final class CustomerAccountDispositionRepository extends CustomBaseRepository implements CustomerAccountDispositionRepositoryInterface
{
    public function model(): string
    {
        return User::class;
    }

    public function customer(int $id): User
    {
        return User::withoutGlobalScope(NotSelfDeletedScope::class)->where('is_guest', 0)->lockForUpdate()->findOrFail($id);
    }

    public function duplicateCase(int $id): CustomerDuplicateCase
    {
        return CustomerDuplicateCase::query()->lockForUpdate()->findOrFail($id);
    }

    public function mergeRetainedRecords(int $sourceId, int $survivorId): void
    {
        $relationships = DB::table('tenant_customers')->whereIn('user_id', [$sourceId, $survivorId])
            ->orderBy('id')->lockForUpdate()->get()->groupBy('tenant_id');
        foreach ($relationships as $tenantId => $accounts) {
            $source = $accounts->firstWhere('user_id', $sourceId);
            if (! $source) {
                continue;
            }
            $survivor = $accounts->firstWhere('user_id', $survivorId);
            abort_if((bool) $source->blocked || (bool) $survivor?->blocked
                || ($survivor && ! $source->is_active && $survivor->is_active),
                409, 'A store restriction requires reconciliation.');
            if (! $survivor) {
                DB::table('tenant_customers')->insert([
                    'tenant_id' => $tenantId, 'user_id' => $survivorId,
                    'is_active' => $source->is_active, 'blocked' => 0,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $this->moveStoreRecords($sourceId, $survivorId, (int) $tenantId);
        }

        // Existing records lacking a verified store relationship require staff review.
        foreach (['orders', 'invoices', 'return_requests', 'user_addresses'] as $table) {
            abort_if(DB::table($table)->where('user_id', $sourceId)->exists(), 409,
                'Legacy records require a verified store relationship.');
        }
    }

    private function moveStoreRecords(int $sourceId, int $survivorId, int $tenantId): void
    {
        $orders = DB::table('orders')->where('tenant_id', $tenantId)->where('user_id', $sourceId);
        $invoices = DB::table('invoices')->where('tenant_id', $tenantId)->where('user_id', $sourceId);
        $orders->lockForUpdate()->get(['id']);
        $invoices->lockForUpdate()->get(['id']);

        abort_if((clone $orders)->where(fn ($order) => $order->where('wallet_total', '!=', 0)
            ->orWhere('gift_card_total', '!=', 0)->orWhere('loyalty_discount_total', '!=', 0))->exists(),
            409, 'Orders with internal tender require ledger reconciliation.');

        $pendingPayment = DB::table('payment_intents')->where('tenant_id', $tenantId)
            ->whereIn('status', [PaymentIntentStatusCode::PENDING->value, PaymentIntentStatusCode::REQUIRES_ACTION->value,
                PaymentIntentStatusCode::PROCESSING->value])
            ->where(fn ($intent) => $intent->whereIn('order_id', (clone $orders)->select('id'))
                ->orWhereIn('invoice_id', (clone $invoices)->select('id')))->exists();
        abort_if($pendingPayment, 409, 'Payment is still in progress.');

        $otherInvoice = (clone $orders)->whereNotNull('invoice_id')
            ->whereNotIn('invoice_id', (clone $invoices)->select('id'))->exists();
        $otherBuyer = DB::table('orders')->where('tenant_id', $tenantId)
            ->whereIn('invoice_id', (clone $invoices)->select('id'))
            ->where(fn ($children) => $children->whereNull('user_id')->orWhere('user_id', '!=', $sourceId))->exists();
        abort_if($otherInvoice || $otherBuyer, 409, 'Invoice and order ownership require reconciliation.');

        // Update the access owner on purchase records. Payments, refunds, tenders
        // and their immutable accounting references retain their original identities.
        DB::table('return_requests')->where('tenant_id', $tenantId)->where('user_id', $sourceId)
            ->whereIn('order_id', (clone $orders)->select('id'))->update(['user_id' => $survivorId]);
        $orders->update(['user_id' => $survivorId]);
        $invoices->update(['user_id' => $survivorId]);
        DB::table('user_addresses')->where('tenant_id', $tenantId)->where('user_id', $sourceId)
            ->update(['user_id' => $survivorId]);
    }

    public function eraseProfile(User $user): void
    {
        foreach (['o_t_ps', 'user_auth_providers', 'verified_customer_social_links', 'customer_verification_challenges',
            'customer_sessions', 'fcm_tokens', 'user_addresses', 'user_group_members'] as $table) {
            DB::table($table)->where('user_id', $user->id)->delete();
        }
        DB::table('tenant_customers')->where('user_id', $user->id)->update([
            'is_active' => 0, 'blocked' => 1, 'default_shipping_address_id' => null, 'default_billing_address_id' => null,
        ]);
        DB::table('customer_marketing_consents')->where('user_id', $user->id)->update(['granted' => 0]);
        DB::table('wishlists')->where('user_id', $user->id)->delete();
        DB::table('user_export_jobs')->where('requester_guard', 'user-api')->where('requester_id', $user->id)
            ->where('type', UserExportJobType::CUSTOMER_PORTABILITY->value)->update(['expires_at' => now()]);
        $user->setRawAttributes([...$user->getAttributes(), 'password' => null]);
        $user->forceFill([
            'name' => null,
            'username' => 'erased_'.bin2hex(random_bytes(18)),
            'email' => null,
            'phone' => null,
            'normalized_phone' => null,
            'pending_phone' => null,
            'pending_phone_requested_at' => null,
            'image' => null,
            'verified_at' => null,
            'email_verified_at' => null,
            'phone_verified_at' => null,
            'guest_phone' => null,
            'guest_email' => null,
            'erasure_photo_path' => $user->image,
            'default_shipping_address_id' => null,
            'default_billing_address_id' => null,
            'last_login_at' => null,
            'last_failed_login_at' => null,
            'login_attempts' => 0,
            'is_active' => 0,
            'blocked' => 1,
            'deleted_by_user_at' => $user->deleted_by_user_at ?? now(),
            'account_erased_at' => now(),
            'token_version' => (int) $user->token_version + 1,
        ]);
        if (! $user->save()) {
            throw new \RuntimeException('Customer erasure was not saved.');
        }
        app(NotificationPushEndpointRepositoryInterface::class)->revoke($user);
    }

    public function saveCase(CustomerDuplicateCase $case): void
    {
        if (! $case->exists || ! $case->save()) {
            throw new \RuntimeException('Duplicate customer case was not saved.');
        }
    }
}

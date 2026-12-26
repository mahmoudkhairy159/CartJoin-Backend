<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Repositories;

use App\Contracts\Tenancy\TenantContextInterface;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\GuestShoppingSession;
use Modules\Invoice\App\Contracts\CheckoutSessionRepositoryInterface;
use Modules\Invoice\App\Exceptions\CheckoutValidationException;
use Modules\Invoice\App\Models\CheckoutSession;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\App\Repositories\Concerns\ChecksDocumentWrites;

final class CheckoutSessionRepository extends CustomBaseRepository implements CheckoutSessionRepositoryInterface
{
    use ChecksDocumentWrites;

    public function model(): string
    {
        return CheckoutSession::class;
    }

    /** All writers take the same tenant lock first, including claim, merge and placement. */
    public function transaction(callable $write): mixed
    {
        // A unique race needs a new transaction to see the winning commit.
        // Laravel also rolls back and retries deadlocks from the outermost lock.
        for ($attempt = 0; ; $attempt++) {
            try {
                return DB::transaction($write, 3);
            } catch (QueryException $error) {
                if ($error instanceof UniqueConstraintViolationException) {
                    if ($attempt === 0) {
                        continue;
                    }
                } elseif (! in_array((int) ($error->errorInfo[1] ?? 0), [1205, 1213], true)
                    && (string) $error->getCode() !== '40001') {
                    throw $error;
                }

                throw new CheckoutValidationException(['code' => 'checkout_pending'], __('invoice::app.checkout.recover'), 409, $error);
            }
        }
    }

    public function authorize(int $tenantId, int $buyerId, ?GuestShoppingSession $guest, bool $write = false): void
    {
        abort_unless($tenantId > 0 && (int) app(TenantContextInterface::class)->id() === $tenantId, 404);
        if ($write) {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
        }
        $user = DB::table('users')->where('id', $buyerId)->where('blocked', 0)->where('is_active', 1)
            ->whereNull('deleted_by_user_at')->where('is_guest', (int) ($guest !== null))
            ->when($write, fn ($q) => $q->lockForUpdate())->first(['tenant_id']);
        abort_unless($user, 404);
        if ($guest !== null) {
            abort_unless((int) $user->tenant_id === $tenantId, 404);
            GuestShoppingSession::query()->where('tenant_id', $tenantId)->where('user_id', $buyerId)
                ->whereKey($guest->id)->where('token_hash', $guest->token_hash)->where('expires_at', '>', now())
                ->when($write, fn ($q) => $q->lockForUpdate())->firstOrFail();

            return;
        }
        $link = DB::table('tenant_customers')->where('tenant_id', $tenantId)->where('user_id', $buyerId)
            ->when($write, fn ($q) => $q->lockForUpdate())->first(['blocked', 'is_active']);
        abort_unless($link ? ($link->is_active && ! $link->blocked) : (int) $user->tenant_id === $tenantId, 404);
    }

    private function owned(int $tenantId, int $buyerId): Builder
    {
        return CheckoutSession::query()->where('tenant_id', $tenantId)->where('user_id', $buyerId);
    }

    public function history(int $tenantId, int $buyerId, ?string $publicId): Collection
    {
        $owned = $this->owned($tenantId, $buyerId)->with([
            'invoice' => fn ($query) => $query->where('tenant_id', $tenantId)->where('user_id', $buyerId),
            'invoice.orders' => fn ($query) => $query->where('tenant_id', $tenantId)->where('user_id', $buyerId)
                ->select(['id', 'invoice_id'])->orderBy('id'),
            'invoice.currency:id,code',
        ]);

        if ($publicId !== null) {
            return new Collection([$owned->where('public_id', $publicId)->firstOrFail()]);
        }

        return $owned->latest('id')->limit(30)->get();
    }

    public function lockByCycle(int $tenantId, int $buyerId, string $cycle): ?CheckoutSession
    {
        return $this->owned($tenantId, $buyerId)->where('purchase_cycle', $cycle)->lockForUpdate()->first();
    }

    public function lockById(int $tenantId, int $buyerId, string $publicId, bool $confirmed = false): CheckoutSession
    {
        return $this->owned($tenantId, $buyerId)->where('public_id', $publicId)
            ->when($confirmed, fn ($query) => $query->whereNotNull('confirmed_at'))->lockForUpdate()->firstOrFail();
    }

    public function cart(int $tenantId, int $buyerId, bool $lock = false): ?Cart
    {
        return Cart::active()->where('tenant_id', $tenantId)->where('user_id', $buyerId)
            ->orderByDesc('id')->when($lock, fn ($q) => $q->lockForUpdate())->first();
    }

    public function invoice(CheckoutSession $checkout, bool $lock = false): Invoice
    {
        return $checkout->invoice()->where('tenant_id', $checkout->tenant_id)->where('user_id', $checkout->user_id)
            ->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
    }

    public function binding(int $tenantId, int $buyerId, int $operation, string $key, string $fingerprint): ?CheckoutSession
    {
        $row = DB::table('checkout_keys')->where('tenant_id', $tenantId)->where('user_id', $buyerId)
            ->where('operation', $operation)->where('key_hash', hash('sha256', $key))->lockForUpdate()->first();
        if (! $row) {
            return null;
        }
        if (! hash_equals($row->input_hash, $fingerprint)) {
            throw CheckoutValidationException::conflict('idempotency_conflict');
        }

        return $this->owned($tenantId, $buyerId)->whereKey($row->checkout_session_id)->lockForUpdate()->firstOrFail();
    }

    public function remember(CheckoutSession $checkout, int $operation, string $key, string $fingerprint): void
    {
        DB::table('checkout_keys')->insert([
            'tenant_id' => $checkout->tenant_id, 'user_id' => $checkout->user_id,
            'checkout_session_id' => $checkout->id, 'operation' => $operation,
            'key_hash' => hash('sha256', $key), 'input_hash' => $fingerprint, 'created_at' => now(),
        ]);
    }

    public function openSession(Cart $cart, string $publicId, DateTimeInterface $expiresAt): CheckoutSession
    {
        return $this->persistDocument(new CheckoutSession([
            'tenant_id' => $cart->tenant_id, 'user_id' => $cart->user_id, 'cart_id' => $cart->id,
            'purchase_cycle' => $cart->purchase_cycle, 'basket_version' => $cart->basket_version,
            'public_id' => $publicId, 'expires_at' => $expiresAt,
        ]));
    }

    public function recordVersion(CheckoutSession $session, int $version): void
    {
        $this->persistDocument($session->fill(['basket_version' => $version]));
    }

    public function linkConfirmation(CheckoutSession $session, Invoice $invoice, string $hash): void
    {
        abort_unless((int) $invoice->tenant_id === (int) $session->tenant_id && (int) $invoice->user_id === (int) $session->user_id, 404);
        $this->persistDocument($invoice->forceFill(['checkout_session_id' => $session->public_id]));
        $this->persistDocument($session->forceFill(['confirmed_at' => now(), 'confirmation_hash' => $hash]));
    }

    public function repeatOrders(Invoice $invoice): Collection
    {
        return $invoice->orders()->where('tenant_id', $invoice->tenant_id)->where('user_id', $invoice->user_id)
            ->where('currency_id', $invoice->currency_id)->orderBy('id')->get(['id']);
    }
}

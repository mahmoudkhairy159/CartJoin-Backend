<?php

declare(strict_types=1);

namespace Modules\Wallet\App\DTOs\Checkout;

/**
 * Reservation/replace result (T037).
 */
final readonly class WalletReservationResult implements \JsonSerializable
{
    public function __construct(
        public string $holdPublicId,
        public string $walletAmount,
        public string $externalRemainder,
        public string $postedBalance,
        public string $heldBalance,
        public string $availableBalance,
        public string $expiresAt,
    ) {}

    public function jsonSerialize(): array
    {
        return [...get_object_vars($this), ...$this->toArray()];
    }

    public function toArray(): array
    {
        return [
            'hold_public_id' => $this->holdPublicId,
            'wallet_amount' => $this->walletAmount,
            'external_remainder' => $this->externalRemainder,
            'posted_balance' => $this->postedBalance,
            'held_balance' => $this->heldBalance,
            'available_balance' => $this->availableBalance,
            'expires_at' => $this->expiresAt,
        ];
    }
}

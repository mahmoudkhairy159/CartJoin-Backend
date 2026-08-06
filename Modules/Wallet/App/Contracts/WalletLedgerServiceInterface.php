<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

use Modules\Wallet\App\DTOs\Ledger\CreditWalletData;
use Modules\Wallet\App\DTOs\Ledger\DebitWalletData;
use Modules\Wallet\App\DTOs\Ledger\ReverseWalletEntryData;
use Modules\Wallet\App\Models\WalletLedgerEntry;

/**
 * The sole posted-balance writer (T039).
 *
 * Every credit/debit/reversal locks the account row, validates state/currency,
 * applies bcmath, writes the immutable ledger entry and account projection in
 * one transaction, writes audit, and dispatches after commit.
 */
interface WalletLedgerServiceInterface
{
    public function credit(CreditWalletData $data): WalletLedgerEntry;

    public function debit(DebitWalletData $data): WalletLedgerEntry;

    public function reverse(ReverseWalletEntryData $data): WalletLedgerEntry;
}

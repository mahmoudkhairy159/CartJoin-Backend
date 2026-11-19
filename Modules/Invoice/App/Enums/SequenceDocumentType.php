<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum SequenceDocumentType: int
{
    use IntegerEnumNames;

    case INVOICE = 1;
    case CREDIT_NOTE = 2;

    public function sourceTable(): string
    {
        return $this === self::INVOICE ? 'invoices' : 'credit_notes';
    }

    public function numberColumn(): string
    {
        return $this->wireName().'_number';
    }
}

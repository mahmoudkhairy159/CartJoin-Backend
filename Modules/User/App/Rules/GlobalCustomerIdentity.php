<?php

declare(strict_types=1);

namespace Modules\User\App\Rules;

use App\Support\PhoneNormalizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

final readonly class GlobalCustomerIdentity implements ValidationRule
{
    public function __construct(private ?int $ignoreId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || trim((string) $value) === '') {
            return;
        }
        $key = PhoneNormalizer::normalizePhone((string) $value) ?? mb_strtolower(trim((string) $value));
        $exists = DB::table('users')->when($this->ignoreId !== null, fn ($q) => $q->where('id', '<>', $this->ignoreId))
            ->where(function ($query) use ($key): void {
                foreach (['email', 'username', 'phone', 'normalized_phone'] as $column) {
                    $query->orWhereRaw("LOWER(TRIM({$column})) = ?", [$key]);
                }
            })->exists();
        if ($exists) {
            $fail(__('validation.unique', ['attribute' => $attribute]));
        }
    }
}

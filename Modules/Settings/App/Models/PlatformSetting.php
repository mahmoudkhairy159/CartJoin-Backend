<?php

declare(strict_types=1);

namespace Modules\Settings\App\Models;

use EloquentFilter\Filterable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Modules\Core\App\Enums\ConfigValueType;
use Modules\Core\App\Traits\TracksUserActionsTrait;
use Modules\Settings\App\Filters\PlatformSettingFilter;
use Modules\Settings\App\Support\SettingsRegistry;

/**
 * A platform-wide typed setting (REQ-032-001).
 *
 * ENCRYPTION (REQ-032-008): Eloquent's `encrypted` cast is declared per MODEL,
 * so it cannot be applied "only when is_encrypted = true" — every row would be
 * encrypted or none would. The spec's intent (per-key encryption) is therefore
 * implemented with a value accessor/mutator that consults the registry for the
 * row's key. Plaintext never leaves this model on any surface: the API
 * Resources mask encrypted values outright rather than relying on the caller.
 */
class PlatformSetting extends Model
{
    use Filterable,
        HasFactory,
        TracksUserActionsTrait;

    protected $table = 'platform_settings';

    protected $fillable = [
        'key',
        'type',
        'value',
        'is_encrypted',
        'section',
        'display_name',
        'created_by_id',
        'created_by_type',
        'updated_by_id',
        'updated_by_type',
    ];

    protected $casts = [
        'is_encrypted' => 'boolean',
    ];

    public function modelFilter(): string
    {
        return $this->provideFilter(PlatformSettingFilter::class);
    }

    /**
     * Transparently decrypt/encrypt `value` for registry keys flagged
     * `is_encrypted`. Reads tolerate a plaintext row (a key flipped to
     * encrypted after rows already existed) instead of throwing.
     */
    protected function value(): Attribute
    {
        return Attribute::make(
            get: function (?string $value, array $attributes): ?string {
                if ($value === null || ! $this->keyIsEncrypted($attributes)) {
                    return $value;
                }

                try {
                    return Crypt::decryptString($value);
                } catch (DecryptException) {
                    return $value;
                }
            },
            set: function (mixed $value, array $attributes): ?string {
                if ($value === null) {
                    return null;
                }

                $value = (string) $value;

                return $this->keyIsEncrypted($attributes)
                    ? Crypt::encryptString($value)
                    : $value;
            },
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function keyIsEncrypted(array $attributes): bool
    {
        $key = $attributes['key'] ?? $this->attributes['key'] ?? null;

        return is_string($key) && SettingsRegistry::isEncrypted($key);
    }

    /**
     * The row's value coerced into its registered PHP type.
     */
    public function typedValue(): string|bool|float|int|null
    {
        $type = ConfigValueType::tryFrom((string) $this->type);

        return $type?->cast($this->value) ?? $this->value;
    }
}

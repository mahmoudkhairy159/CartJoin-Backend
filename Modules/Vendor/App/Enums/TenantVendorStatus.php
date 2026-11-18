<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Enums;

/**
 * Lifecycle status of a tenant↔vendor marketplace association.
 *
 * Mirrors the `tenant_vendors.status` tinyint column, persisted as:
 *
 *   1 = pending
 *   2 = approved
 *   3 = suspended
 *   4 = rejected
 *
 * `canTransitionTo()` is the single source of truth for the state machine —
 * the documented, legal edges are:
 *
 *   pending   → approved
 *   pending   → rejected
 *   approved  → suspended
 *   suspended → approved
 *   suspended → pending
 *
 * Every other transition (e.g. approved→pending, rejected→approved, or a
 * self-transition) is rejected and the service maps that to a 422.
 */
enum TenantVendorStatus: int
{
    case PENDING = 1;
    case APPROVED = 2;
    case SUSPENDED = 3;
    case REJECTED = 4;

    /**
     * Get all enum values as an array (for Rule::in(...) validation).
     */
    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get all enum names as an array.
     */
    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    /**
     * Resolve a case by its lowercased semantic key ('pending', 'approved', …).
     * Convenient for places that still reference the status by name.
     */
    public static function fromKey(string $key): self
    {
        return match ($key) {
            'pending' => self::PENDING,
            'approved' => self::APPROVED,
            'suspended' => self::SUSPENDED,
            'rejected' => self::REJECTED,
            default => throw new \ValueError("Unknown TenantVendorStatus key: {$key}"),
        };
    }

    /**
     * Whether this status may legally transition to the target status.
     */
    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTargets(), true);
    }

    /**
     * The set of statuses reachable from this status in one step.
     *
     * @return self[]
     */
    public function allowedTargets(): array
    {
        return match ($this) {
            self::PENDING => [self::APPROVED, self::REJECTED],
            self::APPROVED => [self::SUSPENDED],
            self::SUSPENDED => [self::APPROVED, self::PENDING],
            self::REJECTED => [],
        };
    }

    /**
     * Get a human-readable label.
     */
    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Pending',
            self::APPROVED => 'Approved',
            self::SUSPENDED => 'Suspended',
            self::REJECTED => 'Rejected',
        };
    }
}

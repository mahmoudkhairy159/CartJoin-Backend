<?php

declare(strict_types=1);

namespace Modules\Settings\App\Contracts;

interface FeatureReleaseWorkflowInterface
{
    public function save(string $key, array $values, string $reason, int $revision, int $actor): bool;

    public function restore(string $key, int $entry, string $reason, int $revision, int $actor): bool;

    public function draft(string $key, ?int $id, array $stages, string $reason, int $revision, int $actor): void;

    public function transition(string $key, int $id, string $action, string $reason, int $revision, int $actor, bool $canApprove = false): void;

    public function requestCompletion(string $key, string $reason, int $revision, int $actor): void;

    public function emergencyDisable(string $key, string $reason, int $revision): void;

    public function advanceDue(): void;
}

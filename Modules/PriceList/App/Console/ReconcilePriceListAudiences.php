<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use JsonException;
use Modules\PriceList\App\Enums\PriceListAudience;
use RuntimeException;

final class ReconcilePriceListAudiences extends Command
{
    protected $signature = 'price-lists:reconcile-audiences {tenant} {--manifest= : Reviewed tenant public-list manifest} {--apply : Persist confirmed audiences}';

    protected $description = 'Inventory unclassified price-list audiences and apply reviewed classifications for one tenant';

    public function handle(): int
    {
        $tenantId = filter_var($this->argument('tenant'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($tenantId === false || ! DB::table('tenants')->where('id', $tenantId)->exists()) {
            $this->error('Select an existing tenant ID.');

            return self::FAILURE;
        }

        try {
            $publicLists = $this->readManifest($tenantId);
            $this->audit($tenantId, $publicLists, (bool) $this->option('apply'));
        } catch (JsonException|RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /** @return array<int, int> Public list IDs keyed to their reviewed revisions. */
    private function readManifest(int $tenantId): array
    {
        $path = $this->option('manifest');
        if ($path === null) {
            return [];
        }

        if (! is_file($path) || ! is_readable($path) || ($contents = file_get_contents($path)) === false) {
            throw new RuntimeException('The audience manifest cannot be read.');
        }

        $manifest = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
        if (($manifest['tenant_id'] ?? null) !== $tenantId || ! is_array($manifest['public_lists'] ?? null)
            || ! array_is_list($manifest['public_lists'])) {
            throw new RuntimeException('The manifest must name the selected tenant and contain a public_lists array.');
        }

        $lists = [];
        foreach ($manifest['public_lists'] as $entry) {
            $id = $entry['id'] ?? null;
            $revision = $entry['revision'] ?? null;
            if (! is_int($id) || ! is_int($revision) || $id < 1 || $revision < 1 || isset($lists[$id])) {
                throw new RuntimeException('Every public_lists entry must contain a unique positive id and a positive revision.');
            }

            $lists[$id] = $revision;
        }

        return $lists;
    }

    private function audit(int $tenantId, array $publicLists, bool $apply): void
    {
        DB::transaction(function () use ($tenantId, $publicLists, $apply): void {
            if ($apply && ! DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first(['id'])) {
                throw new RuntimeException('The selected tenant no longer exists.');
            }

            $scoped = DB::table('price_lists')->where('tenant_id', $tenantId)
                ->whereNotExists(fn (Builder $version) => $version->selectRaw('1')->from('price_list_versions')
                    ->whereColumn('price_list_versions.price_list_id', 'price_lists.id'));
            $manifest = (clone $scoped)->whereIn('id', array_keys($publicLists))->orderBy('id');
            if ($apply) {
                $manifest->lockForUpdate();
            }
            $selected = $manifest->get(['id', 'revision', 'audience_type', 'user_group_id', 'legacy_user_group_id'])->keyBy('id');

            $toMarkPublic = [];
            foreach ($publicLists as $id => $revision) {
                $row = $selected->get($id);
                if ($row && $row->user_group_id === null && (int) $row->audience_type === PriceListAudience::TENANT_WIDE->value) {
                    continue;
                }
                if (! $row || $row->user_group_id !== null || $row->legacy_user_group_id !== null
                    || $row->audience_type !== null || (int) $row->revision !== $revision) {
                    throw new RuntimeException("Price list {$id} is missing, versioned, no longer unclassified, or has changed since review.");
                }

                $toMarkPublic[] = $id;
            }

            $unclassified = $scoped->whereNull('audience_type');
            $groups = (clone $unclassified)->whereExists(fn (Builder $group) => $group->selectRaw('1')->from('user_groups')
                ->whereColumn('user_groups.id', 'price_lists.user_group_id')->whereColumn('user_groups.tenant_id', 'price_lists.tenant_id'));
            $groupCount = $groups->count();
            $requiresReview = (clone $unclassified)->whereNotIn('id', $toMarkPublic)->whereNotIn('id', (clone $groups)->select('price_lists.id'))
                ->orderBy('id')->get(['id', 'revision', 'user_group_id', 'legacy_user_group_id', 'is_active', 'legacy_is_active']);

            if ($apply) {
                $updated = ['revision' => DB::raw('revision + 1'), 'updated_at' => now()];
                $groupCount = $groups->update(['audience_type' => PriceListAudience::CUSTOMER_GROUP->value, ...$updated]);
                $unclassified->whereIn('id', $toMarkPublic)->update(['audience_type' => PriceListAudience::TENANT_WIDE->value, ...$updated]);
            }

            $this->info($apply ? 'Confirmed audiences were applied.' : 'Dry run. No audiences changed.');
            $this->line("Valid customer groups: {$groupCount}; reviewed public lists: ".count($toMarkPublic).'; still require review: '.$requiresReview->count().'.');
            if ($requiresReview->isNotEmpty()) {
                $this->table(['List ID', 'Revision', 'Legacy group ID', 'Originally enabled'], $requiresReview->map(fn ($row) => [
                    $row->id, $row->revision, $row->legacy_user_group_id ?? $row->user_group_id ?? '—',
                    ($row->legacy_is_active ?? $row->is_active) ? 'yes' : 'no',
                ])->all());
            }
        }, 3);
    }
}

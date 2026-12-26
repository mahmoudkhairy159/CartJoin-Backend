<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Repositories;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Tenant\App\Models\Tenant;
use Modules\Webhook\App\Contracts\WebhookRetentionRepositoryInterface;
use Modules\Webhook\App\Enums\TenantWebhookDeliveryStatus as Status;
use Modules\Webhook\App\Models\TenantWebhookDelivery;
use Modules\Webhook\App\Support\WebhookEventCatalog;

final class WebhookRetentionRepository extends CustomBaseRepository implements WebhookRetentionRepositoryInterface
{
    public function model(): string
    {
        return TenantWebhookDelivery::class;
    }

    public function prune(int $tenantId): void
    {
        $now = now()->toImmutable();
        $responseCutoff = $now->subDays((int) config('webhook.response_retention_days', 7));
        $payloadCutoff = $now->subDays((int) config('webhook.replay_retention_days', 30));
        $metadataCutoff = $now->subDays((int) config('webhook.metadata_retention_days', 90));

        DB::table('tenant_webhooks')->where('tenant_id', $tenantId)->where('previous_secret_expires_at', '<=', $now)
            ->update(['previous_secret' => null, 'previous_secret_expires_at' => null]);
        $this->clearDiagnostics($tenantId, $responseCutoff);
        $this->pruneDeliveries($tenantId, $payloadCutoff, $metadataCutoff);

        $oldEvents = DB::table('tenant_webhook_events')->where('tenant_id', $tenantId)->where('published_at', '<=', $metadataCutoff)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('tenant_webhook_deliveries')
                ->whereColumn('tenant_id', 'tenant_webhook_events.tenant_id')->whereColumn('event_key', 'tenant_webhook_events.event_key'));
        foreach ($oldEvents->select('id')->lazyById(250) as $event) {
            (clone $oldEvents)->where('id', $event->id)->delete();
        }

        $tombstones = DB::table('tenant_webhooks')->where('tenant_id', $tenantId)->where('removed_at', '<=', $metadataCutoff)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('tenant_webhook_deliveries')
                ->whereColumn('tenant_id', 'tenant_webhooks.tenant_id')->whereColumn('tenant_webhook_id', 'tenant_webhooks.id'));
        foreach ($tombstones->select('id')->lazyById(250) as $webhook) {
            (clone $tombstones)->where('id', $webhook->id)->delete();
        }
    }

    private function clearDiagnostics(int $tenantId, DateTimeInterface $cutoff): void
    {
        $attempts = DB::table('tenant_webhook_delivery_attempts')->where('tenant_id', $tenantId)->whereNotNull('completed_at')
            ->where(fn ($query) => $query->whereNotNull('response_body')
                ->orWhere(fn ($summary) => $summary->whereNotNull('response_size')->where('completed_at', '<=', $cutoff)));
        $attempts->select('id')->chunkById(250, function ($rows) use ($tenantId, $cutoff): void {
            $batch = DB::table('tenant_webhook_delivery_attempts')->where('tenant_id', $tenantId)->whereIn('id', $rows->pluck('id'));
            (clone $batch)->whereNotNull('response_body')->update(['response_body' => null]);
            $batch->where('completed_at', '<=', $cutoff)->update(['response_size' => null]);
        });

        DB::table('tenant_webhook_deliveries')->where('tenant_id', $tenantId)->whereNotNull('response_body')
            ->select('id')->chunkById(250, fn ($rows) => DB::table('tenant_webhook_deliveries')
            ->where('tenant_id', $tenantId)->whereIn('id', $rows->pluck('id'))->update(['response_body' => null]));
        $published = DB::table('tenant_webhook_events')->where('tenant_id', $tenantId)->where('published_at', '<=', $cutoff);
        $published->select('id')->whereNull('snapshot_purged_at')->chunkById(250, fn ($rows) => DB::table('tenant_webhook_events')
            ->where('tenant_id', $tenantId)->whereIn('id', $rows->pluck('id'))->update(['snapshot' => encrypt('[]', false), 'snapshot_purged_at' => now()]));
    }

    private function pruneDeliveries(int $tenantId, DateTimeInterface $payloadCutoff, DateTimeInterface $metadataCutoff): void
    {
        $deliveries = $this->model->newQuery()->where('tenant_id', $tenantId);
        $candidates = (clone $deliveries)->where(function (Builder $query) use ($payloadCutoff, $metadataCutoff): void {
            $query->where(fn (Builder $old) => $old->where('created_at', '<=', $payloadCutoff)->whereNotNull('payload_body')
                ->where('payload_body', '!=', ''))
                ->orWhere('created_at', '<=', $metadataCutoff)
                ->orWhere(fn (Builder $retired) => $retired->where('event_type', WebhookEventCatalog::REVIEW_PUBLISHED)
                    ->where('schema_version', '<', WebhookEventCatalog::REVIEW_PUBLICATION_VERSION)->whereNull('payload_purged_at'));
        });
        foreach ($candidates->select('id')->lazyById(250) as $candidate) {
            DB::transaction(function () use ($deliveries, $candidate, $payloadCutoff, $metadataCutoff): void {
                $delivery = (clone $deliveries)->lockForUpdate()->find($candidate->id);
                if ($delivery === null || $delivery->attempts()->whereNull('completed_at')->exists()) {
                    return;
                }

                $retired = $delivery->isRetiredReviewPublication();
                if (! $retired && ($delivery->next_retry_at !== null || $delivery->status === Status::PENDING)) {
                    return;
                }
                $requests = DB::table('tenant_webhook_replay_requests')->where('tenant_id', $delivery->tenant_id)
                    ->where('tenant_webhook_delivery_id', $delivery->id);
                if ($retired || $delivery->created_at->lte($payloadCutoff)) {
                    (clone $requests)->where('status', Status::PENDING->value)->update([
                        'status' => Status::CANCELLED->value, 'next_dispatch_at' => null, 'error' => 'Replay window expired.',
                    ]);
                }
                if ($delivery->created_at->lte($metadataCutoff)) {
                    $delivery->attempts()->where('tenant_id', $delivery->tenant_id)->delete();
                    $requests->delete();
                    $delivery->delete();

                    return;
                }

                if ($delivery->payload_purged_at === null) {
                    $fields = ['payload' => null, 'payload_body' => '', 'payload_purged_at' => now()];
                    if ($retired && in_array($delivery->status, [Status::PENDING, Status::FAILED], true)) {
                        $fields += ['status' => Status::CANCELLED, 'next_retry_at' => null, 'cancellation_reason' => 'review_publication_superseded'];
                    }
                    $delivery->update($fields);
                }
            });
        }
    }

    /** Include suspended tenants so a status change cannot prevent expiration. */
    public function tenantIds(): iterable
    {
        foreach (Tenant::withoutActiveScope()->select('id')->lazyById(100) as $tenant) {
            yield (int) $tenant->id;
        }
    }
}

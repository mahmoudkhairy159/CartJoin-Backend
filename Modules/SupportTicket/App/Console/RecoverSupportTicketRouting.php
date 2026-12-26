<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Console;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Surface;
use App\Exceptions\Tenancy\TenantNotResolvable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\SupportTicket\App\Contracts\SupportTicketRepositoryInterface;
use Modules\SupportTicket\App\Models\SupportTicket;
use Modules\SupportTicket\App\Services\SupportTicketRouting;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class RecoverSupportTicketRouting extends Command
{
    protected $signature = 'support-tickets:recover-routing {--apply : Route cases with a verified matching order}';

    protected $description = 'Identify unrouted support tickets with authoritative order evidence';

    public function handle(SupportTicketRouting $routing, TenantContextInterface $context, SupportTicketRepositoryInterface $repository): int
    {
        $apply = (bool) $this->option('apply');
        $eligible = $pending = $routed = 0;
        $repository->unrouted()->chunkById(200, function ($tickets) use ($apply, $routing, $repository, $context, &$eligible, &$pending, &$routed): void {
            foreach ($tickets as $ticket) {
                try {
                    $result = DB::transaction(function () use ($ticket, $apply, $routing, $repository, $context): string {
                        $current = $repository->unrouted()->lockForUpdate()->find($ticket->id);
                        if ($current === null) {
                            return 'handled';
                        }
                        $evidence = $routing->orderEvidence($current);
                        if ($evidence === null) {
                            return 'pending';
                        }
                        $context->resolve($evidence['tenant_id'], Surface::TENANT_ADMIN);
                        if ($apply) {
                            $routing->route($current, $evidence['tenant_id'], null, 'verified_legacy_order', $evidence['order_id']);
                        }

                        return 'eligible';
                    });
                } catch (TenantNotResolvable|HttpException $exception) {
                    $result = 'pending';
                }

                if ($result === 'eligible') {
                    $eligible++;
                    $routed += (int) $apply;
                } elseif ($result === 'pending') {
                    $pending++;
                }
            }
        });

        $this->info("Eligible: {$eligible} | Routed: {$routed} | Manual review: {$pending}");

        return self::SUCCESS;
    }
}

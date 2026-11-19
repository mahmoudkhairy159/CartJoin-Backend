<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Controllers;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Http\Response;
use Modules\Order\App\Contracts\OrderServiceInterface;

final readonly class OrderConfirmationController
{
    public function __construct(private OrderServiceInterface $orders, private TenantContextInterface $tenant) {}

    public function admin(int $id): Response
    {
        return $this->document($id, null);
    }

    public function tenant(int $id): Response
    {
        $tenantId = $this->tenant->id();
        abort_if($tenantId === null, 404);

        return $this->document($id, $tenantId);
    }

    private function document(int $id, ?int $tenantId): Response
    {
        return response()->view('order::documents.confirmation', [
            'order' => $this->orders->findForConfirmation($id, $tenantId),
            'locale' => app()->getLocale(),
            'asOf' => now('UTC')->format('Y-m-d H:i').' UTC',
        ], 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="order-'.$id.'-confirmation.html"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

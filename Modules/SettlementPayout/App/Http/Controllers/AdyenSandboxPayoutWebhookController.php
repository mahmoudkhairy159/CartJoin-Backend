<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\SettlementPayout\App\Contracts\AdyenPayoutSandboxServiceInterface;

final readonly class AdyenSandboxPayoutWebhookController
{
    public function __invoke(Request $request, AdyenPayoutSandboxServiceInterface $service): Response
    {
        $service->receive($request->getContent(), (string) $request->header('Protocol'), (string) $request->header('HmacSignature'));

        return response()->noContent();
    }
}

<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Modules\Notification\App\Contracts\NotificationMarketingServiceInterface;

final class MarketingUnsubscribeController extends Controller
{
    public function show(Request $request): View
    {
        return view('notification::marketing.unsubscribe', ['action' => $request->fullUrl(), 'complete' => false, 'locale' => $this->locale($request)]);
    }

    public function store(Request $request, NotificationMarketingServiceInterface $marketing, int $tenant, int $recipient, string $fingerprint): View
    {
        $marketing->unsubscribe($tenant, $recipient, $fingerprint);

        return view('notification::marketing.unsubscribe', ['action' => $request->fullUrl(), 'complete' => true, 'locale' => $this->locale($request)]);
    }

    private function locale(Request $request): string
    {
        return $request->query('lang') === 'ar' ? 'ar' : 'en';
    }
}

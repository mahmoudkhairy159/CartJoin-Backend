<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Controllers;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\Search\App\Contracts\SearchClickServiceInterface;
use Modules\Search\App\Http\Requests\User\Search\RecordSearchClickRequest;
use Modules\Storefront\App\Contracts\BannerMeasurementInterface;
use Modules\Storefront\App\Contracts\ShoppingFunnelRecorderInterface;
use Modules\Storefront\App\Contracts\ShoppingMeasurementRequestContextInterface;
use Modules\Storefront\App\Contracts\ShoppingMeasurementServiceInterface;
use Modules\Storefront\App\Http\Requests\Measurement\AdmitShoppingJourneyRequest;
use Modules\Storefront\App\Http\Requests\Measurement\RecordBannerEventRequest;
use Modules\Storefront\App\Http\Requests\Measurement\RecordProductViewRequest;
use Modules\Storefront\App\Http\Requests\Measurement\UpdateMeasurementPolicyRequest;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ShoppingMeasurementController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly ShoppingMeasurementServiceInterface $measurement, private readonly TenantContextInterface $tenant) {}

    private function tenantId(): int
    {
        $id = $this->tenant->id();
        abort_if($id === null, 404);

        return $id;
    }

    private function output(array $data, int $status = 200)
    {
        $response = $status < 400 ? $this->successResponse($data, statusCode: $status) : $this->errorResponse([], statusCode: $status);
        if ($status >= 400) {
            $response->setData($response->getData(true) + ['data' => $data]);
        }

        return $response->header('Cache-Control', 'private, no-store');
    }

    public function searchClick(RecordSearchClickRequest $request, SearchClickServiceInterface $clicks)
    {
        $journey = app(ShoppingMeasurementRequestContextInterface::class)->forRequest($request);
        abort_if($journey === null, 404);

        return $this->output(['recorded' => $clicks->record(
            $journey->tenantId,
            $journey->journeyId,
            $request->validated('proof'),
            (int) $request->validated('product_id'),
        )]);
    }

    public function policy()
    {
        return $this->output($this->measurement->policy($this->tenantId()));
    }

    public function updatePolicy(UpdateMeasurementPolicyRequest $request)
    {
        try {
            return $this->output($this->measurement->updatePolicy($this->tenantId(), (bool) $request->validated('enabled'), (int) $request->validated('expected_version')));
        } catch (HttpException $e) {
            if ($e->getStatusCode() !== 409) {
                throw $e;
            }

            return $this->output(['code' => 'measurement_policy_changed', 'policy' => $this->measurement->policy($this->tenantId())], 409);
        }
    }

    public function admit(AdmitShoppingJourneyRequest $request)
    {
        $data = $this->measurement->admit($this->tenantId(), (int) $request->validated('notice_version'), $request);
        if (isset($data['error'])) {
            return $this->output(['code' => $data['error'], 'policy' => $data['policy']], 409);
        }
        $status = $data['reused'] ? 200 : 201;
        unset($data['reused']);

        return $this->output($data, $status);
    }

    public function current(Request $request)
    {
        return $this->output($this->measurement->current($this->tenantId(), $request));
    }

    public function withdraw(Request $request)
    {
        return $this->output($this->measurement->withdraw($this->tenantId(), $request));
    }

    public function productView(RecordProductViewRequest $request, int $product, ShoppingMeasurementRequestContextInterface $context, ShoppingFunnelRecorderInterface $recorder)
    {
        $journey = $context->forRequest($request);
        $data = $journey ? $recorder->productViewed($journey, $product, (string) $request->validated('event_id')) : ['recorded' => false, 'duplicate' => false];

        return $this->eventResponse($data);
    }

    public function bannerEvent(RecordBannerEventRequest $request, int $banner, ShoppingMeasurementRequestContextInterface $context, BannerMeasurementInterface $recorder)
    {
        $journey = $context->forRequest($request);
        $placement = BannerPlacement::fromKey($request->validated('placement'));
        $data = $journey && $placement
            ? $recorder->record($journey, $banner, $placement, $request->validated('view_id'), $request->validated('event') === 'click')
            : ['recorded' => false, 'duplicate' => false];

        return $this->eventResponse($data);
    }

    private function eventResponse(array $data)
    {
        if (isset($data['error'])) {
            $data['code'] = $data['error'];
            unset($data['error']);

            return $this->output($data, 409);
        }

        return $this->output($data, 202);
    }
}

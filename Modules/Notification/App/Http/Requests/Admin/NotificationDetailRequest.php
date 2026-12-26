<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Requests\Admin;

use App\Traits\ApiResponseTrait;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Notification\App\Contracts\NotificationServiceInterface;

final class NotificationDetailRequest extends BaseFormRequest
{
    use ApiResponseTrait;

    public function validationData(): array
    {
        if ($this->routeIs('admin-api.notifications.resend')) {
            return $this->only('locale');
        }

        $flag = $this->query('include_data');

        return ['include_data' => is_string($flag)
            ? filter_var($flag, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $flag
            : $flag];
    }

    public function rules(): array
    {
        return $this->routeIs('admin-api.notifications.resend')
            ? ['locale' => ['nullable', 'string', 'in:en,ar']]
            : ['include_data' => ['nullable', 'boolean']];
    }

    protected function failedValidation(Validator $validator): void
    {
        // Keep missing and private notices indistinguishable, even on malformed requests.
        if (! app(NotificationServiceInterface::class)->getNotification((int) $this->route('id'))) {
            throw new HttpResponseException($this->errorResponse([], __('notification::app.notifications.not-found'), 404));
        }

        parent::failedValidation($validator);
    }
}

<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Requests\Webhook;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class BostaWebhookRequest extends BaseFormRequest
{
    private const RETURN_STATES = [41, 46, 47, 48, 49, 100, 101, 102, 103, 104, 105];

    public function secret(): string
    {
        return (string) $this->header('X-CartJoin-Bosta-Authorization');
    }

    public function authorize(): bool
    {
        // The selected carrier service verifies the actual secret against its binding.
        $length = strlen($this->secret());
        abort_unless($length >= 32 && $length <= 256, 401);

        return true;
    }

    public function rules(): array
    {
        $state = ['bail', 'required', 'integer', 'between:1,1024'];
        if ($this->input('type') === 'RTO') {
            $state[] = Rule::in(self::RETURN_STATES);
        } elseif ($this->input('type') === 'CUSTOMER_RETURN_PICKUP') {
            $state[] = Rule::in([10, 20, 22, 23, 24, 30, ...self::RETURN_STATES]);
        }

        return [
            'businessReference' => ['required', 'uuid'],
            '_id' => ['required', 'string', 'max:90'],
            'trackingNumber' => ['required', 'regex:/^[A-Za-z0-9_-]{1,90}$/D'],
            'state' => $state,
            'timeStamp' => ['required', 'integer', 'between:946684800000,4102444800000'],
            'type' => ['required', 'in:SEND,RTO,CUSTOMER_RETURN_PICKUP'],
            'exceptionCode' => ['sometimes', 'nullable', 'integer', 'between:0,65535'],
            'numberOfAttempts' => ['sometimes', 'nullable', 'integer', 'between:0,65535'],
            'cod' => ['sometimes', 'nullable', 'regex:/^\d{1,5}(\.\d{1,2})?$/D'],
        ];
    }
}

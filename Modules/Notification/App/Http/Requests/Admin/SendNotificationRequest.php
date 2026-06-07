<?php

namespace Modules\Notification\App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Notification\App\Enums\NotificationType;
use Modules\Notification\App\Enums\NotificationUserType;

class SendNotificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_ids' => 'nullable|array',
            'user_ids.*' => 'required|integer',
            'user_type' => 'required|integer|in:'.implode(',', NotificationUserType::getValues()),
            'title' => 'nullable|string|max:255',
            'message' => 'nullable|string',
            'channels' => 'nullable|array|min:1',
            'channels.*' => 'in:database,email,sms,fcm',
            'type' => [
                'sometimes',
                'string',
                Rule::enum(NotificationType::class),
            ],
            'data' => 'sometimes|array',
            'translations' => 'nullable|array',
            'translations.*' => 'required|array',
            'translations.*.title' => 'required|string|max:255',
            'translations.*.message' => 'required|string',
        ];
    }

    protected function prepareForValidation(): void
    {
        // Convert single user_id to array if provided (for backward compatibility)
        if ($this->has('user_id') && ! $this->has('user_ids')) {
            $this->merge(['user_ids' => [$this->input('user_id')]]);
        }

        // Ensure user_ids is null if empty array
        if ($this->has('user_ids') && is_array($this->input('user_ids')) && empty($this->input('user_ids'))) {
            $this->merge(['user_ids' => null]);
        }

        // Normalize: accept translations inside data.translations and promote to top-level for validation
        $dataTranslations = $this->input('data.translations');
        if (is_array($dataTranslations) && ! empty($dataTranslations) && empty($this->input('translations'))) {
            $this->merge(['translations' => $dataTranslations]);
        }
    }
}

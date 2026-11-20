<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Requests\Tenant\CmsPage;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\Carbon;
use Modules\Cms\App\Support\CmsEditorialTimezone;

class ScheduleCmsPageRequest extends CmsPageRevisionRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'scheduled_at' => ['required_without:scheduled_local', 'prohibits:scheduled_local', 'date_format:Y-m-d\TH:i:sP,Y-m-d\TH:i:s.vP,Y-m-d\TH:i:s.uP,Y-m-d\TH:i:s\Z,Y-m-d\TH:i:s.v\Z,Y-m-d\TH:i:s.u\Z', 'after:now'],
            'scheduled_local' => ['required_without:scheduled_at', 'date_format:Y-m-d\TH:i'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->filled('scheduled_local')) {
                return;
            }

            $instant = $this->localTime();
            if ($instant === null || ! $instant->isFuture()) {
                $validator->errors()->add('scheduled_local', __('cms::app.publication.schedule-local'));
            }
        });
    }

    public function publicationTime(): Carbon
    {
        return $this->filled('scheduled_at') ? Carbon::parse($this->validated('scheduled_at')) : $this->localTime();
    }

    private function localTime(): ?Carbon
    {
        $tenantId = app(TenantContextInterface::class)->id();

        return $tenantId === null ? null : app(CmsEditorialTimezone::class)->instant($tenantId, $this->string('scheduled_local')->toString());
    }
}

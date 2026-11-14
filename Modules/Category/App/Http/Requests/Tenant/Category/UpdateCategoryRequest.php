<?php

declare(strict_types=1);

namespace Modules\Category\App\Http\Requests\Tenant\Category;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Category\App\Models\Category;

class UpdateCategoryRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        $tenantId = $this->resolvedTenantId();
        $categoryId = (int) $this->route('category');

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = ['required', 'string', 'max:255'];
            $rules[$locale.'.slug'] = ['sometimes', 'required', 'string', 'max:255'];
            $rules[$locale.'.meta_title'] = ['nullable', 'string', 'max:255'];
            $rules[$locale.'.meta_description'] = ['nullable', 'string'];
            $rules[$locale.'.description'] = ['nullable', 'string'];
        }

        $rules['parent_id'] = [
            'nullable',
            'integer',
            Rule::exists('categories', 'id')
                ->where('tenant_id', $tenantId)
                ->whereNot('id', $categoryId),
        ];
        $rules['image'] = ['nullable', 'image'];
        $rules['icon'] = ['nullable', 'image'];
        $rules['sort_order'] = ['nullable', 'integer', 'min:1'];
        $rules['is_active'] = ['required', 'in:0,1'];

        return $rules;
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $tenantId = $this->resolvedTenantId();
            $categoryId = (int) $this->route('category');
            $locales = core()->getSupportedLanguagesKeys();

            $this->rejectParentCycle($validator, $categoryId);

            foreach ($locales as $locale) {
                $slug = $this->input("$locale.slug");

                if ($slug === null) {
                    continue;
                }

                $exists = Category::where('tenant_id', $tenantId)
                    ->where('id', '!=', $categoryId)
                    ->whereHas('translations', function ($q) use ($locale, $slug) {
                        $q->where('locale', $locale)->where('slug', $slug);
                    })
                    ->exists();

                if ($exists) {
                    $validator->errors()->add("$locale.slug", __('category::app.categories.slug-already-taken'));
                }
            }
        });
    }

    /**
     * `whereNot('id', ...)` on parent_id only blocks direct self-parenting —
     * moving a category under one of its own DESCENDANTS (A → B → A) would
     * still form a cycle. Walk the proposed parent chain up to the root; if
     * it reaches the category being moved, reject.
     */
    private function rejectParentCycle($validator, int $categoryId): void
    {
        $parentId = $this->input('parent_id');

        if ($parentId === null || (int) $parentId === 0 || (int) $parentId === $categoryId) {
            return;
        }

        $cursor = (int) $parentId;
        $maxDepth = 20; // deeper chains are impossible: the depth limit is 6

        while ($cursor > 0 && $maxDepth-- > 0) {
            if ($cursor === $categoryId) {
                $validator->errors()->add(
                    'parent_id',
                    __('category::app.categories.parent-creates-cycle')
                );

                return;
            }

            $cursor = (int) (Category::query()->where('id', $cursor)->value('parent_id') ?? 0);
        }
    }

    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }
}

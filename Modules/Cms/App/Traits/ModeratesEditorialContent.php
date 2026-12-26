<?php

declare(strict_types=1);

namespace Modules\Cms\App\Traits;

use Exception;
use Illuminate\Http\JsonResponse;
use Modules\Cms\App\Contracts\ContentBlockServiceInterface;
use Modules\Cms\App\Contracts\NavigationMenuServiceInterface;
use Modules\Cms\App\Http\Requests\Admin\EditorialModerationRequest;

trait ModeratesEditorialContent
{
    use HandlesEditorialWrites;

    abstract protected function getService(): ContentBlockServiceInterface|NavigationMenuServiceInterface;

    abstract protected function moderatedMessage(): string;

    public function moderate(EditorialModerationRequest $request, int $id): JsonResponse
    {
        return $this->editorialResponse(
            fn () => $this->getService()->moderate($id, $request->reason()),
            $this->moderatedMessage(),
        );
    }

    public function release(EditorialModerationRequest $request, int $id): JsonResponse
    {
        return $this->editorialResponse(
            fn () => $this->getService()->release($id, $request->reason()),
            __('cms::app.publication.moderation-released'),
        );
    }

    public function revisions(int $id): JsonResponse
    {
        try {
            return $this->successResponse($this->getService()->revisions($id));
        } catch (Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}

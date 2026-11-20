<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Services;

use App\Support\ApiPagination;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\SupportTicket\App\Contracts\SupportTicketServiceInterface;
use Modules\SupportTicket\App\Enums\SupportTicketPriority;
use Modules\SupportTicket\App\Enums\SupportTicketStatus;
use Modules\SupportTicket\App\Exports\SupportTicketReportExport;
use Modules\SupportTicket\App\Repositories\SupportTicketRepository;
use Modules\User\App\Models\User;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SupportTicketService extends BaseService implements SupportTicketServiceInterface
{
    public function __construct(
        protected SupportTicketRepository $supportTicketRepository
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->supportTicketRepository;
    }

    /**
     * Create a new support ticket.
     * When called from the user surface, inject the authenticated user as creator
     * and default the status/priority.
     */
    public function createOne(array $data): Model
    {
        $data['status'] = $data['status'] ?? SupportTicketStatus::SUBMITTED;
        $data['priority'] = $data['priority'] ?? SupportTicketPriority::NORMAL;

        if (! isset($data['creator_type']) && ! isset($data['creator_id'])) {
            $user = Auth::guard('user-api')->user();
            if ($user) {
                $data['creator_type'] = User::class;
                $data['creator_id'] = $user->id;
            }
        }

        return parent::createOne($data);
    }

    /**
     * Update a support ticket. When a response or status is supplied, stamp the
     * reviewer and reviewed_at timestamp.
     */
    public function updateOne(array $data, int $id): bool
    {
        if (isset($data['response']) || isset($data['status'])) {
            $data['reviewed_by'] = $data['reviewed_by']
                ?? Auth::guard('admin-api')->id()
                ?? Auth::guard('tenant-api')->id();
            $data['reviewed_at'] = $data['reviewed_at'] ?? now();
        }

        return parent::updateOne($data, $id);
    }

    public function getByCreator(
        string $creatorType,
        int $creatorId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15,
        array $withCount = []
    ): LengthAwarePaginator {
        $filters['creatorType'] = $creatorType;
        $filters['creatorId'] = $creatorId;

        return $this->supportTicketRepository
            ->getAll($filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate(ApiPagination::limit($perPage));
    }

    public function export(array $filters = [], int $chunkSize = 1000): BinaryFileResponse|array
    {
        try {
            $count = $this->supportTicketRepository->countForExport($filters);

            if ($count === 0) {
                return [
                    'success' => false,
                    'message' => __('supportticket::app.export.no_support_tickets_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $export = new SupportTicketReportExport($filters, $chunkSize);
            $fileName = 'support_tickets_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            return Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('supportticket::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }
}

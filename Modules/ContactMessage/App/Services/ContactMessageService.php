<?php

declare(strict_types=1);

namespace Modules\ContactMessage\App\Services;

use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\ContactMessage\App\Contracts\ContactMessageServiceInterface;
use Modules\ContactMessage\App\Enums\ContactMessageStatus;
use Modules\ContactMessage\App\Exports\ContactMessageReportExport;
use Modules\ContactMessage\App\Repositories\ContactMessageRepository;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ContactMessageService extends BaseService implements ContactMessageServiceInterface
{
    public function __construct(
        protected ContactMessageRepository $contactMessageRepository
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->contactMessageRepository;
    }

    /**
     * Create a new contact message.
     * Injects the authenticated user, request IP, and the default NEW status.
     */
    public function createOne(array $data): Model
    {
        $user = Auth::guard('user-api')->user();

        unset($data['tenant_id']);
        $data['status'] = ContactMessageStatus::NEW;
        $data['user_id'] = $data['user_id'] ?? $user?->id;

        $tenantId = $user?->tenant_id;
        if ($tenantId === null) {
            throw new Exception(__('basemodule::app.unauthenticated'));
        }

        $data['tenant_id'] = $tenantId;
        $data['ip_address'] = $data['ip_address'] ?? request()->ip();

        return parent::createOne($data);
    }

    /**
     * Update the status (and optional feedback) of a contact message,
     * stamping the authenticated admin/tenant as `updated_by`.
     */
    public function updateStatus(int $id, array $data): Model
    {
        $record = $this->contactMessageRepository->getOneById($id);

        if (! $record) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        $updater = Auth::guard('admin-api')->id()
            ?? Auth::guard('tenant-api')->id();

        if ($updater === null) {
            throw new Exception(__('basemodule::app.unauthenticated'));
        }

        $payload = array_merge([
            'updated_by' => $updater,
        ], $data);

        $record->update($payload);

        return $record->fresh();
    }

    public function export(array $filters = [], int $chunkSize = 1000): BinaryFileResponse|array
    {
        try {
            $count = $this->contactMessageRepository->countForExport($filters);

            if ($count === 0) {
                return [
                    'success' => false,
                    'message' => __('contactmessage::app.export.no_contact_messages_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $export = new ContactMessageReportExport($filters, $chunkSize);
            $fileName = 'contact_messages_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';

            return Excel::download($export, $fileName, \Maatwebsite\Excel\Excel::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('contactmessage::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }
}

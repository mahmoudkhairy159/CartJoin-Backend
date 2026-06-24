<?php

namespace Modules\Core\App\Http\Controllers\Admin\Reports;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Core\App\Exports\ContactMessageReportExport;
use Modules\Core\App\Repositories\ContactMessageRepository;
use Modules\Core\App\resources\Admin\Reports\ContactMessageReportCollection;

class ContactMessageReportController extends Controller
{
    use ApiResponseTrait;


    protected $contactMessageRepository;

    protected $_config;
    protected $guard;

    public function __construct(ContactMessageRepository $contactMessageRepository)
    {


        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->contactMessageRepository = $contactMessageRepository;
        // permissions
        $this->middleware('auth:' . $this->guard);

        $this->middleware(['permission:reports.contact-messages.show'])->only(['index', 'show']);
        $this->middleware(['permission:reports.contact-messages.export'])->only(['export']);
    }

    public function index()
    {
        try {
            $data = $this->contactMessageRepository
                ->filter(request()->all())
                ->orderBy('id', 'desc')->paginate(request()->limit ?? 15);
            return $this->successResponse(new ContactMessageReportCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage(), $e->getCode()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }


    public function export()
    {
        ob_end_clean();
        ob_start();
        return Excel::download(new ContactMessageReportExport(),  Carbon::now() . '-contact-messages-report.xlsx');
    }
}

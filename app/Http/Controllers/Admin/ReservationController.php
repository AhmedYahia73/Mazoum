<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;
use App\Http\Requests\Reservation as modelRequest;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use App\Models\Country;
use App\Models\Orders;
use App\Models\Reservation as Model;
use App\Models\Setting;
use App\Models\User;
use App\Services\ReservationService;

class ReservationController extends Controller
{
    private $view = 'admin.reservation.';
    private $redirect = 'admin/reservation';
    private $reservationService;

    public function __construct(ReservationService $reservationService)
    {
        $this->reservationService = $reservationService;

        $this->middleware(function ($request, $next) {
            $user = Auth::user();

            if ($user && $user->role === 'admin') {
                return $next($request);
            }

            $allowedEmployeeActions = ['index', 'report', 'lists', 'user_orders', 'create', 'store', 'show', 'edit', 'update'];
            $action = optional($request->route())->getActionMethod();

            if ($user && $user->role === 'employee' && $user->negotation_status && in_array($action, $allowedEmployeeActions, true)) {
                return $next($request);
            }

            return response()->json([
                'status'  => false,
                'message' => 'Unauthorized',
            ], 403);
        });
    }

    public function get_lang()
    {
        $lang = session()->get('admin_lang');

        if ($lang == 'en' && $lang != null) {
            return $lang;
        } else {
            return 'ar';
        }
    }

    // send_reservation_to_paid
    public function send_reservation_to_paid(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'mobile'         => 'required|numeric',
            'message'        => 'required',
            'reservation_id' => 'required|exists:reservation,id',
        ]);
        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 400);
        }
        $setting = Setting::first();

        $reservation_id = $request->reservation_id;

        $item = Model::where('id', $reservation_id)->firstOrFail();

        try {
            $mobile = $request->mobile;
            $to = str_replace("+", "", $mobile);

            $template_name = 'car_msg6';
            $message = $request->message;

            $token = $setting->access_token;
            $sender_id = $setting->sender_id;

            $url = 'https://api.karzoun.app/CloudApi.php?token=' . $token . '&sender_id=' . $sender_id . '&phone=' . $to . '&template=' . $template_name . '&param_1=' . $message;

            $response = SendNewTemplateCodeV1($url);

            if ($response != null && $response->getStatusCode() == 200) {
                return response()->json([
                    'success' => 'تم الأرسال بنجاح',
                ]);
            } else {
                return response()->json([
                    'errors' => 'فشل الارسال',
                ]);
            }
        } catch (\Exception $e) {
            dd($e->getMessage(), $e->getLine());
        }
    }

    // send_reservation_info_to_user
    public function send_reservation_info_to_user(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'reservation_id' => 'required|exists:reservation,id',
        ]);
        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 400);
        }
        $setting = Setting::first();

        $reservation_id = $request->reservation_id;

        $item = Model::where('id', $reservation_id)->firstOrFail();

        try {
            $mobile = $item->mobile;
            $to = str_replace("+", "", $mobile);

            $template_name = 'reservation';

            $token = $setting->access_token;
            $sender_id = $setting->sender_id;

            $str = '&param_1=' . $item->event_name
                . '&param_2=' . $item->event_date
                . '&param_3=' . $item->event_address
                . '&param_4=' . $item->package_price
                . '&param_5=' . $item->events_count;

            $url = 'https://api.karzoun.app/CloudApi.php?token=' . $token . '&sender_id=' . $sender_id . '&phone=' . $to . '&template=' . $template_name . $str;

            $response = SendNewTemplateCodeV1($url);

            if ($response != null && $response->getStatusCode() == 200) {
                return response()->json([
                    'success' => 'تم الأرسال بنجاح',
                ]);
            } else {
                return response()->json([
                    'errors' => 'فشل الارسال',
                ]);
            }
        } catch (\Exception $e) {
            dd($e->getMessage(), $e->getLine());
        }
    }

    public function index(Request $request)
    {
        $lang = $this->get_lang();

        if ($lang == null) {
            app()->setLocale('ar');
            session()->put('admin_lang', 'ar');
        }

        $query = Model::with(['country:id,name', 'user:id,name,mobile']);

        // Search
        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {
                $q->where('employee_name', 'like', "%$search%")
                    ->orWhere('office_name', 'like', "%$search%")
                    ->orWhere('event_name', 'like', "%$search%")
                    ->orWhere('event_address', 'like', "%$search%")
                    ->orWhere('mobile', 'like', "%$search%");
            });
        }

        // Filter by country_id
        if ($request->filled('country_id')) {
            $query->where('country_id', $request->country_id);
        }

        // Filter by date from & to
        $dateFrom = $request->input('date_from') ?? $request->input('from_date') ?? $request->input('from');
        $dateTo = $request->input('date_to') ?? $request->input('to_date') ?? $request->input('to');

        if (!empty($dateFrom)) {
            $query->whereDate('event_date', '>=', $dateFrom);
        }

        if (!empty($dateTo)) {
            $query->whereDate('event_date', '<=', $dateTo);
        }

        // Pagination
        $Item = $query->orderByDesc('id')->paginate(15);

        return response()->json([
            'Item' => $Item,
        ]);
    }

    /**
     * Aggregated reservation financial & employee salary report.
     */
    public function report(Request $request)
    {
        $summary = $this->reservationService->getReportSummary($request);

        return response()->json($summary);
    }

    /**
     * List countries (id, name) and paginated users (id, name, mobile) where user_type = user.
     */
    public function lists(Request $request)
    {
        $countries = Country::get(['id', 'name']);

        $usersQuery = User::where('user_type', 'user')
            ->select(['id', 'name', 'mobile']);

        if ($request->filled('search')) {
            $search = $request->search;
            $usersQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%$search%")
                    ->orWhere('mobile', 'like', "%$search%");
            });
        }

        $users = $usersQuery->orderByDesc('id')->paginate(15);
        $users->getCollection()->transform(function ($user) {
            return [
                'id'     => $user->id,
                'name'   => $user->name,
                'mobile' => $user->mobile,
            ];
        });

        return response()->json([
            'countries' => $countries,
            'users'     => $users,
        ]);
    }

    /**
     * Get orders for a specific user_id.
     */
    public function user_orders(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'validation error',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $orders = Orders::where('user_id', $request->user_id)
            ->orderByDesc('id')
            ->get(['id', 'created_at', 'total', 'operation_date', 'type'])
            ->map(function ($order) {
                return [
                    'id'             => $order->id,
                    'order_date'     => $order->created_at,
                    'total'          => $order->total,
                    'operation_date' => $order->operation_date,
                    'type'           => $order->type,
                ];
            });

        return response()->json([
            'orders' => $orders,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        return view($this->view . 'create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \App\Http\Requests\Reservation  $request
     * @return \Illuminate\Http\Response
     */
    public function store(modelRequest $request)
    {
        $payload = $this->reservationService->buildReservationPayload($request);
        $Item = Model::create($payload);
        $Item->load(['country:id,name', 'user:id,name,mobile']);

        return response()->json([
            'success' => 'تم تخزين البيانات بنجاح',
            'Item'    => $Item,
        ]);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $Item = Model::with(['country:id,name', 'user:id,name,mobile'])->findOrFail($id);

        return response()->json([
            'Item' => $Item,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $Item = Model::with(['country:id,name', 'user:id,name,mobile'])->findOrFail($id);

        return response()->json([
            'Item' => $Item,
        ]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \App\Http\Requests\Reservation  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(modelRequest $request, $id)
    {
        $Item = Model::findOrFail($id);
        $payload = $this->reservationService->buildReservationPayload($request);
        $Item->update($payload);
        $Item->load(['country:id,name', 'user:id,name,mobile']);

        return response()->json([
            'success' => 'تم تحديث البيانات بنجاح',
            'Item'    => $Item,
        ]);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $Item = Model::findOrFail($id);
        $Item->delete();

        return response()->json([
            'success' => 'تم حذف البيانات بنجاح',
        ]);
    }

    public function multi_delete(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'items'   => 'required|array',
            'items.*' => 'required|exists:reservation,id',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 400);
        }
        Model::whereIn('id', $request->items)->delete();

        return response()->json(['success' => 'تم حذف البيانات بنجاح']);
    }
}

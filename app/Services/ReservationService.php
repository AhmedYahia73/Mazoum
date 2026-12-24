<?php

namespace App\Services;

use App\Models\Events;
use App\Models\Orders;
use App\Models\Reservation;
use Illuminate\Http\Request;

class ReservationService
{
    private $attendanceSalaryService;

    public function __construct(AttendanceSalaryService $attendanceSalaryService)
    {
        $this->attendanceSalaryService = $attendanceSalaryService;
    }
    /**
     * Find the closest event to the given order for the same user.
     * Prefers events created before the order (orders.created_at > events.created_at).
     * Falls back to the closest event regardless of direction if none exist before the order.
     */
    public function findClosestEventForOrder(Orders $order): ?Events
    {
        if (!$order->user_id) {
            return null;
        }

        $event = null;

        if ($order->created_at) {
            $event = Events::with(['event_users', 'scan_employee'])
                ->where('user_id', $order->user_id)
                ->where('created_at', '<', $order->created_at)
                ->orderBy('created_at', 'desc')
                ->first();
        }

        if (!$event) {
            $fallbackQuery = Events::with(['event_users', 'scan_employee'])
                ->where('user_id', $order->user_id);

            if ($order->created_at) {
                $fallbackQuery->orderByRaw(
                    'ABS(TIMESTAMPDIFF(SECOND, created_at, ?)) ASC',
                    [$order->created_at]
                );
            } else {
                $fallbackQuery->orderBy('created_at', 'desc');
            }

            $event = $fallbackQuery->first();
        }

        return $event;
    }

    /**
     * Build the reservation payload from the request and its linked order & closest event.
     */
    public function buildReservationPayload(Request $request): array
    {
        $order = Orders::with('user')->findOrFail($request->order_id);
        $event = $this->findClosestEventForOrder($order);

        $scanEmployee = optional($event)->scan_employee;
        $officeName = $request->filled('office_name') ? $request->office_name : null;

        return [
            'order_id'       => $order->id,
            'user_id'        => $order->user_id,
            'package_price'  => $order->total,
            'mobile'         => optional($order->user)->mobile,
            'event_name'     => optional($event)->title,
            'event_date'     => optional($event)->date,
            'event_address'  => optional($event)->address,
            'events_count'   => $event ? $event->event_users->sum('users_count') : 0,
            'gender'         => optional($scanEmployee)->employee_gender,
            'employee_name'  => optional($scanEmployee)->employee_name ?? optional($scanEmployee)->name,
            'office_name'    => $officeName,
            'employee_price' => $request->employee_price,
            'office_rate'    => $officeName !== null ? $request->office_rate : null,
            'country_id'     => optional($event)->country_id,
        ];
    }

    /**
     * Calculate aggregated reservation financial & attendance salary report
     * across all reservations, paid orders, and not_paid orders.
     */
    public function getReportSummary(Request $request): array
    {
        $countryId = $request->filled('country_id') ? (int) $request->country_id : null;
        $dateFrom = $request->input('date_from') ?? $request->input('from_date') ?? $request->input('from');
        $dateTo = $request->input('date_to') ?? $request->input('to_date') ?? $request->input('to');

        $baseQuery = Reservation::with('order:id,is_paid');

        if (!empty($dateFrom)) {
            $baseQuery->whereDate('event_date', '>=', $dateFrom);
        }

        if (!empty($dateTo)) {
            $baseQuery->whereDate('event_date', '<=', $dateTo);
        }

        $allReservations = $baseQuery->get([
            'order_id',
            'country_id',
            'events_count',
            'package_price',
            'employee_price',
        ]);

        $paidReservations = $allReservations->filter(function ($r) {
            return optional($r->order)->is_paid === 'paid';
        });

        $notPaidReservations = $allReservations->filter(function ($r) {
            return optional($r->order)->is_paid === 'not_paid';
        });

        $allEmployeesSalary = $this->attendanceSalaryService->calculateTotalEmployeesSalary(
            !empty($dateFrom) ? $dateFrom : null,
            !empty($dateTo) ? $dateTo : null
        );

        $filteredAll = $countryId !== null
            ? $allReservations->where('country_id', $countryId)
            : $allReservations;

        $eventUserCount = (int) $filteredAll->sum(function ($r) {
            return (int) $r->events_count;
        });

        $allMetrics = $this->calculateGroupMetrics($allReservations, $countryId, $allEmployeesSalary);
        $paidMetrics = $this->calculateGroupMetrics($paidReservations, $countryId, $allEmployeesSalary);
        $notPaidMetrics = $this->calculateGroupMetrics($notPaidReservations, $countryId, $allEmployeesSalary);

        return [
            'event_user_count'              => $eventUserCount,
            'package_price'                 => $allMetrics['package_price'],
            'scan_employee_price'           => $allMetrics['scan_employee_price'],
            'total_price_employee'          => $allMetrics['total_price_employee'],
            'final_price'                   => $allMetrics['final_price'],

            'paid_package_price'            => $paidMetrics['package_price'],
            'paid_scan_employee_price'      => $paidMetrics['scan_employee_price'],
            'paid_total_price_employee'     => $paidMetrics['total_price_employee'],
            'paid_final_price'              => $paidMetrics['final_price'],

            'not_paid_package_price'        => $notPaidMetrics['package_price'],
            'not_paid_scan_employee_price'  => $notPaidMetrics['scan_employee_price'],
            'not_paid_total_price_employee' => $notPaidMetrics['total_price_employee'],
            'not_paid_final_price'          => $notPaidMetrics['final_price'],
        ];
    }

    /**
     * Calculate package_price, scan_employee_price, total_price_employee, and final_price
     * for a given reservation subset.
     */
    private function calculateGroupMetrics($allGroupReservations, ?int $countryId, float $allEmployeesSalary): array
    {
        $filtered = $countryId !== null
            ? $allGroupReservations->where('country_id', $countryId)
            : $allGroupReservations;

        $packagePrice = round($filtered->sum(function ($r) {
            return (float) $r->package_price;
        }), 2);

        $scanEmployeePrice = round($filtered->sum(function ($r) {
            return (float) $r->employee_price;
        }), 2);

        if ($countryId !== null) {
            $countryNet = $packagePrice - $scanEmployeePrice;

            $allPackagePrice = round($allGroupReservations->sum(function ($r) {
                return (float) $r->package_price;
            }), 2);

            $allScanEmployeePrice = round($allGroupReservations->sum(function ($r) {
                return (float) $r->employee_price;
            }), 2);

            $allNet = $allPackagePrice - $allScanEmployeePrice;
            $ratio = $allNet > 0 ? ($countryNet / $allNet) : 0.0;

            $totalPriceEmployee = round($allEmployeesSalary * $ratio, 2);
        } else {
            $totalPriceEmployee = round($allEmployeesSalary, 2);
        }

        $finalPrice = round($packagePrice - $scanEmployeePrice - $totalPriceEmployee, 2);

        return [
            'package_price'        => $packagePrice,
            'scan_employee_price'  => $scanEmployeePrice,
            'total_price_employee' => $totalPriceEmployee,
            'final_price'          => $finalPrice,
        ];
    }
}

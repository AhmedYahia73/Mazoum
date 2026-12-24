<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AttendanceSalaryService
{
    /**
     * Calculate the sum of final_salary across all employees within the given date range,
     * using the exact same formula as AttendanceController::attendance_report.
     */
    public function calculateTotalEmployeesSalary(?string $dateFrom, ?string $dateTo): float
    {
        $employees = User::whereIn('user_type', ['employee', 'scan_employee'])
            ->whereNotNull('salary')
            ->where('salary', '>', 0)
            ->get(['id', 'salary', 'holiday', 'appointment_from', 'appointment_to']);

        if ($employees->isEmpty()) {
            return 0.0;
        }

        $today = Carbon::today();
        $rangeEnd = $dateTo ? Carbon::parse($dateTo)->endOfDay() : $today->copy()->endOfDay();

        if ($dateFrom) {
            $rangeStart = Carbon::parse($dateFrom)->startOfDay();
        } else {
            $earliestFrom = Attendance::whereIn('user_id', $employees->pluck('id'))
                ->whereNotNull('from')
                ->min('from');

            if (!$earliestFrom) {
                return 0.0;
            }

            $rangeStart = Carbon::parse($earliestFrom)->startOfDay();
        }

        if ($rangeStart->gt($rangeEnd)) {
            return 0.0;
        }

        $userIds = $employees->pluck('id');

        // Single query for each employee's first ever work day
        $firstWorkDays = Attendance::whereIn('user_id', $userIds)
            ->whereNotNull('from')
            ->selectRaw('user_id, MIN(`from`) as first_from')
            ->groupBy('user_id')
            ->pluck('first_from', 'user_id');

        // Single query for all attendance records in the date range
        $allRecords = Attendance::whereIn('user_id', $userIds)
            ->where(function ($q) use ($rangeStart, $rangeEnd) {
                $q->whereBetween('from', [$rangeStart, $rangeEnd])
                    ->orWhereBetween('to', [$rangeStart, $rangeEnd]);
            })
            ->get()
            ->groupBy('user_id');

        $totalSalary = 0.0;

        foreach ($employees as $user) {
            $firstEverWorkDay = isset($firstWorkDays[$user->id])
                ? Carbon::parse($firstWorkDays[$user->id])->startOfDay()
                : null;

            $userRecords = $allRecords->get($user->id, collect());

            $totalSalary += $this->calculateUserSalaryInRange(
                $user,
                $rangeStart,
                $rangeEnd,
                $today,
                $firstEverWorkDay,
                $userRecords
            );
        }

        return round($totalSalary, 2);
    }

    /**
     * Calculate a single user's final_salary across [rangeStart, rangeEnd],
     * iterating month-by-month so each day uses its month's exact dailyRate & minuteRate.
     */
    private function calculateUserSalaryInRange(
        User $user,
        Carbon $rangeStart,
        Carbon $rangeEnd,
        Carbon $today,
        ?Carbon $firstEverWorkDay,
        Collection $records
    ): float {
        $holidayDayNumber = $user->holiday;
        $appointmentFrom = $user->appointment_from;
        $appointmentTo = $user->appointment_to;

        $dailyExpectedMinutes = 0;
        if ($appointmentFrom && $appointmentTo) {
            $eIn = Carbon::parse('2000-01-01 ' . $appointmentFrom);
            $eOut = Carbon::parse('2000-01-01 ' . $appointmentTo);
            if ($eOut->lt($eIn)) {
                $eOut->addDay();
            }
            $dailyExpectedMinutes = $eIn->diffInMinutes($eOut);
        }

        $recordsByDay = $records->groupBy(function ($r) {
            if ($r->from) {
                return Carbon::parse($r->from)->format('Y-m-d');
            } elseif ($r->to) {
                return Carbon::parse($r->to)->format('Y-m-d');
            }
            return null;
        });

        $userTotalSalary = 0.0;
        $monthCursor = $rangeStart->copy()->startOfMonth();
        $lastMonth = $rangeEnd->copy()->startOfMonth();

        while ($monthCursor->lte($lastMonth)) {
            $startOfMonth = $monthCursor->copy()->startOfMonth();
            $endOfMonth = $monthCursor->copy()->endOfMonth();

            $sliceStart = $startOfMonth->gt($rangeStart) ? $startOfMonth->copy() : $rangeStart->copy()->startOfDay();
            $sliceEnd = $endOfMonth->lt($rangeEnd) ? $endOfMonth->copy()->startOfDay() : $rangeEnd->copy()->startOfDay();

            // Never count future days beyond today (matches attendance_report)
            if ($sliceEnd->gt($today)) {
                $sliceEnd = $today->copy();
            }

            if ($sliceStart->lte($sliceEnd)) {
                $monthTotalDays = $endOfMonth->day;
                $monthHolidayDays = 0;

                for ($d = 1; $d <= $monthTotalDays; $d++) {
                    $date = Carbon::create($monthCursor->year, $monthCursor->month, $d);
                    if ($this->isHolidayDate($date, $holidayDayNumber)) {
                        $monthHolidayDays++;
                    }
                }

                $monthWorkingDays = $monthTotalDays - $monthHolidayDays;
                $monthExpectedMinutes = $monthWorkingDays * $dailyExpectedMinutes;

                $minuteRate = $monthExpectedMinutes > 0 ? ($user->salary / $monthExpectedMinutes) : 0;
                $dailyRate = $monthTotalDays > 0 ? ($user->salary / $monthTotalDays) : 0;

                $presentDays = 0;
                $paidHolidayDays = 0;
                $lateMinutes = 0;
                $earlyLeaveMinutes = 0;
                $trueOvertimeMinutes = 0;

                for ($day = $sliceStart->copy(); $day->lte($sliceEnd); $day->addDay()) {
                    $dateStr = $day->format('Y-m-d');

                    if ($this->isHolidayDate($day, $holidayDayNumber)) {
                        if ($firstEverWorkDay && $day->gte($firstEverWorkDay)) {
                            $paidHolidayDays++;
                        }
                        continue;
                    }

                    $dayRecords = $recordsByDay->get($dateStr, collect());
                    if ($dayRecords->isEmpty()) {
                        continue;
                    }

                    $firstRecord = $dayRecords->sortBy('from')->first();
                    $lastRecord = $dayRecords->sortByDesc('to')->first();

                    $checkIn = $firstRecord->from ? Carbon::parse($firstRecord->from) : null;
                    $checkOut = $lastRecord->to ? Carbon::parse($lastRecord->to) : null;

                    $isMissed = false;
                    if ($checkIn && !$checkOut && !$day->isSameDay($today)) {
                        $isMissed = true;
                    } elseif (!$checkIn && $checkOut) {
                        $isMissed = true;
                    }

                    if ($isMissed) {
                        continue;
                    }

                    $presentDays++;

                    if ($checkIn && $appointmentFrom) {
                        $expectedIn = Carbon::parse($dateStr . ' ' . $appointmentFrom);
                        if ($checkIn->gt($expectedIn)) {
                            $lateMinutes += $checkIn->diffInMinutes($expectedIn);
                        }
                    }

                    if ($checkOut && $appointmentTo) {
                        $expectedOut = Carbon::parse($dateStr . ' ' . $appointmentTo);
                        if ($appointmentFrom && Carbon::parse($appointmentTo)->lt(Carbon::parse($appointmentFrom))) {
                            $expectedOut->addDay();
                        }
                        if ($checkOut->lt($expectedOut)) {
                            $earlyLeaveMinutes += $checkOut->diffInMinutes($expectedOut);
                        }
                    }

                    if ($checkIn && $checkOut) {
                        $workedMinutes = $checkIn->gt($checkOut)
                            ? $checkIn->diffInMinutes($checkOut->copy()->addDay())
                            : $checkIn->diffInMinutes($checkOut);

                        if ($dailyExpectedMinutes > 0 && $workedMinutes > $dailyExpectedMinutes) {
                            $trueOvertimeMinutes += ($workedMinutes - $dailyExpectedMinutes);
                        } elseif ($dailyExpectedMinutes == 0) {
                            $trueOvertimeMinutes += $workedMinutes;
                        }
                    }
                }

                $earnedBasicAmount = round(($presentDays + $paidHolidayDays) * $dailyRate, 2);
                $deductionAmount = round(($lateMinutes + $earlyLeaveMinutes) * $minuteRate, 2);
                $additionAmount = round($trueOvertimeMinutes * $minuteRate, 2);

                $userTotalSalary += round($earnedBasicAmount + $additionAmount - $deductionAmount, 2);
            }

            $monthCursor->addMonth();
        }

        return round($userTotalSalary, 2);
    }

    private function isHolidayDate(Carbon $date, $holidayDayNumber): bool
    {
        if (is_null($holidayDayNumber)) {
            return false;
        }

        if (is_numeric($holidayDayNumber)) {
            $mappedDayOfWeek = ($date->dayOfWeek + 1) % 7;
            return $mappedDayOfWeek == (int) $holidayDayNumber;
        }

        return strtolower($date->format('l')) === strtolower(trim($holidayDayNumber));
    }
}

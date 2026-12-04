<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\User as Model;
use App\Models\Events;
use App\Models\CustomEvent;

class DashboardController extends Controller
{
    public function index()
    {
        $scan_employees = Model::
        where("user_type", "scan_employee")
        ->count();
        $employees = Model::
        where("user_type", "employee")
        ->count();
        $users = Model::
        where('user_type', 'user')
        ->count();
        $close_event = Events::
        where("is_open", "no")
        ->count();
        $current_event = Events::
        where("is_open", "current")
        ->count();
        $un_close_event = Events::
        where("is_open", "yes")
        ->count();
        $deleted_events = Events::
        onlyTrashed() 
        ->count();
        $deleted_events = Events::
        onlyTrashed() 
        ->count();
        $deleted_events = Events::
        onlyTrashed() 
        ->count();
        $deleted_custom_events = CustomEvent::
        onlyTrashed() 
        ->count();
        $custom_events = CustomEvent::
        onlyTrashed() 
        ->count();

        return response()->json([
            'scan_employees' => $scan_employees,
            'employees' => $employees,
            'users' => $users,
            'close_event' => $close_event,
            'current_event' => $current_event,
            'un_close_event' => $un_close_event,
            'deleted_events' => $deleted_events,
            'deleted_custom_events' => $deleted_custom_events,
            'custom_events' => $custom_events,
        ]);
    }
}

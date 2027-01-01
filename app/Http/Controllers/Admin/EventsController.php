<?php

namespace App\Http\Controllers\Admin;

use App\Events\WattsChat as WattsChatEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Events as modelRequest;
use App\Models\Assistant;
use App\Models\CongratulationMessages;
use App\Models\EventFamily;
use App\Models\EventMessages;
use App\Models\Events as Model;
use App\Models\EventUserActions;
use App\Models\EventVoice;
use App\Models\EventUsers;
use App\Models\MobileCodes;
use App\Models\NewSetting;
use App\Models\Setting;
use App\Models\User;
use App\Models\WattsChat as WattsChatModel;
use App\Services\EventReminderService;
use App\Services\EventSendingTypeService;
use Illuminate\Http\Request;
use Illuminate\Http\Testing\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Response;

class EventsController extends Controller
{
    private $view = 'admin.events.';
    private $redirect = 'admin/events';

    public function event_lists(){
        $employee = User::
        where("user_type", "employee")
        ->get(["id", "name"]);
        $scan_employee = User::
        where("user_type", "scan_employee")
        ->get(["id", "name"]);

        return response()->json([
            "employee" => $employee,
            "scan_employee" => $scan_employee,
        ]);
    }

    public function assistant_lists(Request $request){
        $assistants = Assistant::
        select("id", "name", "mobile")
        ->get();

        return response()->json([ 
            "assistants" => $assistants,
        ]);
    }
    
    public function users_lists(Request $request){
    
        // اللغة
        $lang = $this->get_lang();

        if (!$lang) {
            $lang = 'ar';
            app()->setLocale('ar');
            session()->put('admin_lang', 'ar');
        } else {
            app()->setLocale($lang);
        }

        // بداية الـ query
        $query = User::select(['id','name','mobile']);

        // ✔️ search
        if ($request->search) {
            $s = $request->search;

            $query->where(function($q) use ($s) {
                $q->where('name', 'like', "%$s%")
                ->orWhere('mobile', 'like', "%$s%");
            });
        }

        // ✔️ pagination
        $Item = $query->paginate(20);

        return response()->json([
            "Items" => $Item
        ]);
    }

    public function get_lang()
    {
        $lang = session()->get('admin_lang');

        if($lang == 'en' && $lang != null) {
            return $lang;
        } else {
            return 'ar';
        }
    }

    public function delete_events(Request $request) {
        $validator = Validator::make($request->all(), [
            'events' => 'required|array',
            'events.*' => 'required|exists:events,id',
        ]); 
        if ($validator->fails()) { // if Validate Make Error Return Message Error
            return response()->json([
                'errors' => $validator->errors(),
            ],400);
        }  


      	if($request->events != null && ! empty($request->events)) {

          foreach($request->events as $item) { 
              $event = Model::withTrashed()->find($item);

              if($event != null) {
                $event->delete();
              } 
          }

        }

        return response()->json([
            "success" => "You delete data success"
        ]);

    }

    public function update_event_package(Request $request,$id) {
       $validator = Validator::make($request->all(), [
            'employee_gender' => 'required',
        ]); 
        if ($validator->fails()) { // if Validate Make Error Return Message Error
            return response()->json([
                'errors' => $validator->errors(),
            ],400);
        } 
        $Item = Model::withTrashed()->findOrFail($id);
 

        $Item->update($request->only(['employee_gender']));
        
        return response()->json([
            "success" => "You update data success"
        ]);
    }


    public function show_pdf($id)
    {

        // $Item = Model::withTrashed()->findOrFail($id);

        // $filename = 'file';

        // $path = $Item->file;

        // return Response::make(file_get_contents($path), 200, [
        //     'Content-Type' => 'application/pdf',
        //     'Content-Disposition' => 'inline; filename="'.$filename.'"'
        // ]);
        
        $Item = Model::withTrashed()->findOrFail($id);

        $filename = 'file';

        $path = $Item->file;
 
        return response()->json([
            "path" => url($path)
        ]);
    }

   public function update_location(Request $request) {
        $validator = Validator::make($request->all(), [
            'id' => 'required',
            'lat' => 'required',
            'long' => 'required',
        ]); 
        if ($validator->fails()) { // if Validate Make Error Return Message Error
            return response()->json([
                'errors' => $validator->errors(),
            ],400);
        } 

      $id = $request->id;
      $lat = $request->lat;
      $long = $request->long;

      $Item = Model::withTrashed()->findOrFail($id);

      $Item->update([
      	'lat' => $lat,
        'long' => $long,
        'country' => $request->country,
        'location' => $request->location,
      ]);

            
        return response()->json([
            "success" => "You update data success"
        ]);
   }

    public function index(Request $request)
    {
        // اللغة
        $lang = $this->get_lang();

        if (!$lang) {
            $lang = 'ar';
            app()->setLocale('ar');
            session()->put('admin_lang', 'ar');
        } else {
            app()->setLocale($lang);
        }

        // بداية الـ query
        $query = EventSendingTypeService::applyListFilters(
            Model::where('country_code', 'kw')
                    ->where('is_open', 'yes'),
            $request
        )
                    ->with("user:id,name,mobile", "employee:id,name", "employee_support:id,name")
                    ->select([
                        'id','title','address','file','user_id',
                        'first_name','last_name','date','time', 'image',
                        'assistant_id', 'sending_type', 'send_type', 'template_name', 'template_type', 'send_date', 'reminder_at', 'congratulation_msg',
                        'is_reply_voice', 'employee_support_id'
                    ]);

        // ✔️ search
        if ($request->search) {
            $s = $request->search;

            $query->where(function($q) use ($s) {
                $q->where('title', 'like', "%$s%")
                ->orWhere('address', 'like', "%$s%")
                ->orWhere('first_name', 'like', "%$s%")
                ->orWhere('last_name', 'like', "%$s%")
                ->orWhereHas("user", function($q2) use($s){
                    $q2->where("name", "like", "%$s%")
                    ->orWhere('mobile', 'like', "%$s%");
                });
            });
        }

        // ✔️ pagination
        $Item = $query->paginate(20);

        return response()->json([
            "Items" => $Item
        ]);
    }


    public function sa_events()
    { 
        $lang = $this->get_lang();

        if ($lang == null) {
            $lang = 'ar';
            app()->setLocale('ar');
            session()->put('admin_lang', 'ar');
        }

        $query = EventSendingTypeService::applyListFilters(
            Model::where('country_code', 'sa')
                ->where('is_open', 'yes'),
            request()
        )
            ->with('user:id,name', "employee:id,name", "employee_support:id,name");


        // 🔎 Search
        if (request()->search) {
            $search = request()->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%$search%")
                ->orWhere('address', 'like', "%$search%")
                ->orWhere('first_name', 'like', "%$search%")
                ->orWhere('last_name', 'like', "%$search%");
            })
            ->orWhereHas("user", function($q) use($search){
                $q->where("name", 'like', "%$search%")
                ->orWhere("mobile", 'like', "%$search%");
            });
        }


        // 📄 Pagination (default 10)
        $Items = $query->paginate(request()->per_page ?? 10, [
            'id',
            'title',
            'address',
            'file',
            'image',
            'user_id',
            'first_name',
            'last_name',
            'date',
            'time', 
            'assistant_id',
            'sending_type',
            'send_type',
            'template_name',
            'template_type',
            'send_date',
            'reminder_at',
            'congratulation_msg',
            'is_reply_voice',
            'employee_support_id',
        ]);

        return response()->json($Items);

    }

    //////////////////////////////////////////////////////


  	public function closed_events()
    {
        $lang = $this->get_lang();

        if($lang == null) {
            $lang = 'ar';
            app()->setLocale('ar');
            session()->put('admin_lang', 'ar');
        }

        $Item = EventSendingTypeService::applyListFilters(
            Model::where('country_code','kw')
                ->with("user:id,name", "employee:id,name", "employee_support:id,name")->where('is_open','no'),
            request()
        )
        ->get(['id','title','address', 'image', 'file','user_id',
        'first_name' , 'last_name','date','time', 'assistant_id', 'sending_type', 'send_type', 'template_name', 'template_type', 'send_date', 'reminder_at', 'congratulation_msg', 'is_reply_voice', 'employee_support_id']);
         
        return response()->json([
            "Items" => $Item
        ]);
    }


    public function current_events()
    {
        $lang = $this->get_lang();

        if($lang == null) {
            $lang = 'ar';
            app()->setLocale('ar');
            session()->put('admin_lang', 'ar');
        }

        $Item = EventSendingTypeService::applyListFilters(
            Model::where('country_code','kw')
                ->with("user:id,name", "employee:id,name", "employee_support:id,name")
                ->where('is_open','current'),
            request()
        )
        ->get(['id','title','address','file','user_id','first_name' , 
        'last_name','date','time', 'image', 'assistant_id', 'sending_type', 'send_type', 'template_name', 'template_type', 'send_date', 'reminder_at', 'congratulation_msg', 'is_reply_voice', 'employee_support_id']);
         
        return response()->json([
            "Items" => $Item
        ]);
    }

    public function deleted_events()
    {
        $lang = $this->get_lang();

        if($lang == null) {
            $lang = 'ar';
            app()->setLocale('ar');
            session()->put('admin_lang', 'ar');
        }

        $Item = EventSendingTypeService::applyListFilters(
            Model::onlyTrashed()
                ->with("user:id,name", "employee_support:id,name")->where('country_code','kw'),
            request()
        )->get([
            'id','title','address','file',
            'user_id','first_name' , 'last_name',
            'date','time', 'image', 'sending_type', 'send_type', 'template_name', 'template_type', 'send_date', 'reminder_at', 'congratulation_msg', 'is_reply_voice', 'employee_support_id']);
        
        return response()->json([
            "deleted_items" => $Item
        ]);
    }

    /////////////////////////////////////////////////////////////////////////

    public function sa_closed_events()
    {
        $lang = $this->get_lang();

        if($lang == null) {
            $lang = 'ar';
            app()->setLocale('ar');
            session()->put('admin_lang', 'ar');
        }

        $Item = EventSendingTypeService::applyListFilters(
            Model::where('country_code','sa')
                ->with("user:id,name", "employee:id,name", "employee_support:id,name")
                ->where('is_open','no'),
            request()
        )->get([
            'id','title','address','file',
            'user_id','first_name' , 'last_name',
            'date','time', 'image', 'assistant_id', 'sending_type', 'send_type', 'template_name', 'template_type', 'send_date', 'reminder_at', 'congratulation_msg', 'is_reply_voice', 'employee_support_id']);
        
        return response()->json([
            "closed_events" => $Item
        ]);
    }


    public function sa_current_events()
    {
        $lang = $this->get_lang();

        if($lang == null) {
            $lang = 'ar';
            app()->setLocale('ar');
            session()->put('admin_lang', 'ar');
        }

        $Item = EventSendingTypeService::applyListFilters(
            Model::where('country_code','sa')->where('is_open','current')
                ->with("user:id,name", "employee:id,name", "employee_support:id,name"),
            request()
        )
        ->get(['id','title','address','file','user_id',
        'date','time', 'image', 'assistant_id', 'sending_type', 'send_type', 'template_name', 'template_type', 'send_date', 'reminder_at', 'congratulation_msg', 'is_reply_voice', 'employee_support_id']);
        
        return response()->json([
            "current_events" => $Item
        ]);
    }

    public function sa_deleted_events()
    {
        $lang = $this->get_lang();

        if($lang == null) {
            $lang = 'ar';
            app()->setLocale('ar');
            session()->put('admin_lang', 'ar');
        }

        $Item = EventSendingTypeService::applyListFilters(
            Model::onlyTrashed()
                ->with("user:id,name", "employee_support:id,name")->where('country_code','sa'),
            request()
        )
        ->get([
            'id','title','address','file',
            'user_id','first_name' , 'last_name',
            'date','time', 'image', 'sending_type', 'send_type', 'template_name', 'template_type', 'send_date', 'reminder_at', 'congratulation_msg', 'is_reply_voice', 'employee_support_id']);
       
        return response()->json([
            "sa_deleted_items" => $Item
        ]);
    }


  	public function close_event($id)
    {
        $Item = EventSendingTypeService::query(request(), true)->findOrFail($id);

        $Item->update(['is_open' => 'no']);

        
        return response()->json([
            "success" => "You close event success"
        ]);

    }


    public function current_event($id)
    {
        $Item = EventSendingTypeService::query(request(), true)->findOrFail($id);

        $Item->update(['is_open' => 'current']);

        return response()->json([
            "success" => "You open event success"
        ]);

    }


  	public function un_close_event($id)
    {
        $Item = EventSendingTypeService::query(request(), true)->findOrFail($id);

        $Item->update([
            'is_open' => 'yes', 
        ]);
        $Item->restore();

        return response()->json([
            "success" => "You un close event success"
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
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(modelRequest $request)
    {
        $validator = Validator::make($request->all(), [
            'file' => 'sometimes',
        ]); 
        if ($validator->fails()) { // if Validate Make Error Return Message Error
            return response()->json([
                'errors' => $validator->errors(),
            ],400);
        }  

        do {
            $var = rand(0, 10000);
        } while (User::where('mobile', (string)$var)->orWhere('email', "employee" . $var . "@mazoom.online")->exists());

        $password = (string)rand(1000000, 9999999);

        $scanEmployee = User::create([
            'name'            => "employee" . $var,
            'mobile'          => $var,
            'email'           => "employee" . $var . "@mazoom.online",
            'password'        => bcrypt($password),
            'pass'            => $password,
            'user_type'       => "scan_employee",
            'employee_gender' => "male",
        ]);

        $input = $this->gteInput($request, null);
        $input['scan_assistant_id'] = $scanEmployee->id;

        $Item = Model::withTrashed()->create($input);

        return response()->json([
            "success"      => "You add data success",
            "sending_type" => $Item->sending_type,
            "email"        => $scanEmployee->email,
            "password"     => $password,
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
        $Item = EventSendingTypeService::query(request(), true)->with('employee_support:id,name')->findOrFail($id);

        $event_user_ids = EventUserActions::where('event_id',$Item->id)->pluck('event_user_id')->toArray();
        $event_user_ids = array_unique($event_user_ids);
        $event_users = EventUsers::whereIn('id',$event_user_ids)->get();

        if(isset(request()->event_user_id) && request()->event_user_id != null) {

            $event_user = EventUsers::findOrFail(request()->event_user_id);
            $actions = EventUserActions::where('event_id',$id)->where('event_user_id',$event_user->id)->get();

        } else {

            if($event_users != null && $event_users->count() > 0) {

                $event_user = $event_users[0];
                $actions = EventUserActions::where('event_id',$id)->where('event_user_id',$event_user->id)->get();

            } else {

                $event_user = null;
                $actions = null;
            }
        }

        return response()->json([
            'Item' => $Item,
            'event_users' => $event_users,
            'event_user' => $event_user,
            'actions' => $actions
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
        $Item = EventSendingTypeService::query(request(), true)->findOrFail($id);

        $event_user_ids = EventUserActions::where('event_id',$Item->id)->pluck('event_user_id')->toArray();
        $event_user_ids = array_unique($event_user_ids);
        $event_users = EventUsers::whereIn('id',$event_user_ids)->get();

        if(isset(request()->event_user_id) && request()->event_user_id != null) {

            $event_user = EventUsers::findOrFail(request()->event_user_id);
            $actions = EventUserActions::where('event_id',$id)->where('event_user_id',$event_user->id)->get();

        } else {

            if($event_users != null && $event_users->count() > 0) {

                $event_user = $event_users[0];
                $actions = EventUserActions::where('event_id',$id)->where('event_user_id',$event_user->id)->get();

            } else {

                $event_user = null;
                $actions = null;
            }
        }

        return response()->json([
            'Item' => $Item,
            'event_users' => $event_users,
            'event_user' => $event_user,
            'actions' => $actions
        ]); 
    }


    public function event_visitors(Request $request, $id)
    {
        $Item = Model::withTrashed()->findOrFail($id);

        // Build event_users query
        $query = EventUsers::where('event_id', $id); 

        // ⭐ Search by name & mobile
        if ($request->search) {
            $s = $request->search;

            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%$s%")
                ->orWhere('mobile', 'like', "%$s%");
            });
        }

        // ⭐ Pagination
        $event_users = $query->paginate(20);
        $codes = MobileCodes::get(['id','ar_country_name','code']);

        return response()->json([
            "items" => $Item,
            "event_users" => $event_users,
            "codes" => $codes,
        ]);
    }


    public function send_events(Request $request, $id)
    {
        // Get main item (with trashed)
        $Item = Model::withTrashed()->findOrFail($id);

        // Build event_users query
        $query = EventUsers::
        where('event_id', $id)
        ->with("qr_image:id,qr,event_user_id"); 

        // ⭐ Search by name & mobile
        if ($request->search) {
            $s = $request->search;

            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%$s%")
                ->orWhere('mobile', 'like', "%$s%");
            });
        }
        if($request->status){
            $query->where("status", $request->status);
        }
        if($request->qr_sent){
            if($request->qr_sent == "true" || $request->qr_sent === true) {
                $query->where("qr_sent", "yes");
            } 
            else {
                $query->where(function($query1){
                    $query1->whereNull("qr_sent")
                    ->orWhere("qr_sent", "!=", "yes");
                }); 
            } 
        }

        // ⭐ Pagination
        $event_users = $query->paginate(20);

        return response()->json([
            "Item" => $Item,
            "event_users" => $event_users
        ]);
    }


    public function all_send_events(Request $request, $id)
    {
        // Get main item (with trashed)
        $Item = Model::withTrashed()->findOrFail($id);

        // Build event_users query
        $query = EventUsers::where('event_id', $id); 

        // ⭐ Search by name & mobile
        if ($request->search) {
            $s = $request->search;

            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%$s%")
                ->orWhere('mobile', 'like', "%$s%");
            });
        }

        // ⭐ Pagination
        $event_users = $query->get();

        return response()->json([
            "Item" => $Item,
            "event_users" => $event_users
        ]);
    }


    public function event_report($id)
    {
        $Item = Model::withTrashed()->findOrFail($id);

        $mobiles = EventUsers::
        where('event_id',$id)
        ->pluck('mobile')->toArray(); 
        $mobiles_arr = [];

        foreach($mobiles as $phone) {
            $mobiles_arr[] = ltrim($phone,"+");
        }
        // $apologize_msgs = EventMessages::
        // whereHas('event',function($event) {
        //     $event->whereIn('is_open',['yes','current']);
        // })
        // ->whereIn('mobile',$mobiles_arr)
        // ->count();
        // $invitees = EventUsers::
        // where('event_id',$Item->id)
        // ->sum('users_count');
        // $qr = EventUsers::
        // where('event_id',$Item->id)
        // ->where('scan','yes')
        // ->sum('scan_count');
        // // $confirm_attend = EventUsers::
        // // where('event_id',$Item->id)
        // // ->where('status', 'attend')
        // // ->sum('users_count');
        // $new_confirm_attend = EventUsers::
        // where('event_id',$Item->id)
        // ->whereHas('event_action')
        // ->sum('users_count');
        // $confirm_attend = EventUserActions::
        // where('event_id',$Item->id)
        // ->where('action', 'accept_event')
        // ->sum('users_count');
        // $apologize = EventUsers::
        // where('event_id',$Item->id)
        // ->where('status','not-attend')
        // ->sum('users_count');
        // $waiting = EventUsers::
        // where('event_id',$Item->id)
        // ->where('status','hold')
        // ->where('is_new_sent',0)
        // ->whereNull('is_sent')
        // ->sum('users_count');
        // // $not_confirm = EventUsers::
        // // where('event_id',$Item->id)
        // // //->whereIn('status', ['sent'])
        // // ->whereNull('is_accepted')
        // // ->whereNull('is_refused')
        // // ->where(function($query) { 
        // //     $query->where('is_new_sent',1)
        // //     ->orWhereNotNull('is_sent'); 
        // // })
        // // ->sum('users_count');

        // // $not_confirm = $invitees - $new_confirm_attend - $waiting;
        // $not_confirm = EventUsers::
        // where('event_id',$Item->id)
        // ->whereNull('is_accepted')
        // ->sum('users_count');

        // // $send_Qr = EventUsers::
        // // where('event_id',$Item->id)
        // // ->where('qr_sent','yes')
        // // ->sum('users_count'); 
        // $send_Qr = $confirm_attend;
        // $not_attend = $confirm_attend - $qr;
        // $confirm_web_users = EventUserActions::
        // where('event_id',$Item->id)
        // ->where('action','accept_event')
        // ->sum('users_count');

        // $congratulation_msgs = CongratulationMessages::
        // whereHas('event',function($event) { 
        //     $event->whereIn('is_open',['yes','current']); 
        // })
        // ->whereIn('mobile',$mobiles_arr)
        // ->count();

         // __________________ New ________________
        $apologize_msgs = EventMessages::
        where("event_id", $id)
        ->whereNotNull("event_user_id")
        ->count();
        $qr = EventUsers::
        where('event_id',$Item->id)
        ->where('scan','yes')
        ->sum('scan_count');
        $confirm_attend = EventUsers::
        where('event_id', $Item->id) 
        ->sum('accept_count');
        $apologize = EventUsers::
        where('event_id',$Item->id)
        ->where('status','not-attend')
        ->sum('users_count'); 
        $send_Qr = EventUsers::
        where('event_id', $Item->id)
        ->where('qr_sent','yes') 
        ->sum('accept_count'); 
        $congratulation_msgs = CongratulationMessages::
        where('event_id', $Item->id)
        ->whereNotNull("event_user_id")
        ->count();
        $congratulation_voice = EventVoice::
        whereHas("event_user", function($query) use ($id) {
            // فلترة بحسب رقم الفعالية
            $query->where("event_id", $id);
        })
        ->count();
        
        $not_attend =  $confirm_attend - $qr;
        $confirm_web_users = EventUsers::
        where('event_id', $Item->id)
        ->where("send_type", "link")
        ->where('qr_sent','yes') 
        ->sum('accept_count');
        $waiting = EventUsers::
        where('event_id',$Item->id)
        ->where('status','hold')
        ->where('is_new_sent',0)
        ->whereNull('is_sent')
        ->sum('users_count');
        $invitees = EventUsers::
        where('event_id',$Item->id)
        ->sum('users_count');
        $is_remember = EventUsers::
        where('event_id',$Item->id)
        ->where("remember", 1)
        ->sum('users_count');
        $not_remember = EventReminderService::eligibleForReminderQuery($Item->id, 'all')
            ->sum('users_count');
        $not_confirm = EventUsers::
        where('event_id', $Item->id)
        ->where("accept_count", 0) 
        ->where('status', "!=", 'not-attend')
        ->where(function($query) { 
            $query->where('is_new_sent', "!=", 0)
            ->orWhere('status', "!=", 'hold')
            ->orWhereNotNull('is_sent'); 
        })
        ->sum('users_count');
        $faild_send = EventUsers::
        where('event_id', $Item->id) 
        ->where('status', 'failed') 
        ->sum('users_count');
        $user_id = $Item->user_id;
        $event_host = User::
        where(function($query) use($id){
            $query->where("event_id", $id)
            ->orWhereHas("event", function($q) use($id){
                $q->where("events.id", $id);
            });
        })
        ->count(); 

        return response()->json([
            "Item" => $Item,
            "mobiles_arr" => $mobiles_arr,
            "invitees" => $invitees,
            "waiting" => $waiting,
            "confirm_web_users" => $confirm_web_users,
            "not_attend" => $not_attend,
            "congratulation_msgs" => $congratulation_msgs,
            "apologize_msgs" => $apologize_msgs,
            "qr" => $qr,
            "confirm_attend" => $confirm_attend,
            "apologize" => $apologize,
            "not_confirm" => $not_confirm,
            "send_Qr" => $send_Qr,
            "faild_send" => $faild_send,
            "event_host" => $event_host,
            "is_remember" => $is_remember,
            "not_remember" => $not_remember,
            "congratulation_voice" => $congratulation_voice,
        ]);
    }
    
    public function voice_msgs(Request $request, $id)
    { 
        $s = $request->search;

        $user_events = EventVoice::whereHas("event_user", function($query) use ($id, $s) {
            // فلترة بحسب رقم الفعالية
            $query->where("event_id", $id);

            // ⭐ البحث باسم المستخدم أو الهاتفك داخل العلاقة
            if ($s) {
                $query->where(function ($q) use ($s) {
                    $q->where('name', 'like', "%{$s}%")
                    ->orWhere('mobile', 'like', "%{$s}%");
                });
            }
        })->with('event_user:id,name,mobile');

        // ⭐ الترقيم الصفحي
        $user_events = $user_events->paginate(20);

        return response()->json([
            "status" => true,
            "user_events" => $user_events
        ]);
    }

    public function event_users(Request $request, $id)
    {
        $Item = Model::withTrashed()->findOrFail($id);
        $user_events = EventUsers::
        where('event_id',$Item->id)
        ->where('scan','!=',null);
        
        // ⭐ Search by name & mobile
        if ($request->search) {
            $s = $request->search;

            $user_events->where(function ($q) use ($s) {
                $q->where('name', 'like', "%$s%")
                ->orWhere('mobile', 'like', "%$s%");
            });
        }

        // ⭐ Pagination
        $user_events = $user_events->paginate(20);

        return response()->json([
            "Item" => $Item,
            "user_events" => $user_events
        ]);
    }


    public function event_location($id)
    {
        $Item = Model::withTrashed()->findOrFail($id);

        return response()->json([
            "Item" => $Item
        ]);
    }


    public function enter_event($id)
    {
        $Item = Model::withTrashed()->findOrFail($id);
        $event_family = EventFamily::
        where('event_id',$id)
        ->get();
        return response()->json([
            "Item" => $Item,
            "event_family" => $event_family
        ]);
    }


    public function scanner($id)
    {
        $Item = Model::withTrashed()->findOrFail($id);

        return response()->json([
            "Item" => $Item
        ]);
    }


    public function my_package($id)
    {
        
        // "reservation_date": null,
        
        $Item = Model::
        with("user.order")
        ->withTrashed()->findOrFail($id);
        $arr = [ 
            "id"=> $Item->id,
            "title"=> $Item->title,
            "image"=> $Item->image,
            "file"=> $Item->file,
            "country"=> $Item->country,
            "country_code"=> $Item->country_code,
            "location"=> $Item->location,
            "lat"=> $Item->lat,
            "long"=> $Item->long,
            "address"=> $Item->address,
            "showing_qr"=> $Item->showing_qr,
            "date"=> $Item->date,
            "time"=> $Item->time,
            "add_by"=> $Item->add_by,
            "user_id"=> $Item->user_id,
            "user_name"=> $Item?->user?->name ?? null,
            "assistant_id"=> $Item->assistant_id,
            "gender"=> $Item->gender,
            "have_reminder"=> $Item->have_reminder,
            "can_replay_messages"=> $Item->can_replay_messages,
            "sent_remember"=> $Item->sent_remember,
            "first_name"=> $Item->first_name,
            "last_name"=> $Item->last_name,
            "is_open"=> $Item->is_open,
            "sending_type"=> $Item->sending_type,
            "phone"=> $Item?->user?->mobile_code . $Item?->user?->mobile,
            "invitation_count"=> $Item?->user?->order?->users_count,
            "reservation_date"=> $Item?->user?->order?->start_subscription_date,
            "package_price"=> $Item?->user?->order?->total,
            "payment_type"=> $Item?->user?->order?->payment_type,
            "is_paid"=> $Item?->user?->order?->is_paid,
            "employee_gender"=> $Item?->user?->employee_gender == 'male' ? 'رجل' : 'مرأة',
            "color"=> $Item->color,
            "video"=> $Item->video,
            "created_at"=> $Item->created_at,
            "updated_at"=> $Item->updated_at,
            "deleted_at"=> $Item->id
        ];

        return response()->json([
            "Item" => $arr
        ]);
    }

    public function update_my_package(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'package_price' => 'required',
            'payment_type' => 'required|in:key_net,cash',
            'is_paid' => 'required|in:paid,not_paid',
            'invitation_count' => 'required|numeric',
        ]); 
        if ($validator->fails()) { // if Validate Make Error Return Message Error
            return response()->json([
                'errors' => $validator->errors(),
            ],400);
        }

        $Item = Model::
        where("id", $id)
        ->first()?->user ?? null;
        if(empty($Item)){
            return response()->json([
                "errors" => 'User not found'
            ], 400);
        }
        $order = $Item->order;
        if(empty($order)){
            return response()->json([
                "errors" => 'User is not subscriber'
            ], 400);
        }
        
        if($request->is_paid == "paid" && $order->is_paid == "not_paid") {
            $Item->send_custom_invetaion += $request->users_count;
            $Item->save();
        }
        if($request->is_paid == "paid" && $order->is_paid == "paid") {
            $Item->send_custom_invetaion += $request->users_count - $order->users_count;
            $Item->save();
        }
        $order->update([
            "total" => $request->package_price,
            "payment_type" => $request->payment_type,
            "is_paid" => $request->is_paid,
            "users_count" => $request->invitation_count,
        ]);

        return response()->json([
            "Item" => $Item
        ]);
    }


    public function chat_list($id)
    {
        $Item = Model::withTrashed()->findOrFail($id);

        $event_user_ids = EventUserActions::where('event_id',$Item->id)->pluck('event_user_id')->toArray();
        $event_user_ids = array_unique($event_user_ids);
        $event_users = EventUsers::
        whereIn('id',$event_user_ids)
        ->with("qr_image:id,event_user_id,qr", "congratulation_msg:id,event_user_id,name,mobile,message")
        ->get();

        if(isset(request()->event_user_id) && request()->event_user_id != null) {

            $event_user = EventUsers::
            with("qr_image:id,event_user_id,qr", "congratulation_msg:id,event_user_id,name,mobile,message")
            ->findOrFail(request()->event_user_id);
            $actions = EventUserActions::where('event_id',$id)->where('event_user_id',$event_user->id)->get();

        } else {

            if($event_users != null && $event_users->count() > 0) {

                $event_user = $event_users[0];
                $actions = EventUserActions::where('event_id',$id)->where('event_user_id',$event_user->id)->get();

            } else {

                $event_user = null;
                $actions = null;
            }
        }

        return response()->json([
            'Item' => $Item,
            'event_users' => $event_users,
            'event_user' => $event_user,
            'actions' => $actions
        ]);
    }


    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(modelRequest $request, $id)
    {
        $Item = EventSendingTypeService::query($request, true)->findOrFail($id);
        $Item->update($this->gteInput($request, $Item));

        return response()->json([
            'success'      => 'You update data success',
            'sending_type' => $Item->fresh()->sending_type,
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
        $Item = EventSendingTypeService::query(request(), true)->findOrFail($id);

      	$mobiles = EventUsers::where('event_id',$Item->id)->pluck('mobile')->toArray();

      	EventMessages::whereIn('mobile',$mobiles)->delete();
        CongratulationMessages::whereIn('mobile',$mobiles)->delete();

        $Item->delete();
        
        return response()->json([
            'success' => 'You delete data success', 
        ]);
    }

    public function multi_delete(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'items'   => 'required|array',
            'items.*' => 'required|exists:events,id',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 400);
        }
        $events = EventSendingTypeService::query($request, true)->whereIn('id', $request->items)->get();
        foreach ($events as $event) {
            $mobiles = EventUsers::where('event_id', $event->id)->pluck('mobile')->toArray();
            EventMessages::whereIn('mobile', $mobiles)->delete();
            CongratulationMessages::whereIn('mobile', $mobiles)->delete();
            $event->forceDelete();
        }
        return response()->json(['success' => 'You delete data success']);
    }

    public function delete_items(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'items'   => 'required|array',
            'items.*' => 'required|exists:events,id',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 400);
        }
        $events = EventSendingTypeService::query($request)->whereIn('id', $request->items)->delete();
        
        return response()->json(['success' => 'You delete data success']);
    }


    private function gteInput($request, $modelClass)
    {

        $input = $request->only([
            'title','lat', 'long', 'address', 'showing_qr', 'user_id' ,
            'date','time', 'assistant_id','have_reminder',
            'can_replay_messages' , 'gender' , 'sending_type' , 'color',
            'country_id', 'scan_assistant_id',
            'name_qr', 'number_qr', 'qr_height', 'qr_width', 'qr_x', 'qr_y', 'resend_qr',
            'image_height', 'image_width', 'text_color', 'pdf', 'pdf_bottom', 
            'show_data_pdf', 'phone_setting_id', "name", "scan_gender", "send_type", "template_name", "template_type", "send_date", "reminder_at", "congratulation_msg",
            "is_reply_voice", "employee_support_id",
        ]);

        if(! isset($modelClass)) {
            $input['add_by'] = 'admin';
        } else {
            $input['add_by'] = $modelClass->add_by;
        }

        $path = public_path('images');

        if($request->file('file') != null) {

            $extension = $request->file('file')->extension();
            $filename = uniqid() . '.' . $extension;
            $request->file('file')->move($path, $filename);

            $input['file'] = $filename;

        }

        if($request->file('image') != null) {

            $extension2 = $request->file('image')->extension();
            $image_name = uniqid() . '.' . $extension2;
            $request->file('image')->move($path, $image_name);

            $input['image'] = $image_name;

        }

        if($request->file('video') != null) {

            $extension3 = $request->file('video')->extension();
            $video_name = uniqid() . '.' . $extension3;
            $request->file('video')->move($path, $video_name);

            $input['video'] = $video_name;

        }

        if($request->file('pdf') != null) {

            $extension3 = $request->file('pdf')->extension();
            $pdf_name = uniqid() . '.' . $extension3;
            $request->file('pdf')->move($path, $pdf_name);

            $input['pdf'] = $pdf_name;

        }
        // deleted_image, deleted_video, deleted_file, deleted_pdf
        if($request->deleted_image){
            $this->delete_image($modelClass->image);
            $input['image'] = null;
        }
        if($request->deleted_video){
            $this->delete_image($modelClass->video);
            $input['video'] = null;
        } 
        if($request->deleted_file){
            $this->delete_image($modelClass->file);
            $input['file'] = null;
        } 
        if($request->deleted_pdf){
            $this->delete_image($modelClass->pdf);
            $input['pdf'] = null;
        } 

        $input = EventSendingTypeService::enforceInputScope($input, $request);

        return  $input;
    }

    public function delete_event($id){
        $event = EventSendingTypeService::query(request(), true)
        ->find($id);
        if(empty($event)){
            return response()->json([
                "errors" => "event empty"
            ], 400);
        }
        EventUsers::
        where("event_id", $event->id)
        ->delete();
        //'','', 
        $this->delete_image($event->image);
        $this->delete_image($event->video);
        $this->delete_image($event->file);
        $this->delete_image($event->pdf);
        $event->forceDelete();
        
        return response()->json([
            "success" => "You delete event success"
        ]);
    }
    

    public function delete_image($imagePath){
        try { 
            File::delete($imagePath); 
        } catch (\Throwable $th) {
            //throw $th;
        }
    }
    

    public function sendNewMessage(Request $request)
    {
        // 1. التحقق من البيانات القادمة من الموقع
        
        $validator = Validator::make($request->all(), [
            'user_event_id'   => 'required|array',
            'user_event_id.*'   => 'required|exists:event_users,id',
            'message' => 'required|string', 
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 400);
        } 

        $messageText = "... " . $request->message;
        $event_users = EventUsers::
        whereIn("id", $request->user_event_id)
        ->get();
        $from = Model::
        where("id", $event_users[0]->event_id)
        ->first()?->country_code;
        $settings = Setting::first();
        if($from == "kw"){
            $phone_numer_id = $settings->kw_phone_numer_id2;
            $watts_token = $settings->kw_access_token2;
        }
        else{
            $phone_numer_id = $settings->sa_phone_numer_id2;
            $watts_token = $settings->sa_access_token2;
        }

        foreach ($event_users as $item) {
            $customerPhone = $item->mobile;
             
            // 2. إرسال الرسالة إلى Meta WhatsApp API
            $response = Http::withToken($watts_token)
                ->post('https://graph.facebook.com/v19.0/' . $phone_numer_id . '/messages', [
                    'messaging_product' => 'whatsapp',
                    'recipient_type'    => 'individual',
                    'to'                => $customerPhone,
                    'type'              => 'text',
                    'text'              => [
                        'preview_url' => false,
                        'body'        => $messageText
                    ]
                ]);

            // 3. التعامل مع الرد من Meta
            if ($response->successful()) {
                // استخراج ID الرسالة من رد ميتا (أو إنشاء واحد عشوائي احتياطياً)
                $messageId = $response->json()['messages'][0]['id'] ?? 'sent_' . uniqid();

                // حفظ الرسالة في قاعدة البيانات لظهورها في الشات
                $message = WattsChatModel::create([
                    'phone'         => $customerPhone,
                    'name'          => 'Admin', // أو اسم الموظف الحالي
                    'message'       => $messageText,
                    'is_sent_by_me' => true,    // مهم جداً لتمييز إنك المُرسل
                    'message_id'    => $messageId,
                    "from"          => $from,
                    "event_user_id" => $item->id,
                    "event_id"     => $item->event_id,
                ]);

                // إطلاق الـ Event عشان الشات يتحدث في الـ Frontend (Real-time)
                WattsChatEvent::dispatch($message);
            }

        }

        return response()->json(['status' => 'success', 'data' => $message], 200);
    }

    public function phones_lists(){
        $data = NewSetting::
        select("id", "phone_numer_id", "country_id", "phone_number")
        ->where("status", true)
        ->with("country")
        ->get()
        ->map(function($item){
            return [
                "id" => $item->id,
                "phone_numer_id" => $item->phone_numer_id,
                "phone_number" => $item->phone_number,
                "country_name" => $item?->country?->name ?? null
            ];
        });

        return response()->json([
            "data" => $data
        ]);
    }

    public function employees_list(Request $request)
    {
        $query = User::query()
            ->select(['id', 'name', 'mobile', 'user_type'])
            ->whereIn('user_type', ['employee', 'scan_employee']);

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%$s%")
                    ->orWhere('mobile', 'like', "%$s%");
            });
        }

        $users = $query->orderBy('id', 'desc')->get();

        return response()->json([
            'employee'      => $users->where('user_type', 'employee')->values(),
            'scan_employee' => $users->where('user_type', 'scan_employee')->values(),
        ]);
    }

    public function all_events(Request $request)
    {
        return $this->get_events_paginated($request, 'yes');
    }

    public function support_events(Request $request)
    {
        return $this->get_events_paginated($request, null, false, true);
    }

    public function all_current_events(Request $request)
    { 
        return $this->get_events_paginated($request, 'current');
    }

  	public function all_closed_events(Request $request)
    {
        return $this->get_events_paginated($request, 'no');
    }

    public function all_deleted_events(Request $request)
    {
        return $this->get_events_paginated($request, null, true);
    }

    private function get_events_paginated(Request $request, $isOpen = 'yes', $onlyTrashed = false, $onlySupport = false)
    {
        $validator = Validator::make($request->all(), [
            'country_id'        => 'sometimes|exists:countries,id',
            'assistant_id'      => 'sometimes|nullable|exists:users,id',
            'scan_assistant_id' => 'sometimes|nullable|exists:users,id',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 400);
        } 
        // اللغة
        $lang = $this->get_lang();

        if (!$lang) {
            $lang = 'ar';
            app()->setLocale('ar');
            session()->put('admin_lang', 'ar');
        } else {
            app()->setLocale($lang);
        }

        // بداية الـ query
        if ($onlyTrashed) {
            $query = Model::onlyTrashed();
        } else {
            $query = Model::query();
            if ($isOpen !== null) {
                $query->where('is_open', $isOpen);
            }
        }
        EventSendingTypeService::applyListFilters($query, $request);
        if ($onlySupport) {
            $query->where('employee_support_id', auth()->id());
        } elseif (auth()->check()) {
            $query->where(function ($q) {
                $q->whereNull('employee_support_id')
                  ->orWhere('employee_support_id', '!=', auth()->id());
            });
        }
        $query->with("user:id,name,mobile", "employee:id,name", "scan_employee:id,email,pass", "employee_support:id,name")
            ->select([
                'id','title','address','file','user_id',
                'first_name','last_name','date','time', 'image',
                'assistant_id', 'scan_assistant_id', 'sending_type', 'send_type', 'template_name', 'template_type', 'send_date', 'reminder_at', 'congratulation_msg',
                'is_reply_voice', 'employee_support_id'
            ]);

        if ($request->country_id) {
            $query->where('country_id', $request->country_id);
        }

        if ($request->filled('assistant_id')) {
            $query->where('assistant_id', $request->assistant_id);
        }

        if ($request->filled('scan_assistant_id')) {
            $query->where('scan_assistant_id', $request->scan_assistant_id);
        }

        // ✔️ search
        if ($request->search) {
            $s = $request->search;

            $query->where(function($q) use ($s) {
                $q->where('title', 'like', "%$s%")
                ->orWhere('address', 'like', "%$s%")
                ->orWhere('first_name', 'like', "%$s%")
                ->orWhere('last_name', 'like', "%$s%")
                ->orWhereHas("user", function($q2) use($s){
                    $q2->where("name", "like", "%$s%")
                    ->orWhere('mobile', 'like', "%$s%");
                });
            });
        }

        // ✔️ pagination
        $Item = $query->paginate(20);

        $Item->getCollection()->transform(function ($item) {
            if ($item->scan_employee) {
                $item->setRelation('scan_employee', collect([
                    'id'    => $item->scan_employee->id,
                    'email' => $item->scan_employee->email,
                    'pass'  => $item->scan_employee->pass,
                ]));
            }
            return $item;
        });

        return response()->json([
            "Items" => $Item
        ]);
    }

    public function delete_voice_msgs(Request $request, $id){
        EventVoice::
        where("id", $id)
        ->delete();

        return response()->json([
            "success" => "You delete data success"
        ]);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;
use App\Http\Requests\Pricing as modelRequest;
use App\Http\Controllers\Controller;
use App\Models\Pricing as Model;
use App\Models\Currency;
use Response;
use Illuminate\Support\Facades\Validator;

class PricingController extends Controller
{

    private $view = 'admin.pricing.';
    private $redirect = 'admin/pricing';


    public function get_lang()
    {
        $lang = session()->get('admin_lang');

        if($lang == 'en' && $lang != null) {
            return $lang;
        } else {
            return 'ar';
        }
    }


    public function index()
    {
        $lang = $this->get_lang();

        if($lang == null) {
            $lang = 'ar';app()->setLocale('ar');session()->put('admin_lang','ar');
        }

        $Item = Model::get(['id','en_title','ar_title','users_count','price','description']);
        $currencies = Currency::select("id", "en_name", "ar_name")
        ->get();
        return response()->json([
            "success" => $Item,
            "currencies" => $currencies,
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

        $Item = Model::create($this->gteInput($request,null));
        return response()->json([
            "success" => "You add data success"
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
        $Item = Model::findOrFail($id);
        return response()->json([
            "Item" => $Item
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
        $Item = Model::findOrFail($id);
        return response()->json([
            "Item" => $Item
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
        $Item = Model::findOrFail($id);
        $Item->update($this->gteInput($request,$Item));

        return response()->json([
            "success" => "You update data success"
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
            "success" => "You delete data success"
        ]);
    }

    public function multi_delete(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'items'   => 'required|array',
            'items.*' => 'required|exists:pricing,id',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 400);
        }
        Model::whereIn('id', $request->items)->delete();
        return response()->json(["success" => "You delete data success"]);
    }


    private function gteInput($request, $modelClass)
    {
        $input = $request->only([
            'en_title',
            'ar_title',
            'description',
        ]);

        $input['users_count'] = (int) $request->users_count;

        $prices = [];
        foreach ($request->price as $item) {
            $priceValue = round((float) $item['price'], 2);
            $discountValue = isset($item['discount']) && $item['discount'] !== null && $item['discount'] !== ''
                ? round((float) $item['discount'], 2)
                : 0.0;

            $prices[] = [
                'currency_id' => (int) $item['currency_id'],
                'price'       => $priceValue,
                'discount'    => $discountValue,
                'final_price' => round($priceValue - $discountValue, 2),
            ];
        }

        $input['price'] = $prices;

        return $input;
    }


}

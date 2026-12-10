<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RedeemPoint as modelRequest;
use App\Models\Currency;
use App\Models\RedeemPoint as Model;

class RedeemPointController extends Controller
{
    public function get_lang()
    {
        $lang = session()->get('admin_lang');

        if ($lang == 'en' && $lang != null) {
            return $lang;
        }

        return 'ar';
    }

    /**
     * Fetch the redeem point configuration and available currencies.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $lang = $this->get_lang();

        if ($lang == null) {
            app()->setLocale('ar');
            session()->put('admin_lang', 'ar');
        }

        $Item = Model::first(['id', 'point', 'wallet', 'created_at', 'updated_at']);
        $currencies = Currency::select('id', 'en_name', 'ar_name')->get();

        return response()->json([
            'Item'       => $Item,
            'currencies' => $currencies,
        ]);
    }

    /**
     * Create or update the redeem point configuration.
     *
     * @param  \App\Http\Requests\RedeemPoint  $request
     * @return \Illuminate\Http\Response
     */
    public function upsert(modelRequest $request)
    {
        $data = $this->gteInput($request);
        $Item = Model::first();

        if ($Item) {
            $Item->update($data);
            $message = 'You update data success';
        } else {
            $Item = Model::create($data);
            $message = 'You add data success';
        }

        return response()->json([
            'success' => $message,
            'Item'    => $Item,
        ]);
    }

    private function gteInput($request)
    {
        $wallets = [];
        foreach ($request->wallet as $item) {
            $wallets[] = [
                'mony'        => round((float) $item['mony'], 2),
                'currency_id' => (int) $item['currency_id'],
            ];
        }

        return [
            'point'  => (int) $request->point,
            'wallet' => $wallets,
        ];
    }
}

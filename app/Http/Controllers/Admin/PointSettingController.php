<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PointSetting as Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PointSettingController extends Controller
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
     * Fetch the first point settings record.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index()
    {
        $lang = $this->get_lang();

        if ($lang == null) {
            app()->setLocale('ar');
            session()->put('admin_lang', 'ar');
        }

        $Item = Model::first(['id', 'make_account', 'new_user', 'created_at', 'updated_at']);

        return response()->json([
            'Item' => $Item,
        ]);
    }

    /**
     * Create or update the point settings record.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function upsert(Request $request)
    {
        $lang = $this->get_lang();

        $messages = $lang === 'ar'
            ? [
                'make_account.required' => 'نقاط إنشاء الحساب مطلوبة',
                'make_account.integer'  => 'نقاط إنشاء الحساب يجب أن تكون رقماً صحيحاً',
                'make_account.min'      => 'نقاط إنشاء الحساب يجب أن تكون 0 أو أكثر',
                'new_user.required'     => 'نقاط المستخدم الجديد مطلوبة',
                'new_user.integer'      => 'نقاط المستخدم الجديد يجب أن تكون رقماً صحيحاً',
                'new_user.min'          => 'نقاط المستخدم الجديد يجب أن تكون 0 أو أكثر',
            ]
            : [
                'make_account.required' => 'make_account is required',
                'make_account.integer'  => 'make_account must be an integer',
                'make_account.min'      => 'make_account must be at least 0',
                'new_user.required'     => 'new_user is required',
                'new_user.integer'      => 'new_user must be an integer',
                'new_user.min'          => 'new_user must be at least 0',
            ];

        $validator = Validator::make($request->all(), [
            'make_account' => 'required|integer|min:0',
            'new_user'     => 'required|integer|min:0',
        ], $messages);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'validation error',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $data = [
            'make_account' => (int) $request->make_account,
            'new_user'     => (int) $request->new_user,
        ];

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
}

<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class Users extends FormRequest
{
    public function get_lang()
    {
        $lang = session()->get('admin_lang');
        return ($lang === 'en') ? 'en' : 'ar';
    }

    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        $id = $this->route('user'); 
        switch ($this->method()) {

            case 'GET':
            case 'DELETE':
                return [];

            case 'POST':
                return [
                    'name'        => 'required',
                    'mobile'      => 'required|numeric|unique:users',
                    'mobile_code' => 'required',
                    'password'    => 'required|min:6',
                    'wallet'      => 'nullable|numeric|min:0',
                    'points'      => 'nullable|integer|min:0',
                ];

            case 'PUT':
            case 'PATCH':
                return [
                    'name'        => 'required',
                    'mobile'      => "required|numeric|unique:users,mobile,$id",
                    'mobile_code' => 'required',
                    'wallet'      => 'nullable|numeric|min:0',
                    'points'      => 'nullable|integer|min:0',
                ];

            default:
                return [];
        }
    }

    public function messages()
    {
        $lang = $this->get_lang();
        app()->setLocale($lang);
        session()->put('admin_lang', $lang);

        if ($lang === 'ar') {
            return [
                'name.required'         => 'الأسم مطلوب',
                'name.unique'           => 'الأسم لا يجب أن يحتوي على قيم موجودة مسبقاً',

                'mobile_code.required'  => 'كود الموبايل مطلوب',

                'mobile.required'       => 'رقم الموبايل مطلوب',
                'mobile.numeric'        => 'رقم الموبايل يجب أن يحتوي على أرقام فقط',
                'mobile.unique'         => 'رقم الموبايل مستخدم مسبقاً',

                'email.required'        => 'البريد الإلكتروني مطلوب',
                'email.email'           => 'يجب إدخال بريد إلكتروني صحيح',
                'email.unique'          => 'البريد الإلكتروني مستخدم مسبقاً',

                'password.required'     => 'كلمة المرور مطلوبة',
                'password.min'          => 'كلمة المرور يجب أن تكون 6 أحرف على الأقل',

                'wallet.numeric'        => 'المحفظة يجب أن تكون رقماً',
                'wallet.min'            => 'المحفظة يجب أن تكون 0 أو أكثر',

                'points.integer'        => 'النقاط يجب أن تكون رقماً صحيحاً',
                'points.min'            => 'النقاط يجب أن تكون 0 أو أكثر',
            ];
        }

        return [
            'name.required'        => 'name is required',
            'name.unique'          => 'name must be unique',

            'mobile_code.required' => 'mobile code is required',

            'mobile.required'      => 'mobile is required',
            'mobile.numeric'       => 'mobile must be numeric',
            'mobile.unique'        => 'mobile must be unique',

            'email.required'       => 'email is required',
            'email.email'          => 'email must be a valid email',
            'email.unique'         => 'email must be unique',

            'password.required'    => 'password is required',
            'password.min'         => 'min password is 6 characters',

            'wallet.numeric'       => 'wallet must be numeric',
            'wallet.min'           => 'wallet must be at least 0',

            'points.integer'       => 'points must be an integer',
            'points.min'           => 'points must be at least 0',
        ];
    }

    public function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'message' => 'validation error',
            'errors'  => $validator->errors(),
        ], 400));
    }
}

<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class RedeemPoint extends FormRequest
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
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Decode JSON-string input for wallet if provided as a string.
     */
    protected function prepareForValidation()
    {
        $value = $this->input('wallet');
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $this->merge(['wallet' => $decoded]);
            }
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        switch ($this->method()) {
            case 'GET':
            case 'DELETE':
                return [];

            case 'POST':
            case 'PUT':
            case 'PATCH':
                return [
                    'point'                => 'required|integer|min:1',
                    'wallet'               => 'required|array|min:1',
                    'wallet.*.mony'        => 'required|numeric|min:0',
                    'wallet.*.currency_id' => 'required|exists:currency,id',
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
                'point.required'                => 'عدد النقاط مطلوب',
                'point.integer'                 => 'عدد النقاط يجب أن يكون رقماً صحيحاً',
                'point.min'                     => 'عدد النقاط يجب أن يكون 1 على الأقل',
                'wallet.required'               => 'بيانات المحفظة مطلوبة',
                'wallet.array'                  => 'بيانات المحفظة يجب أن تكون مصفوفة',
                'wallet.min'                    => 'يجب إضافة عنصر واحد على الأقل في المحفظة',
                'wallet.*.mony.required'        => 'المبلغ مطلوب',
                'wallet.*.mony.numeric'         => 'المبلغ يجب أن يكون رقماً',
                'wallet.*.mony.min'             => 'المبلغ يجب أن يكون 0 أو أكثر',
                'wallet.*.currency_id.required' => 'العملة مطلوبة',
                'wallet.*.currency_id.exists'   => 'العملة المختارة غير موجودة',
            ];
        }

        return [
            'point.required'                => 'point is required',
            'point.integer'                 => 'point must be an integer',
            'point.min'                     => 'point must be at least 1',
            'wallet.required'               => 'wallet is required',
            'wallet.array'                  => 'wallet must be an array',
            'wallet.min'                    => 'wallet must have at least 1 item',
            'wallet.*.mony.required'        => 'mony is required',
            'wallet.*.mony.numeric'         => 'mony must be numeric',
            'wallet.*.mony.min'             => 'mony must be at least 0',
            'wallet.*.currency_id.required' => 'currency_id is required',
            'wallet.*.currency_id.exists'   => 'selected currency_id does not exist',
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(
            response()->json([
                'status'  => false,
                'message' => 'validation error',
                'errors'  => $validator->errors(),
            ], 422)
        );
    }
}

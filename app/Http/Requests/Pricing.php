<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class Pricing extends FormRequest
{
    public function get_lang()
    {
        $lang = session()->get('admin_lang');

        if ($lang == 'en' && $lang != null) {
            return $lang;
        } else {
            return 'ar';
        }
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
     * Decode JSON-string inputs for price and description if provided as strings.
     */
    protected function prepareForValidation()
    {
        $merged = [];

        foreach (['price', 'description'] as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $decoded = json_decode($value, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $merged[$field] = $decoded;
                }
            }
        }

        if (!empty($merged)) {
            $this->merge($merged);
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
                    'en_title'            => 'required|string',
                    'ar_title'            => 'required|string',
                    'users_count'         => 'required|integer',
                    'price'               => 'required|array|min:1',
                    'price.*.currency_id' => 'required|exists:currency,id',
                    'price.*.price'       => 'required|numeric|min:0',
                    'price.*.discount'    => 'nullable|numeric|min:0',
                    'description'         => 'required|array|min:1',
                ];

            default:
                return [];
        }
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

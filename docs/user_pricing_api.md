# توثيق APIs الباقات والأسعار للمستخدم (User API)

> **Base URL:** `https://mazoom.online/api/user/package`

---

## ملخص التعديلات (What Changed)
1. **تعديل هيكل `Pricing`**:
   - حذف الحقول المنطقية القديمة (`send_invitation`, `confirm_attendance`, `confirm_apology`, `reminder_before_invitation`, `party_employee`, `attendance_report_after_invitation`, `send_congratulations_after_invitation`, `congratulations_messages`).
   - إبقاء الحقول: `en_title`, `ar_title`, `users_count` (`integer`), `price` (`array` متعددة العملات), `description` (`array`).
2. **تحديد العملة تلقائياً من كود هاتف المستخدم (`PricingCurrencyService`)**:
   - عند جلب الباقات أو سجل التفاوضات للمستخدم المسجل دخوله، يتم أخذ `mobile_code` الخاص بالمستخدم.
   - يتم إزالة الرموز من الطرفين (مثل `+` والمسافات) من `user.mobile_code` ومن `mobile_codes.code`.
   - عند تطابق الكودين يتم استخراج `currency_id` من جدول `mobile_codes`.
   - يتم فلترة مصفوفة `price` في الباقة لإرجاع كائن السعر المطابق لـ `currency_id` فقط (`{currency_id, price, discount, final_price}`), أو `null` إذا لم توجد عملة مطابقة.

---

## التوثيق العام للـ Headers (Authentication)
جميع مسارات `/api/user/package/*` محمية بـ `UserMiddleware` وتتطلب الهيدرز التالية:

| Header | Required | Description |
| :--- | :---: | :--- |
| `token` | نعم | توكن المستخدم من عمود `users.token` (يتم الحصول عليه من `POST /api/login`) |
| `language` | لا (افتراضي `ar`) | لغة النظام (`ar` أو `en`) |
| `Accept` | يُفضّل | `application/json` |

---

## 1. عرض الباقات المتاحة للمستخدم
- **Endpoint:** `GET /api/user/package`
- **Controller:** `App\Http\Controllers\Api\CustomEvent\PackageController@view`

### Query Parameters
| Parameter | Type | Required | Validation | Description |
| :--- | :--- | :---: | :--- | :--- |
| `locale` | string | نعم | `required\|in:en,ar` | لغة العرض |

### شرح العمل
يجلب جميع الباقات من جدول `pricing`، ويستخرج `currency_id` الخاص بالمستخدم المسجل دخوله عن طريق مطابقة `mobile_code` مع `mobile_codes` بعد إزالة الرموز من الطرفين، ثم يرجع كائن `price` الخاص بتلك العملة فقط لكل باقة.

### Response (200 OK)
```json
{
  "packages": [
    {
      "id": 31,
      "en_title": "E2E Test Package",
      "ar_title": "باقة اختبار شاملة",
      "users_count": 150,
      "price": {
        "currency_id": 4,
        "price": 500,
        "discount": 50,
        "final_price": 450
      },
      "description": [
        "دعم فني 24 ساعة",
        "تقارير حضور"
      ]
    }
  ]
}
```

> **ملاحظة:** إذا كان كود هاتف المستخدم غير مرتبط بـ `currency_id` أو لم يكن للباقة سعر لهذه العملة، تكون قيمة `"price": null`.

### Response (400 Bad Request - Validation Error)
```json
{
  "errors": {
    "locale": [
      "The locale field is required."
    ]
  }
}
```

### Response (401 Unauthorized)
```json
{
  "status": false,
  "errNum": "E100",
  "msg": null
}
```

---

## 2. إرسال طلب تفاوض على باقة
- **Endpoint:** `POST /api/user/package/negotaition`
- **Controller:** `App\Http\Controllers\Api\CustomEvent\PackageController@negotaition`

### Body Parameters
| Field | Type | Required | Validation | Description |
| :--- | :--- | :---: | :--- | :--- |
| `package_id` | integer | نعم | `required\|exists:pricing,id` | معرف الباقة من جدول `pricing` |

### Response (200 OK)
```json
{
  "success": "You negotaition success"
}
```

---

## 3. سجل تفاوضات المستخدم
- **Endpoint:** `GET /api/user/package/negotations_history`
- **Controller:** `App\Http\Controllers\Api\CustomEvent\PackageController@negotations_history`

### Query Parameters
| Parameter | Type | Required | Validation | Description |
| :--- | :--- | :---: | :--- | :--- |
| `lang` | string | نعم | `required\|in:en,ar` | لغة عنوان الباقة (`ar_title` أو `en_title`) |

### شرح العمل
يجلب جميع طلبات التفاوض الخاصة بالمستخدم المسجل دخوله، ويرجع `package_price` مفلترة حسب `currency_id` المستخرج من `mobile_code` الخاص بالمستخدم.

### Response (200 OK)
```json
{
  "negotations": [
    {
      "id": 182,
      "status": "pending",
      "title": "باقة اختبار شاملة",
      "package_price": {
        "currency_id": 4,
        "price": 500,
        "discount": 50,
        "final_price": 450
      },
      "created_at": "2026-12-10T19:47:13.000000Z"
    }
  ]
}
```

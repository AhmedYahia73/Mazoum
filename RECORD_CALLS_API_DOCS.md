# توثيق APIs تسجيلات المكالمات (`RecordCall`) — لوحة الأدمن

## 1. الشرح العام
تم إنشاء نظام لإدارة تسجيلات المكالمات (`record_calls`) الخاصة بالمستخدمين تحت صلاحيات الأدمن (`Admin Auth`)، ويشمل:
- ربط كل تسجيل مكالمة بمستخدم (`user_id` مرتبط بجدول `users`).
- إرجاع حقل `call` تلقائياً كـ **رابط كامل (Full URL)** جاهز للاستخدام المباشر في الواجهة الأمامية.
- رفع ملف المكالمة داخل `storage/app/public/record_calls`.
- حذف الملف الفعلي من السيرفر أولاً عند الحذف، ثم حذف السجل من قاعدة البيانات.

### الملفات المرتبطة
| الملف | الوظيفة |
|---|---|
| `database/migrations/2026_12_05_000001_create_record_calls_table.php` | إنشاء جدول `record_calls` (`id`, `user_id`, `call`, `timestamps`). |
| `app/Models/RecordCall.php` | الموديل مع علاقة `user()` و Accessor `getCallAttribute` لإرجاع الرابط الكامل. |
| `app/Models/User.php` | إضافة علاقة `record_calls()` (`hasMany`). |
| `app/Http/Controllers/Admin/RecordCallController.php` | الكنترولر الخاص بـ `fetchByUser`, `store`, `destroy`. |
| `routes/admin.php` | تسجيل مسارات `/admin/record_calls`. |

---

## 2. Headers المشتركة لجميع الطلبات
جميع الـ Endpoints تقع تحت البادئة `/admin` وتمر عبر الـ Middleware: `AuthAdmin:admin`, `Admin_Language`, `auth:sanctum`, `api_in_web`.

```http
Authorization: Bearer {admin_sanctum_token}
Accept: application/json
Accept-Language: ar
```

- في طلبات `GET` و `DELETE`: يفضّل إرسال `Content-Type: application/json`.
- في طلب `POST` (رفع ملف المكالمة): يجب إرسال `Content-Type: multipart/form-data`.

---

## 3. الـ Endpoints

### 3.1 جلب تسجيلات المكالمات لمستخدم محدد (`Fetch by user_id`)
يقوم بجلب جميع تسجيلات المكالمات الخاصة بمستخدم معين مرتبة من الأحدث للأقدم، ويظهر حقل `call` كرابط كامل.

- **Method & URL**: `GET /admin/record_calls/{user_id}`
- **Controller Action**: `App\Http\Controllers\Admin\RecordCallController@fetchByUser`
- **Headers**:
  ```http
  Authorization: Bearer {admin_sanctum_token}
  Accept: application/json
  Accept-Language: ar
  ```
- **Path Parameters**:
  | الاسم | النوع | مطلوب؟ | الوصف |
  |---|---|---|---|
  | `user_id` | `integer` | نعم | رقم معرّف المستخدم (`users.id`). |
- **Query Parameters**: لا يوجد.
- **Body**: لا يوجد.

#### Responses
- **200 OK**:
```json
{
  "status": true,
  "data": [
    {
      "id": 5,
      "user_id": 12,
      "call": "https://example.com/storage/record_calls/k9X2aLmP0qR7tYz.mp3",
      "created_at": "2026-12-05T17:42:00.000000Z",
      "updated_at": "2026-12-05T17:42:00.000000Z"
    },
    {
      "id": 3,
      "user_id": 12,
      "call": "https://example.com/storage/record_calls/a1B2c3D4e5F6g7H.wav",
      "created_at": "2026-12-04T14:10:00.000000Z",
      "updated_at": "2026-12-04T14:10:00.000000Z"
    }
  ]
}
```
*(في حال عدم وجود تسجيلات للمستخدم مع وجود المستخدم نفسه، ترجع `data` كمصفوفة فارغة `[]`)*

- **404 Not Found** (المستخدم غير موجود):
```json
{
  "status": false,
  "message": "User not found"
}
```

---

### 3.2 إضافة / رفع تسجيل مكالمة جديد (`Create`)
يرفع ملف المكالمة إلى السيرفر (`storage/app/public/record_calls`) ويربطه بالمستخدم، ثم يرجع بيانات السجل الجديد مع الرابط الكامل.

- **Method & URL**: `POST /admin/record_calls`
- **Controller Action**: `App\Http\Controllers\Admin\RecordCallController@store`
- **Headers**:
  ```http
  Authorization: Bearer {admin_sanctum_token}
  Accept: application/json
  Content-Type: multipart/form-data
  Accept-Language: ar
  ```
- **Path / Query Parameters**: لا يوجد.
- **Body (`form-data`)**:
  | الحقل | النوع | مطلوب؟ | قواعد التحقق (Validation) | الوصف |
  |---|---|---|---|---|
  | `user_id` | `integer` | نعم | `required\|exists:users,id` | رقم معرّف المستخدم المراد ربط المكالمة به. |
  | `call` | `file` | نعم | `required\|file` | ملف تسجيل المكالمة (مثل `.mp3`, `.wav`, `.m4a`, `.ogg`). |

#### Responses
- **201 Created**:
```json
{
  "status": true,
  "message": "Record call created successfully",
  "data": {
    "user_id": "12",
    "call": "https://example.com/storage/record_calls/k9X2aLmP0qR7tYz.mp3",
    "updated_at": "2026-12-05T17:42:00.000000Z",
    "created_at": "2026-12-05T17:42:00.000000Z",
    "id": 5
  }
}
```

- **422 Unprocessable Entity** (خطأ في البيانات المرسلة):
```json
{
  "status": false,
  "errors": {
    "user_id": [
      "The selected user id is invalid."
    ],
    "call": [
      "The call must be a file."
    ]
  }
}
```

---

### 3.3 حذف تسجيل مكالمة (`Delete`)
يقوم بحذف ملف المكالمة الفعلي من السيرفر (`storage/app/public/record_calls/...`) **أولاً**، ثم يحذف السجل من قاعدة البيانات.

- **Method & URL**: `DELETE /admin/record_calls/{id}`
- **Controller Action**: `App\Http\Controllers\Admin\RecordCallController@destroy`
- **Headers**:
  ```http
  Authorization: Bearer {admin_sanctum_token}
  Accept: application/json
  Accept-Language: ar
  ```
- **Path Parameters**:
  | الاسم | النوع | مطلوب؟ | الوصف |
  |---|---|---|---|
  | `id` | `integer` | نعم | رقم معرّف تسجيل المكالمة (`record_calls.id`). |
- **Query Parameters**: لا يوجد.
- **Body**: لا يوجد.

#### Responses
- **200 OK**:
```json
{
  "status": true,
  "message": "Record call deleted successfully"
}
```

- **404 Not Found** (السجل غير موجود):
```json
{
  "status": false,
  "message": "Record call not found"
}
```

---

## 4. أخطاء المصادقة المشتركة (Auth Errors)
- **401 Unauthorized** (التوكن مفقود أو غير صالح):
```json
{
  "message": "Unauthenticated."
}
```
- **403 Forbidden** / **Redirect** (في حال لم يكن الحساب بصلاحية `admin` أو `employee` مسموح له).

---

## 5. أمثلة سريعة (`cURL`)

### جلب مكالمات المستخدم رقم `12`
```bash
curl -X GET "https://example.com/admin/record_calls/12" \
  -H "Authorization: Bearer YOUR_ADMIN_TOKEN" \
  -H "Accept: application/json"
```

### رفع مكالمة جديدة للمستخدم رقم `12`
```bash
curl -X POST "https://example.com/admin/record_calls" \
  -H "Authorization: Bearer YOUR_ADMIN_TOKEN" \
  -H "Accept: application/json" \
  -F "user_id=12" \
  -F "call=@/path/to/call_recording.mp3"
```

### حذف مكالمة رقم `5`
```bash
curl -X DELETE "https://example.com/admin/record_calls/5" \
  -H "Authorization: Bearer YOUR_ADMIN_TOKEN" \
  -H "Accept: application/json"
```

# توثيق تعديل `is_reply_voice` و `employee_support_id` في Events & Custom Events

---

## 1. شرح التعديل (Overview & Changes)

تمت إضافة الحقلين التاليين إلى كل من **الأحداث العادية (`events`)** و**الأحداث المخصصة (`custom_event`)**:

| الحقل | النوع | القيمة الافتراضية | الوصف |
| --- | --- | --- | --- |
| `is_reply_voice` | `boolean` | `false` | يحدد ما إذا كان الرد الصوتي مفعلاً للحدث أم لا |
| `employee_support_id` | `unsignedBigInteger` (`nullable`) | `null` | مفتاح خارجي مرتبط بجدول `users` (`id`) يحدد موظف الدعم المسؤول عن الحدث |

### الملفات التي تم تعديلها / إنشاؤها:

1. **Migration:**
   - `database/migrations/2026_12_05_000002_add_is_reply_voice_and_employee_support_id_to_events_and_custom_event_tables.php`
   - يضيف `is_reply_voice` (`boolean`, default `false`) و `employee_support_id` (`foreignId` -> `users.id`, `nullable`, `onUpdate('cascade')`, `onDelete('set null')`) إلى جدولي `events` و `custom_event`.

2. **Models (`App\Models\Events` & `App\Models\CustomEvent`):**
   - إضافة `is_reply_voice` و `employee_support_id` إلى `$fillable`.
   - إضافة `'is_reply_voice' => false` في `$attributes` و `'is_reply_voice' => 'boolean'` في `$casts`.
   - إضافة علاقة `employee_support()` (`belongsTo(User::class, 'employee_support_id')`).
   - **تعديل `boot()`:** معاملة `employee_support_id` مثل `assistant_id` للموظف (`auth()->user()->role == 'employee'`) في العرض والتعديل والحذف فقط (وليس عند الإنشاء `creating`):
     - **`addGlobalScope`:** يرى الموظف الأحداث التي يكون فيها `assistant_id = auth()->id()` **أو** `employee_support_id = auth()->id()`.
     - **`updating` و `deleting`:** يُمنع التعديل أو الحذف فقط إذا كان كل من `assistant_id` و `employee_support_id` لا يساويان `auth()->id()`.
     - **`creating`:** عند إنشاء حدث بواسطة موظف، يتم تعيين `assistant_id = auth()->id()` فقط دون تسجيله تلقائياً في `employee_support_id` (يؤخذ من الطلب).

3. **Validation (`App\Http\Requests\Events` & `App\Http\Requests\CustomEvent`):**
   - في حالتي الإضافة (`POST`) والتعديل (`PUT` / `PATCH`):
     - `is_reply_voice`: `required|boolean`
     - `employee_support_id`: `required|exists:users,id`

4. **Controllers (`App\Http\Controllers\Admin\EventsController` & `App\Http\Controllers\Admin\CustomEventController`):**
   - تحديث `gteInput()` لاستقبال وحفظ `is_reply_voice` و `employee_support_id`.
   - تحديث دوال الـ **Fetch** و **Show** لإرجاع `is_reply_voice` و `employee_support_id` مع كائن `employee_support: { id, name }`.

---

## 2. الـ Headers المطلوبة (لجميع الطلبات)

جميع مسارات لوحة التحكم (`/admin/*`) محمية بـ `auth:sanctum`, `AuthAdmin:admin`, `Admin_Language`:

| Header | القيمة | مطلوب؟ | الوصف |
| --- | --- | --- | --- |
| `Authorization` | `Bearer {token}` | نعم | توكن المصادقة (Sanctum) |
| `Accept` | `application/json` | نعم | لاستقبال الرد بصيغة JSON |
| `Content-Type` | `application/json` أو `multipart/form-data` | عند الإرسال | استخدم `multipart/form-data` في `POST` عند رفع ملفات (`image`, `video`, `pdf`, `file`) |

---

## 3. أولاً: Events APIs (`EventsController`)

### 3.1 جلب الأحداث (Fetch)

المسارات المشمولة بالتعديل:
- `GET /admin/events` (`index`)
- `GET /admin/sa-events` (`sa_events`)
- `GET /admin/closed-events` (`closed_events`)
- `GET /admin/current-events` (`current_events`)
- `GET /admin/deleted-events` (`deleted_events`)
- `GET /admin/sa-closed-events` (`sa_closed_events`)
- `GET /admin/sa-current-events` (`sa_current_events`)
- `GET /admin/sa-deleted-events` (`sa_deleted_events`)
- `GET /admin/events/all_events` (`all_events`) — يستثني الأحداث التي `employee_support_id = auth()->id()`
- `GET /admin/events/all_current_events` (`all_current_events`) — يستثني الأحداث التي `employee_support_id = auth()->id()`
- `GET /admin/events/all_closed_events` (`all_closed_events`) — يستثني الأحداث التي `employee_support_id = auth()->id()`
- `GET /admin/events/all_deleted_events` (`all_deleted_events`) — يستثني الأحداث التي `employee_support_id = auth()->id()`

#### Query Params (اختيارية حسب الـ Endpoint):
| Param | النوع | الوصف |
| --- | --- | --- |
| `search` | `string` | بحث بالعنوان، العنوان النصي، الاسم الأول/الأخير، أو اسم/هاتف المستخدم |
| `page` | `integer` | رقم الصفحة (للـ endpoints التي تدعم pagination) |
| `per_page` | `integer` | عدد العناصر في الصفحة (في `sa-events`، الافتراضي `10`) |
| `country_id` | `integer` | فلترة حسب الدولة (`exists:countries,id`) في `all_*_events` |

#### Response Example (`200 OK` — مثال من `GET /admin/events`):
```json
{
  "Items": {
    "current_page": 1,
    "data": [
      {
        "id": 10,
        "title": "حفل زفاف",
        "address": "الكويت",
        "file": "https://example.com/images/file.jpg",
        "user_id": 5,
        "first_name": "أحمد",
        "last_name": "محمد",
        "date": "2026-12-20",
        "time": "20:00",
        "image": "https://example.com/images/img.png",
        "assistant_id": 3,
        "send_type": "image",
        "send_date": "2026-12-19T10:00:00.000000Z",
        "congratulation_msg": true,
        "is_reply_voice": false,
        "employee_support_id": 12,
        "user": {
          "id": 5,
          "name": "أحمد محمد",
          "mobile": "96512345678"
        },
        "employee": {
          "id": 3,
          "name": "موظف المبيعات"
        },
        "employee_support": {
          "id": 12,
          "name": "موظف الدعم"
        }
      }
    ],
    "per_page": 20,
    "total": 1
  }
}
```

---

### 3.2 عرض تفاصيل حدث (Show)

- **Endpoint:** `GET /admin/events/{id}`

#### Path & Query Params:
| Param | المكان | النوع | مطلوب؟ | الوصف |
| --- | --- | --- | --- | --- |
| `id` | Path | `integer` | نعم | معرف الحدث |
| `event_user_id` | Query | `integer` | لا | معرف مدعو معين لجلب الـ `actions` الخاصة به |

#### Response Example (`200 OK`):
```json
{
  "Item": {
    "id": 10,
    "title": "حفل زفاف",
    "address": "الكويت",
    "user_id": 5,
    "assistant_id": 3,
    "is_reply_voice": true,
    "employee_support_id": 12,
    "congratulation_msg": true,
    "employee_support": {
      "id": 12,
      "name": "موظف الدعم"
    }
  },
  "event_users": [],
  "event_user": null,
  "actions": null
}
```

---

### 3.3 إضافة حدث جديد (Add / Store)

- **Endpoint:** `POST /admin/events`

#### Body (`multipart/form-data` أو `application/json`):
| الحقل | النوع | القواعد (Validation) | الوصف |
| --- | --- | --- | --- |
| `is_reply_voice` | `boolean` | `required\|boolean` | تفعيل/تعطيل الرد الصوتي (`true`/`false` أو `1`/`0`) |
| `employee_support_id` | `integer` | `required\|exists:users,id` | معرف موظف الدعم من جدول `users` |
| `country_id` | `integer` | `required\|exists:countries,id` | معرف الدولة |
| `user_id` | `integer` | `required\|exists:users,id` | معرف صاحب الحدث |
| `title` | `string` | `required\|string` | عنوان الحدث |
| `address` | `string` | `required\|string` | موقع/عنوان الحدث |
| `date` | `string` | `required\|date\|date_format:Y-m-d` | تاريخ الحدث |
| `time` | `string` | `required` | وقت الحدث |
| `showing_qr` | `string` | `required` | إظهار QR |
| `sending_type` | `string` | `required\|in:old_send,new_send,not_available` | نوع الإرسال |
| `resend_qr` | `boolean` | `required\|boolean` | إعادة إرسال QR |
| `text_color` | `string` | `required` | لون النص |
| `phone_setting_id` | `integer` | `required\|exists:new_settings,id` | إعداد الهاتف |
| `assistant_id` | `integer` | `sometimes\|exists:users,id` | الموظف المسؤول |
| `scan_assistant_id` | `integer` | `nullable\|exists:users,id` | موظف المسح |
| `congratulation_msg` | `boolean` | `sometimes\|boolean` | رسائل التهنئة |
| `file` / `image` / `video` / `pdf` | `file` | `nullable` | مرفقات الحدث |

#### Response Example (`200 OK`):
```json
{
  "success": "You add data success",
  "email": "employee1234@mazoom.online",
  "password": "1234567"
}
```

---

### 3.4 تعديل حدث (Edit / Update)

- **Endpoint:** `POST /admin/events/{id}` (أو `PUT/PATCH /admin/events/{id}` في حال عدم وجود ملفات)

#### Path Params:
| Param | النوع | مطلوب؟ | الوصف |
| --- | --- | --- | --- |
| `id` | `integer` | نعم | معرف الحدث |

#### Body:
نفس حقول الإضافة، مع اشتراط:
- `is_reply_voice`: `required|boolean`
- `employee_support_id`: `required|exists:users,id`
- وبقية حقول التعديل المطلوبة في `App\Http\Requests\Events` (`name_qr`, `number_qr`, `qr_height`, `qr_width`, `qr_x`, `qr_y`, `image_height`, `image_width`, إلخ).

#### Response Example (`200 OK`):
```json
{
  "success": "You update data success"
}
```

---

## 4. ثانياً: Custom Events APIs (`CustomEventController`)

### 4.1 جلب الأحداث المخصصة (Fetch)

المسارات:
- `GET /admin/custom_events` (`index`) — يستثني الأحداث التي `employee_support_id = auth()->id()`
- `GET /admin/custom_events/deleted_custom_events` (`deleted_custom_events`) — يستثني الأحداث التي `employee_support_id = auth()->id()`

#### Query Params:
| Param | النوع | الوصف |
| --- | --- | --- |
| `search` | `string` | بحث في `title` أو `address` |
| `page` | `integer` | رقم الصفحة (`15` عنصر في الصفحة) |

#### Response Example (`200 OK`):
```json
{
  "Item": {
    "current_page": 1,
    "data": [
      {
        "id": 25,
        "title": "مناسبة خاصة",
        "user_id": 8,
        "address": "الرياض",
        "date": "2026-12-25",
        "time": "19:00",
        "congratulation_msg": true,
        "is_reply_voice": true,
        "employee_support_id": 12,
        "map": "https://www.google.com/maps?q=24.7136,46.6753",
        "video_url": null,
        "user": {
          "id": 8,
          "name": "خالد علي"
        },
        "employee_support": {
          "id": 12,
          "name": "موظف الدعم"
        }
      }
    ],
    "per_page": 15,
    "total": 1
  }
}
```

---

### 4.2 عرض تفاصيل حدث مخصص (Show)

- **Endpoint:** `GET /admin/custom_events/{id}`

#### Path Params:
| Param | النوع | مطلوب؟ | الوصف |
| --- | --- | --- | --- |
| `id` | `integer` | نعم | معرف الحدث المخصص |

#### Response Example (`200 OK`):
```json
{
  "Item": {
    "id": 25,
    "title": "مناسبة خاصة",
    "user_id": 8,
    "address": "الرياض",
    "date": "2026-12-25",
    "time": "19:00",
    "congratulation_msg": true,
    "is_reply_voice": true,
    "employee_support_id": 12,
    "map": "https://www.google.com/maps?q=24.7136,46.6753",
    "video_url": null,
    "employee_support": {
      "id": 12,
      "name": "موظف الدعم"
    }
  }
}
```

---

### 4.3 إضافة حدث مخصص (Add / Store)

- **Endpoint:** `POST /admin/custom_events`

#### Body (`multipart/form-data` أو `application/json`):
| الحقل | النوع | القواعد (Validation) | الوصف |
| --- | --- | --- | --- |
| `is_reply_voice` | `boolean` | `required\|boolean` | تفعيل/تعطيل الرد الصوتي |
| `employee_support_id` | `integer` | `required\|exists:users,id` | معرف موظف الدعم |
| `title` | `string` | `required` | عنوان الحدث |
| `user_id` | `integer` | `required` | معرف المستخدم |
| `address` | `string` | `required` | العنوان |
| `date` | `string` | `required\|date\|date_format:Y-m-d` | التاريخ |
| `time` | `string` | `required` | الوقت |
| `pdf_bottom` | `numeric` | `required\|numeric` | موضع البيانات في PDF |
| `name_qr` | `boolean` | `required\|boolean` | إظهار الاسم على QR |
| `number_qr` | `boolean` | `required\|boolean` | إظهار الرقم على QR |
| `lat` | `numeric` | `required\|numeric` | خط العرض |
| `lng` | `numeric` | `required\|numeric` | خط الطول |
| `send_type` | `string` | `required\|in:all,watts,msg` | نوع الإرسال |
| `text_color` | `string` | `required` | لون النص |
| `show_data_pdf` | `boolean` | `required\|boolean` | عرض البيانات في PDF |
| `pdf` | `file\|string` | `required` | ملف PDF |
| `congratulation_msg` | `boolean` | `sometimes\|boolean` | رسائل التهنئة |

#### Response Example (`200 OK`):
```json
{
  "success": "تم تخزين البيانات بنجاح"
}
```

---

### 4.4 تعديل حدث مخصص (Edit / Update)

- **Endpoint:** `POST /admin/custom_events/{id}` (أو `PUT/PATCH /admin/custom_events/{id}`)

#### Path Params:
| Param | النوع | مطلوب؟ | الوصف |
| --- | --- | --- | --- |
| `id` | `integer` | نعم | معرف الحدث المخصص |

#### Body:
نفس الحقول المطلوبة في الإضافة مع اشتراط:
- `is_reply_voice`: `required|boolean`
- `employee_support_id`: `required|exists:users,id`

#### Response Example (`200 OK`):
```json
{
  "success": "تم تحديث البيانات بنجاح"
}
```

---

## 5. مثال على خطأ التحقق (Validation Error `422 Unprocessable Entity`)

في حال عدم إرسال `is_reply_voice` أو `employee_support_id` أو إرسال قيمة غير صالحة:

```json
{
  "status": false,
  "message": "Validation Error",
  "errors": {
    "is_reply_voice": [
      "The is reply voice field is required."
    ],
    "employee_support_id": [
      "The employee support id field is required."
    ]
  }
}
```
*(ملاحظة: في `CustomEvent` تكون قيمة `message` هي `"validation error"`).*

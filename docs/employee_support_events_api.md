# توثيق APIs أحداث موظف الدعم (`employee_support_id`)

---

## 1. شرح عام (Overview)

تم إنشاء **2 API Endpoints** جديدة لإرجاع الأحداث المسندة إلى المستخدم المسجل حالياً كـ **موظف دعم** فقط (`where('employee_support_id', auth()->id())`)، وذلك عكس الـ Endpoints الأساسية (`events/all_events` و `custom_events`) التي تستثني الأحداث التي يكون فيها `employee_support_id = auth()->id()`.

### مقارنة سريعة:

| النوع | الـ Endpoint الأساسي (يستثني الدعم) | الـ Endpoint الجديد (أحداث الدعم فقط) | Controller Method |
| --- | --- | --- | --- |
| الأحداث العادية (`events`) | `GET /admin/events/all_events` | `GET /admin/events/support_events` | `EventsController@support_events` |
| الأحداث المخصصة (`custom_event`) | `GET /admin/custom_events` | `GET /admin/custom_events/support_custom_events` | `CustomEventController@support_custom_events` |

> **ملاحظة:**
> - الـ Global Scope في موديلات `Events` و `CustomEvent` يسمح للموظف (`role = employee`) برؤية الأحداث التي يكون فيها `assistant_id = auth()->id()` أو `employee_support_id = auth()->id()`.
> - عند استدعاء الـ Endpoints الجديدة، يتم تطبيق شرط صريح إضافي:
>   ```php
>   ->where('employee_support_id', auth()->id())
>   ```
>   مما يضمن إرجاع الأحداث التي يكون فيها المستخدم الحالي هو `employee_support_id` فقط.

---

## 2. الـ Headers المطلوبة (لجميع الطلبات)

جميع مسارات لوحة التحكم (`/admin/*`) محمية بـ Middleware: `AuthAdmin:admin`, `Admin_Language`, `auth:sanctum`, `api_in_web`.

| Header | القيمة | مطلوب؟ | الوصف |
| --- | --- | --- | --- |
| `Authorization` | `Bearer {token}` | نعم | توكن المصادقة (Sanctum) الناتج عن تسجيل الدخول (`POST /api/login_admin`) |
| `Accept` | `application/json` | نعم | لاستقبال الرد بصيغة JSON |

---

## 3. أولاً: أحداث موظف الدعم العادية (`Events`)

### Endpoint
- **Method:** `GET`
- **URL:** `/admin/events/support_events`
- **Controller:** `App\Http\Controllers\Admin\EventsController@support_events`

### الشرح
يجلب الأحداث العادية المفتوحة (`is_open = 'yes'`) وغير المحذوفة، بشرط أن يكون `employee_support_id = auth()->id()`، مع العلاقات:
- `user:id,name,mobile`
- `employee:id,name`
- `scan_employee:id,email,pass`
- `employee_support:id,name`

ويدعم البحث والفلترة بالدولة والـ Pagination (20 عنصر في الصفحة).

### Request Body
- **لا يوجد** (طلب `GET`).

### Query Params (اختيارية)

| Param | النوع | القواعد (Validation) | الوصف |
| --- | --- | --- | --- |
| `search` | `string` | `nullable` | بحث جزئي (`LIKE`) في `title`، `address`، `first_name`، `last_name`، أو في `user.name` و `user.mobile` |
| `country_id` | `integer` | `sometimes\|exists:countries,id` | فلترة الأحداث حسب الدولة |
| `page` | `integer` | `nullable` | رقم الصفحة (افتراضي `1`، عدد العناصر `20` في الصفحة) |

### Response (`200 OK`)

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
        "scan_assistant_id": 7,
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
        "scan_employee": {
          "id": 7,
          "email": "scan@mazoom.online",
          "pass": "123456"
        },
        "employee_support": {
          "id": 12,
          "name": "موظف الدعم"
        }
      }
    ],
    "first_page_url": "https://example.com/admin/events/support_events?page=1",
    "from": 1,
    "last_page": 1,
    "last_page_url": "https://example.com/admin/events/support_events?page=1",
    "next_page_url": null,
    "path": "https://example.com/admin/events/support_events",
    "per_page": 20,
    "prev_page_url": null,
    "to": 1,
    "total": 1
  }
}
```

### Error Responses
- **`400 Bad Request`** (عند إرسال `country_id` غير موجود في جدول `countries`):
  ```json
  {
    "errors": {
      "country_id": [
        "The selected country id is invalid."
      ]
    }
  }
  ```
- **`401 Unauthorized`** (عند غياب أو عدم صلاحية التوكن):
  ```json
  {
    "message": "Unauthenticated."
  }
  ```

---

## 4. ثانياً: أحداث موظف الدعم المخصصة (`Custom Events`)

### Endpoint
- **Method:** `GET`
- **URL:** `/admin/custom_events/support_custom_events`
- **Controller:** `App\Http\Controllers\Admin\CustomEventController@support_custom_events`

### الشرح
يجلب الأحداث المخصصة غير المحذوفة بشرط أن يكون `employee_support_id = auth()->id()`، مع العلاقات:
- `user:id,name`
- `employee_support:id,name`

ويدعم البحث والـ Pagination (15 عنصر في الصفحة) بنفس بنية `GET /admin/custom_events`.

### Request Body
- **لا يوجد** (طلب `GET`).

### Query Params (اختيارية)

| Param | النوع | الوصف |
| --- | --- | --- |
| `search` | `string` | بحث جزئي (`LIKE`) في `title` أو `address` |
| `page` | `integer` | رقم الصفحة (افتراضي `1`، عدد العناصر `15` في الصفحة) |

### Response (`200 OK`)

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
    "first_page_url": "https://example.com/admin/custom_events/support_custom_events?page=1",
    "from": 1,
    "last_page": 1,
    "last_page_url": "https://example.com/admin/custom_events/support_custom_events?page=1",
    "next_page_url": null,
    "path": "https://example.com/admin/custom_events/support_custom_events",
    "per_page": 15,
    "prev_page_url": null,
    "to": 1,
    "total": 1
  }
}
```

### Error Responses
- **`401 Unauthorized`** (عند غياب أو عدم صلاحية التوكن):
  ```json
  {
    "message": "Unauthenticated."
  }
  ```

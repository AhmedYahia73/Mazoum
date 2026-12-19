# Event Chat & Memories API Documentation

توثيق تفصيلي لـ APIs الشات والذكريات الخاصة بفعاليات الزوار (المدعوين):
- `App\Http\Controllers\Api\CustomEvent\ChatController`
- `App\Http\Controllers\Api\CustomEvent\MemoryController`

---

## ملاحظات عامة

- **Base URL:** `{BASE_URL}/api`
- **Authentication:** جميع الـ Endpoints في هذا الملف **عامة (Public)** ولا تتطلب `Authorization` Header (تم استثناؤها من `auth`, `IsUser`, `CheckUserToken`, `checkPassword`, `CheckLang`, `throttle`).
- **Headers الافتراضية:**
  - `Accept: application/json`
  - عند رفع ملفات (صور): `Content-Type: multipart/form-data`

### مرجع سريع لقيمة `{id}` في كل رابط

| Method | Endpoint | قيمة `{id}` المطلوبة | الجدول / العمود | مثال |
| :--- | :--- | :--- | :--- | :--- |
| `GET` | `/api/user/chat/voice_msgs/{id}` | **`event_user_id`** (الـ ID الرقمي للمدعو) | `event_voices.event_user_id` | `55` |
| `GET` | `/api/user/chat/event_code_msgs/{id}` | **`code`** (الكود الفريد للمدعو - 6 حروف/أرقام) | `event_users.code` | `a4k9x2` |
| `GET` | `/api/user/chat/event_msgs/{id}` | **`event_user_id`** (الـ ID الرقمي للمدعو) | `event_users.id` | `55` |
| `GET` | `/api/user/chat/event_msg_vistor_read/{id}` | **`event_user_id`** (الـ ID الرقمي للمدعو) | `event_chat.event_user_id` | `55` |
| `GET` | `/api/user/memories/memories/{id}` | **`uu_id`** (الـ UUID الخاص بالـ QR Code) | `qr_code.uu_id` | `550e8400-e29b-41d4-a716-446655440000` |

---

## القسم الأول: ChatController (`/api/user/chat`)

### 1. جلب الرسائل الصوتية للمدعو

- **Method & URL:** `GET /api/user/chat/voice_msgs/{id}`
- **Controller:** `ChatController@voice_msgs`
- **الشرح:** يجلب قائمة الرسائل الصوتية (`EventVoice`) المرتبطة بمدعو معين بنظام Pagination (15 عنصر في كل صفحة).

#### Headers
```http
Accept: application/json
```

#### Path Parameters
| الاسم | النوع | مطلوب؟ | الوصف |
| :--- | :--- | :--- | :--- |
| `id` | `integer` | نعم | **`event_user_id`** — الرقم التعريفي (`id`) للمدعو في جدول `event_users`. |

#### Query Parameters
| الاسم | النوع | مطلوب؟ | الافتراضي | الوصف |
| :--- | :--- | :--- | :--- | :--- |
| `page` | `integer` | لا | `1` | رقم الصفحة للـ Pagination. |

#### Body
لا يوجد.

#### Response (`200 OK`)
```json
{
  "event_voice": {
    "current_page": 1,
    "data": [
      {
        "id": 12,
        "voice": "https://your-domain.com/storage/voices/sample.mp3"
      }
    ],
    "first_page_url": "https://your-domain.com/api/user/chat/voice_msgs/55?page=1",
    "from": 1,
    "last_page": 1,
    "last_page_url": "https://your-domain.com/api/user/chat/voice_msgs/55?page=1",
    "links": [
      {
        "url": null,
        "label": "&laquo; Previous",
        "active": false
      },
      {
        "url": "https://your-domain.com/api/user/chat/voice_msgs/55?page=1",
        "label": "1",
        "active": true
      },
      {
        "url": null,
        "label": "Next &raquo;",
        "active": false
      }
    ],
    "next_page_url": null,
    "path": "https://your-domain.com/api/user/chat/voice_msgs/55",
    "per_page": 15,
    "prev_page_url": null,
    "to": 1,
    "total": 1
  }
}
```

---

### 2. جلب محادثة المدعو عن طريق الكود (`code`)

- **Method & URL:** `GET /api/user/chat/event_code_msgs/{id}`
- **Controller:** `ChatController@event_code_msgs`
- **الشرح:** يجلب جميع رسائل الشات الخاصة بالمدعو + تفاصيل المناسبة + بيانات المدعو + `event_user_id` باستخدام الكود الفريد للمدعو (`code`). يُستخدم عند فتح رابط الشات بالكود، ويُرجع `event_user_id` لاستخدامه في باقي Endpoints الشات (إرسال الرسائل، تعليمها كمقروءة، الرسائل الصوتية).

#### Headers
```http
Accept: application/json
```

#### Path Parameters
| الاسم | النوع | مطلوب؟ | الوصف |
| :--- | :--- | :--- | :--- |
| `id` | `string` | نعم | **`code`** — الكود الفريد للمدعو في جدول `event_users` (6 حروف/أرقام صغيرة مثل `a4k9x2`). |

#### Query Parameters / Body
لا يوجد.

#### Response (`200 OK`)
```json
{
  "chat": [
    {
      "id": 101,
      "msg": "ألف مبروك!",
      "image": "https://your-domain.com/storage/custom_chat/photo.jpg",
      "is_read": 0,
      "user_sent": 0,
      "date": "2026-12-19",
      "time": "08:30:15 PM"
    }
  ],
  "event": {
    "id": 10,
    "title": "حفل زفاف",
    "date": "2026-12-25",
    "time": "08:00 PM",
    "address": "الرياض",
    "image": "https://your-domain.com/...",
    "congratulation_msg": true,
    "is_reply_voice": false
  },
  "event_user": {
    "id": 55,
    "event_id": 10,
    "uu_id": "550e8400-e29b-41d4-a716-446655440000",
    "name": "أحمد محمد",
    "mobile": "501234567",
    "code": "a4k9x2",
    "event": {
      "id": 10,
      "title": "حفل زفاف"
    }
  },
  "event_user_id": 55
}
```

> **توضيح حقول `chat`:**
> - `user_sent`: `1` (`true`) = مرسلة من صاحب المناسبة، `0` (`false`) = مرسلة من المدعو/الزائر.
> - `is_read`: `1` (`true`) = مقروءة، `0` (`false`) = غير مقروءة.
> - `image`: رابط الصورة الكامل أو `null` في حال عدم وجود صورة.

#### Error Response (`404 Not Found`)
يتم إرجاع `404` إذا لم يوجد مدعو بهذا الـ `code`.

---

### 3. جلب محادثة المدعو عن طريق `event_user_id`

- **Method & URL:** `GET /api/user/chat/event_msgs/{id}`
- **Controller:** `ChatController@event_msgs`
- **الشرح:** يجلب جميع رسائل الشات + تفاصيل المناسبة + بيانات المدعو باستخدام الـ `id` الرقمي للمدعو مباشرة.

#### Headers
```http
Accept: application/json
```

#### Path Parameters
| الاسم | النوع | مطلوب؟ | الوصف |
| :--- | :--- | :--- | :--- |
| `id` | `integer` | نعم | **`event_user_id`** — الرقم التعريفي (`id`) للمدعو في جدول `event_users`. |

#### Query Parameters / Body
لا يوجد.

#### Response (`200 OK`)
```json
{
  "chat": [
    {
      "id": 101,
      "msg": "أهلاً بك في الحفل",
      "image": null,
      "is_read": 1,
      "user_sent": 1,
      "date": "2026-12-19",
      "time": "08:30:15 PM"
    }
  ],
  "event": {
    "id": 10,
    "title": "حفل زفاف"
  },
  "event_user": {
    "id": 55,
    "event_id": 10,
    "name": "أحمد محمد",
    "code": "a4k9x2",
    "event": {
      "id": 10,
      "title": "حفل زفاف"
    }
  }
}
```

#### Error Response (`404 Not Found`)
يتم إرجاع `404` إذا كان `event_user_id` غير موجود.

---

### 4. تعليم رسائل الشات كمقروءة (للزائر)

- **Method & URL:** `GET /api/user/chat/event_msg_vistor_read/{id}`
- **Controller:** `ChatController@event_msg_vistor_read`
- **الشرح:** يقوم بتحديث حالة القراءة `is_read = true` لجميع الرسائل المرتبطة بالمدعو (`event_user_id`) والتي فيها `user_sent = false`.

#### Headers
```http
Accept: application/json
```

#### Path Parameters
| الاسم | النوع | مطلوب؟ | الوصف |
| :--- | :--- | :--- | :--- |
| `id` | `integer` | نعم | **`event_user_id`** — الرقم التعريفي (`id`) للمدعو في جدول `event_users`. |

#### Query Parameters / Body
لا يوجد.

#### Response (`200 OK`)
```json
{
  "success": "You read msg success"
}
```

---

### 5. إرسال رسالة من المدعو/الزائر

- **Method & URL:** `POST /api/user/chat/event_user_send_event_msg`
- **Controller:** `ChatController@event_user_send_event_msg`
- **الشرح:** يرسل رسالة نصية أو صورة (أو كليهما) من المدعو (`user_sent = false`, `is_read = false`) ويقوم ببث الرسالة فوراً (Real-time Broadcast) عبر `ChatEvent` على القناة العامة `chat.{event_user_id}` باسم الحدث `chat_event`.

#### Headers
```http
Accept: application/json
Content-Type: multipart/form-data
```
*(يمكن استخدام `Content-Type: application/json` إذا كانت الرسالة نصية فقط بدون صورة).*

#### Path / Query Parameters
لا يوجد.

#### Body (`multipart/form-data`)
| الحقل | النوع | مطلوب؟ | الوصف |
| :--- | :--- | :--- | :--- |
| `event_user_id` | `integer` | نعم | الرقم التعريفي (`id`) للمدعو — يجب أن يكون موجوداً في جدول `event_users`. |
| `msg` | `string` | اختياري* | نص الرسالة. |
| `image` | `file` | اختياري* | ملف صورة (يُرفع في `storage/app/public/custom_chat`). |

> **قواعد التحقق (Business Rules):**
> 1. يجب إرسال `msg` أو `image` على الأقل (لا يمكن تركهما فارغين معاً).
> 2. الحد الأقصى لعدد الصور المسموح للمدعو بإرسالها في الشات هو **صورتان (2)** فقط.

#### Response (`200 OK`)
```json
{
  "success": "You send msg success"
}
```

#### Error Responses (`400 Bad Request`)
- خطأ Validation (مثلاً `event_user_id` مفقود أو غير موجود):
```json
{
  "errors": {
    "event_user_id": [
      "The selected event user id is invalid."
    ]
  }
}
```
- عدم إرسال نص ولا صورة:
```json
{
  "errors": "you must enter msg or image"
}
```
- تجاوز الحد الأقصى للصور (صورتين):
```json
{
  "errors": "you have limit images 2"
}
```

---

## القسم الثاني: MemoryController (`/api/user/memories`)

### 6. جلب صور الذكريات (Memories) عبر الـ QR

- **Method & URL:** `GET /api/user/memories/memories/{id}`
- **Controller:** `MemoryController@memories`
- **الشرح:** يبحث في جدول `qr_code` باستخدام `uu_id`، يتحقق من وجود المناسبة المرتبطة به، ثم يعيد جميع صور الذكريات التي رفعها المدعو + بيانات المناسبة + `event_user_id` (المطلوب عند رفع صور جديدة عبر `/send_memories`).

#### Headers
```http
Accept: application/json
```

#### Path Parameters
| الاسم | النوع | مطلوب؟ | الوصف |
| :--- | :--- | :--- | :--- |
| `id` | `string` | نعم | **`uu_id`** — الـ UUID الخاص بكود الـ QR في جدول `qr_code` (وليس `event_user_id` ولا `code`). |

#### Query Parameters / Body
لا يوجد.

#### Response (`200 OK`)
```json
{
  "memories": [
    {
      "id": 10,
      "image_url": "https://your-domain.com/storage/events/memories/img1.jpg",
      "date": "2026-12-19",
      "time": "09:15:00 PM"
    }
  ],
  "event": {
    "id": 10,
    "title": "حفل زفاف",
    "date": "2026-12-25",
    "time": "08:00 PM",
    "address": "الرياض"
  },
  "event_user_id": 55
}
```

#### Error Response (`400 Bad Request`)
إذا كان `uu_id` غير موجود أو المناسبة غير موجودة/محذوفة:
```json
{
  "errors": "QR is expired"
}
```

---

### 7. رفع صور ذكريات جديدة (Send Memories)

- **Method & URL:** `POST /api/user/memories/send_memories`
- **Controller:** `MemoryController@send_memories`
- **الشرح:** يرفع صورة أو عدة صور معاً ويحفظها في `storage/app/public/events/memories` ثم يربطها بالمدعو (`event_user_id`) والمناسبة (`event_id`).

#### Headers
```http
Accept: application/json
Content-Type: multipart/form-data
```

#### Path / Query Parameters
لا يوجد.

#### Body (`multipart/form-data`)
| الحقل | النوع | مطلوب؟ | الوصف |
| :--- | :--- | :--- | :--- |
| `event_user_id` | `integer` | نعم | الرقم التعريفي (`id`) للمدعو من جدول `event_users` (يمكن الحصول عليه من Response الخاص بـ `GET /api/user/memories/memories/{uu_id}`). |
| `images[]` | `array<file>` | نعم | مصفوفة ملفات صور (`required \| array` وكل عنصر `required \| image`). في FormData يتم إرسالها بالمفتاح `images[]` أو `images[0]`, `images[1]`. |

#### Response (`200 OK`)
```json
{
  "success": "You add data success"
}
```

#### Error Response (`400 Bad Request`)
```json
{
  "errors": {
    "event_user_id": [
      "The event user id field is required."
    ],
    "images": [
      "The images field is required."
    ],
    "images.0": [
      "The images.0 must be an image."
    ]
  }
}
```

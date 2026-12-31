# Portfolios, Mazoum Services & Public APIs Documentation

توثيق كامل لجميع نقاط النهاية (Endpoints) الخاصة بـ:
1. **سابقة الأعمال (`portfolios`)** — Admin CRUD + Public API
2. **خدمات معزوم (`mazoum_services`)** — Admin CRUD + Public API (`show_data = true`)
3. **صور النقاط (`point_images`)** — Public API

---

## Headers العامة

### 1. طلبات الأدمن (`routes/admin.php`)
- **Authentication:** مطلوب تسجيل دخول الأدمن عبر Sanctum Token.

| Header | القيمة | إجباري |
|---|---|---|
| `Authorization` | `Bearer {ADMIN_TOKEN}` | نعم |
| `Accept` | `application/json` | نعم |
| `Content-Type` | `multipart/form-data` (عند رفع ملفات في `POST` / `PUT`) | عند رفع ملف |

### 2. الطلبات العامة بدون Auth (`routes/api.php`)
- **Authentication:** لا يوجد (Public).

| Header | القيمة | إجباري |
|---|---|---|
| `Accept` | `application/json` | نعم |

---

# القسم الأول: سابقة الأعمال — Admin CRUD (`portfolios`)

- **Base URL:** `{BASE_URL}/admin/portfolios`

## 1. عرض كل سابقة الأعمال (List Portfolios)

- **API:** `GET /admin/portfolios`
- **Route Name:** `admin.portfolios.index`
- **الشرح:** يرجع قائمة بجميع عناصر سابقة الأعمال مرتبة تصاعديًا حسب `id` مع الرابط الكامل لكل لوجو (`logo_url`).
- **Headers:** `Authorization`, `Accept`
- **Params:** لا يوجد
- **Body:** لا يوجد

### Response (`200 OK`)
```json
{
  "status": true,
  "portfolios": [
    {
      "id": 1,
      "name": "Company A",
      "logo": "portfolios/abc123.png",
      "logo_url": "https://your-domain.com/storage/portfolios/abc123.png",
      "link": "https://companya.com",
      "created_at": "2026-12-31T00:00:00.000000Z",
      "updated_at": "2026-12-31T00:00:00.000000Z"
    }
  ]
}
```

---

## 2. عرض عنصر واحد (Show Portfolio)

- **API:** `GET /admin/portfolios/{id}`
- **Route Name:** `admin.portfolios.show`
- **الشرح:** يرجع بيانات عنصر واحد من سابقة الأعمال حسب `id`.
- **Headers:** `Authorization`, `Accept`
- **Path Params:**

| Param | النوع | إجباري | الوصف |
|---|---|---|---|
| `id` | `integer` | نعم | معرّف العنصر في جدول `portfolios` |

- **Body:** لا يوجد

### Response (`200 OK`)
```json
{
  "status": true,
  "portfolio": {
    "id": 1,
    "name": "Company A",
    "logo": "portfolios/abc123.png",
    "logo_url": "https://your-domain.com/storage/portfolios/abc123.png",
    "link": "https://companya.com",
    "created_at": "2026-12-31T00:00:00.000000Z",
    "updated_at": "2026-12-31T00:00:00.000000Z"
  }
}
```

### Error Response (`404 Not Found`)
```json
{
  "status": false,
  "message": "Portfolio not found"
}
```

---

## 3. إضافة عنصر جديد (Create Portfolio)

- **API:** `POST /admin/portfolios`
- **Route Name:** `admin.portfolios.store`
- **الشرح:** يرفع ملف اللوجو داخل `storage/app/public/portfolios` ويحفظ بيانات العنصر، ويرجع `logo_url` كرابط مباشر.
- **Headers:** `Authorization`, `Accept`, `Content-Type: multipart/form-data`
- **Params:** لا يوجد
- **Body (`form-data`):**

| Field | النوع | إجباري | القيود | الوصف |
|---|---|---|---|---|
| `logo` | `file` | نعم | `image`, `mimes:jpeg,png,jpg,gif,webp,svg`, `max:5120` (5MB) | صورة اللوجو |
| `name` | `string` | لا | `nullable`, `max:255` | اسم العميل أو الشركة |
| `link` | `string` | لا | `nullable`, `url`, `max:500` | رابط موقع العميل (اختياري) |

### Response (`201 Created`)
```json
{
  "status": true,
  "message": "You add data success",
  "portfolio": {
    "id": 2,
    "name": "Company B",
    "logo": "portfolios/xyz789.png",
    "logo_url": "https://your-domain.com/storage/portfolios/xyz789.png",
    "link": "https://companyb.com",
    "created_at": "2026-12-31T00:05:00.000000Z",
    "updated_at": "2026-12-31T00:05:00.000000Z"
  }
}
```

### Error Response (`422 Unprocessable Entity`)
```json
{
  "status": false,
  "message": "validation error",
  "errors": {
    "logo": [
      "The logo field is required."
    ]
  }
}
```

---

## 4. تعديل عنصر (Update Portfolio)

- **API:** `POST /admin/portfolios/{id}` أو `PUT /admin/portfolios/{id}`
  > يُنصح باستخدام `POST` عند إرسال `multipart/form-data` مع الملفات لتجنب قيود `PUT` في PHP.
- **Route Name:** `admin.portfolios.update`
- **الشرح:** يعدّل بيانات العنصر؛ لو تم رفع `logo` جديد يتم حذف اللوجو القديم تلقائيًا من السيرفر.
- **Headers:** `Authorization`, `Accept`, `Content-Type: multipart/form-data`
- **Path Params:**

| Param | النوع | إجباري | الوصف |
|---|---|---|---|
| `id` | `integer` | نعم | معرّف العنصر المراد تعديله |

- **Body (`form-data`):**

| Field | النوع | إجباري | القيود | الوصف |
|---|---|---|---|---|
| `logo` | `file` | لا | `sometimes`, `image`, `mimes:jpeg,png,jpg,gif,webp,svg`, `max:5120` | صورة اللوجو الجديدة |
| `name` | `string` | لا | `nullable`, `max:255` | اسم العميل أو الشركة |
| `link` | `string` | لا | `nullable`, `url`, `max:500` | رابط موقع العميل |

### Response (`200 OK`)
```json
{
  "status": true,
  "message": "You update data success",
  "portfolio": {
    "id": 2,
    "name": "Company B Updated",
    "logo": "portfolios/new999.png",
    "logo_url": "https://your-domain.com/storage/portfolios/new999.png",
    "link": "https://companyb.com",
    "created_at": "2026-12-31T00:05:00.000000Z",
    "updated_at": "2026-12-31T00:10:00.000000Z"
  }
}
```

### Error Responses
- `404 Not Found`: `{ "status": false, "message": "Portfolio not found" }`
- `422 Unprocessable Entity`: `{ "status": false, "message": "validation error", "errors": { ... } }`

---

## 5. حذف عنصر (Delete Portfolio)

- **API:** `DELETE /admin/portfolios/{id}`
- **Route Name:** `admin.portfolios.destroy`
- **الشرح:** يحذف ملف اللوجو من `storage/app/public/portfolios` ثم يحذف السجل من قاعدة البيانات.
- **Headers:** `Authorization`, `Accept`
- **Path Params:**

| Param | النوع | إجباري | الوصف |
|---|---|---|---|
| `id` | `integer` | نعم | معرّف العنصر المراد حذفه |

- **Body:** لا يوجد

### Response (`200 OK`)
```json
{
  "status": true,
  "message": "You delete data success"
}
```

### Error Response (`404 Not Found`)
```json
{
  "status": false,
  "message": "Portfolio not found"
}
```

---

# القسم الثاني: خدمات معزوم — Admin CRUD (`mazoum_services`)

- **Base URL:** `{BASE_URL}/admin/mazoum_services`
- **ملاحظات مهمة:**
  - حقل `password` يتم تشفيره تلقائيًا بـ `Hash::make` ولا يظهر أبدًا في أي Response.
  - حقل `show_data` من نوع `boolean` وقيمته الافتراضية `false`.
  - حقل `previous_works` عبارة عن `array` ويدعم إرسال **ملفات صور** (`previous_works[]`) أو **لينكات/نصوص** أو **JSON array**، والصور المرفوعة ترجع تلقائيًا كـ Links كاملة.
  - حقل `instagram` يقبل أيضًا اسم `intgram` كـ alias احتياطي.

## 1. عرض كل خدمات معزوم (List Mazoum Services)

- **API:** `GET /admin/mazoum_services`
- **Route Name:** `admin.mazoum_services.index`
- **الشرح:** يرجع جميع خدمات معزوم (سواء `show_data` كانت `true` أو `false`) للأدمن.
- **Headers:** `Authorization`, `Accept`
- **Params:** لا يوجد
- **Body:** لا يوجد

### Response (`200 OK`)
```json
{
  "status": true,
  "mazoum_services": [
    {
      "id": 1,
      "logo": "mazoum_services/logo1.png",
      "logo_url": "https://your-domain.com/storage/mazoum_services/logo1.png",
      "whats": "https://wa.me/201000000000",
      "instagram": "https://instagram.com/mazoum",
      "description": "وصف الخدمة هنا...",
      "previous_works": [
        "https://your-domain.com/storage/mazoum_services/previous_works/work1.png",
        "https://your-domain.com/storage/mazoum_services/previous_works/work2.png"
      ],
      "email": "service@mazoum.com",
      "show_data": true,
      "created_at": "2026-12-31T00:15:00.000000Z",
      "updated_at": "2026-12-31T00:15:00.000000Z"
    }
  ]
}
```

---

## 2. عرض خدمة واحدة (Show Mazoum Service)

- **API:** `GET /admin/mazoum_services/{id}`
- **Route Name:** `admin.mazoum_services.show`
- **الشرح:** يرجع تفاصيل خدمة واحدة حسب `id`.
- **Headers:** `Authorization`, `Accept`
- **Path Params:**

| Param | النوع | إجباري | الوصف |
|---|---|---|---|
| `id` | `integer` | نعم | معرّف الخدمة في جدول `mazoum_services` |

- **Body:** لا يوجد

### Response (`200 OK`)
```json
{
  "status": true,
  "mazoum_service": {
    "id": 1,
    "logo": "mazoum_services/logo1.png",
    "logo_url": "https://your-domain.com/storage/mazoum_services/logo1.png",
    "whats": "https://wa.me/201000000000",
    "instagram": "https://instagram.com/mazoum",
    "description": "وصف الخدمة هنا...",
    "previous_works": [
      "https://your-domain.com/storage/mazoum_services/previous_works/work1.png"
    ],
    "email": "service@mazoum.com",
    "show_data": true,
    "created_at": "2026-12-31T00:15:00.000000Z",
    "updated_at": "2026-12-31T00:15:00.000000Z"
  }
}
```

### Error Response (`404 Not Found`)
```json
{
  "status": false,
  "message": "Mazoum service not found"
}
```

---

## 3. إضافة خدمة جديدة (Create Mazoum Service)

- **API:** `POST /admin/mazoum_services`
- **Route Name:** `admin.mazoum_services.store`
- **الشرح:** يضيف خدمة جديدة مع رفع اللوجو (وسابقة الأعمال لو كانت ملفات) وتشفير كلمة المرور.
- **Headers:** `Authorization`, `Accept`, `Content-Type: multipart/form-data`
- **Params:** لا يوجد
- **Body (`form-data`):**

| Field | النوع | إجباري | القيود | الوصف |
|---|---|---|---|---|
| `logo` | `file` | نعم | `image`, `mimes:jpeg,png,jpg,gif,webp,svg`, `max:5120` (5MB) | صورة لوجو الخدمة |
| `whats` | `string` | لا | `nullable`, `max:255` | رقم أو رابط واتساب |
| `instagram` | `string` | لا | `nullable`, `max:255` | حساب أو رابط إنستجرام (يقبل `intgram` أيضًا) |
| `description` | `text` | لا | `nullable`, `string` | وصف الخدمة |
| `previous_works[]` | `array` (files أو strings) | لا | `nullable` | سابقة الأعمال كـ array (صور مرفوعة أو روابط/نصوص) |
| `email` | `string` | لا | `nullable`, `email`, `max:255` | البريد الإلكتروني |
| `password` | `string` | لا | `nullable`, `min:6`, `max:255` | كلمة المرور (تُحفظ مشفرة بـ Hash) |
| `show_data` | `boolean` | لا | `nullable`, `boolean` (`true`/`false`/`1`/`0`) | إظهار الخدمة في الـ Public API (الافتراضي `false`) |

### Response (`201 Created`)
```json
{
  "status": true,
  "message": "You add data success",
  "mazoum_service": {
    "id": 2,
    "logo": "mazoum_services/logo2.png",
    "logo_url": "https://your-domain.com/storage/mazoum_services/logo2.png",
    "whats": "https://wa.me/201111111111",
    "instagram": "https://instagram.com/service2",
    "description": "تفاصيل الخدمة",
    "previous_works": [
      "https://your-domain.com/storage/mazoum_services/previous_works/item1.jpg"
    ],
    "email": "info@service2.com",
    "show_data": false,
    "created_at": "2026-12-31T00:20:00.000000Z",
    "updated_at": "2026-12-31T00:20:00.000000Z"
  }
}
```

### Error Response (`422 Unprocessable Entity`)
```json
{
  "status": false,
  "message": "validation error",
  "errors": {
    "logo": [
      "The logo field is required."
    ]
  }
}
```

---

## 4. تعديل خدمة (Update Mazoum Service)

- **API:** `POST /admin/mazoum_services/{id}` أو `PUT /admin/mazoum_services/{id}`
  > يُنصح باستخدام `POST` عند إرسال `multipart/form-data`.
- **Route Name:** `admin.mazoum_services.update`
- **الشرح:** يعدّل الحقول المرسلة فقط. لو تم إرسال `logo` جديد يُحذف القديم، ولو تم إرسال `password` يتم تشفيره، ولو تم إرسال `previous_works` يتم تحديث القائمة وحذف الملفات المزالة.
- **Headers:** `Authorization`, `Accept`, `Content-Type: multipart/form-data`
- **Path Params:**

| Param | النوع | إجباري | الوصف |
|---|---|---|---|
| `id` | `integer` | نعم | معرّف الخدمة المراد تعديلها |

- **Body (`form-data`):**

| Field | النوع | إجباري | القيود | الوصف |
|---|---|---|---|---|
| `logo` | `file` | لا | `sometimes`, `image`, `mimes:jpeg,png,jpg,gif,webp,svg`, `max:5120` | صورة اللوجو الجديدة |
| `whats` | `string` | لا | `nullable`, `max:255` | رقم أو رابط واتساب |
| `instagram` | `string` | لا | `nullable`, `max:255` | حساب أو رابط إنستجرام |
| `description` | `text` | لا | `nullable`, `string` | وصف الخدمة |
| `previous_works[]` | `array` | لا | `nullable` | قائمة سابقة الأعمال الجديدة |
| `email` | `string` | لا | `nullable`, `email`, `max:255` | البريد الإلكتروني |
| `password` | `string` | لا | `nullable`, `min:6`, `max:255` | كلمة مرور جديدة (تُشفّر بـ Hash) |
| `show_data` | `boolean` | لا | `nullable`, `boolean` | تفعيل/إخفاء الظهور في الـ Public API |

### Response (`200 OK`)
```json
{
  "status": true,
  "message": "You update data success",
  "mazoum_service": {
    "id": 2,
    "logo": "mazoum_services/logo2.png",
    "logo_url": "https://your-domain.com/storage/mazoum_services/logo2.png",
    "whats": "https://wa.me/201111111111",
    "instagram": "https://instagram.com/service2",
    "description": "وصف محدث",
    "previous_works": [
      "https://your-domain.com/storage/mazoum_services/previous_works/item1.jpg"
    ],
    "email": "info@service2.com",
    "show_data": true,
    "created_at": "2026-12-31T00:20:00.000000Z",
    "updated_at": "2026-12-31T00:25:00.000000Z"
  }
}
```

### Error Responses
- `404 Not Found`: `{ "status": false, "message": "Mazoum service not found" }`
- `422 Unprocessable Entity`: `{ "status": false, "message": "validation error", "errors": { ... } }`

---

## 5. حذف خدمة (Delete Mazoum Service)

- **API:** `DELETE /admin/mazoum_services/{id}`
- **Route Name:** `admin.mazoum_services.destroy`
- **الشرح:** يحذف صورة اللوجو وجميع صور `previous_works` المرفوعة من السيرفر، ثم يحذف السجل من قاعدة البيانات.
- **Headers:** `Authorization`, `Accept`
- **Path Params:**

| Param | النوع | إجباري | الوصف |
|---|---|---|---|
| `id` | `integer` | نعم | معرّف الخدمة المراد حذفها |

- **Body:** لا يوجد

### Response (`200 OK`)
```json
{
  "status": true,
  "message": "You delete data success"
}
```

### Error Response (`404 Not Found`)
```json
{
  "status": false,
  "message": "Mazoum service not found"
}
```

---

# القسم الثالث: Public APIs بدون Auth (`routes/api.php`)

جميع هذه الـ Endpoints متاحة مباشرة **بدون Token**.

## 1. عرض خدمات معزوم الظاهرة فقط (Public Mazoum Services)

- **API:** `GET /api/mazoum_services`
- **الشرح:** يرجع قائمة خدمات معزوم التي قيمتها `show_data = true` فقط، بدون الحاجة لتسجيل دخول، وبدون إرجاع `password`.
- **Headers:** `Accept: application/json`
- **Params:** لا يوجد
- **Body:** لا يوجد

### Response (`200 OK`)
```json
{
  "status": true,
  "mazoum_services": [
    {
      "id": 1,
      "logo_url": "https://your-domain.com/storage/mazoum_services/logo1.png",
      "whats": "https://wa.me/201000000000",
      "instagram": "https://instagram.com/mazoum",
      "description": "وصف الخدمة هنا...",
      "previous_works": [
        "https://your-domain.com/storage/mazoum_services/previous_works/work1.png"
      ],
      "email": "service@mazoum.com",
      "show_data": true
    }
  ]
}
```

---

## 2. عرض خدمة واحدة ظاهرة (Public Show Mazoum Service)

- **API:** `GET /api/mazoum_services/{id}`
- **الشرح:** يرجع بيانات خدمة واحدة بشرط أن تكون `show_data = true`، وإلا يرجع `404`.
- **Headers:** `Accept: application/json`
- **Path Params:**

| Param | النوع | إجباري | الوصف |
|---|---|---|---|
| `id` | `integer` | نعم | معرّف الخدمة |

- **Body:** لا يوجد

### Response (`200 OK`)
```json
{
  "status": true,
  "mazoum_service": {
    "id": 1,
    "logo_url": "https://your-domain.com/storage/mazoum_services/logo1.png",
    "whats": "https://wa.me/201000000000",
    "instagram": "https://instagram.com/mazoum",
    "description": "وصف الخدمة هنا...",
    "previous_works": [
      "https://your-domain.com/storage/mazoum_services/previous_works/work1.png"
    ],
    "email": "service@mazoum.com",
    "show_data": true
  }
}
```

### Error Response (`404 Not Found`)
```json
{
  "status": false,
  "message": "Mazoum service not found"
}
```

---

## 3. عرض صور النقاط (Public Point Images)

- **API:** `GET /api/point_images`
- **الشرح:** يرجع روابط صور النقاط كـ array مسطّح من اللينكات بدون Auth.
- **Headers:** `Accept: application/json`
- **Params:** لا يوجد
- **Body:** لا يوجد

### Response (`200 OK`)
```json
{
  "status": true,
  "images": [
    "https://your-domain.com/storage/point_images/abc123.png",
    "https://your-domain.com/storage/point_images/def456.jpg"
  ]
}
```

---

## 4. عرض سابقة الأعمال (Public Portfolios)

- **API:** `GET /api/portfolios`
- **الشرح:** يرجع قائمة سابقة الأعمال بالرابط الكامل لكل لوجو بدون Auth.
- **Headers:** `Accept: application/json`
- **Params:** لا يوجد
- **Body:** لا يوجد

### Response (`200 OK`)
```json
{
  "status": true,
  "portfolios": [
    {
      "id": 1,
      "name": "Company A",
      "logo_url": "https://your-domain.com/storage/portfolios/abc123.png",
      "link": "https://companya.com"
    }
  ]
}
```

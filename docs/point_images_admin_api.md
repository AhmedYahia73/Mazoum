# Point Images Admin API Documentation

توثيق كامل لجميع نقاط النهاية (Endpoints) الخاصة بإدارة صور النقاط (`point_images`) في لوحة تحكم الأدمن (`routes/admin.php`).

- **Base URL:** `{BASE_URL}/admin/point_images`
- **Authentication:** مطلوب تسجيل دخول الأدمن عبر Sanctum Token (`Authenticate:sanctum` + `Admin:admin`).
- **Headers العامة لكل الطلبات:**

| Header | القيمة | إجباري |
|---|---|---|
| `Authorization` | `Bearer {ADMIN_TOKEN}` | نعم |
| `Accept` | `application/json` | نعم |

---

## 1. عرض جميع صور النقاط (List Point Images)

- **API:** `GET /admin/point_images`
- **Route Name:** `admin.point_images.index`
- **الشرح:** يرجع قائمة بجميع صور النقاط مرتبة تصاعدياً حسب `id` مع الرابط الكامل لكل صورة (`image_url`).
- **Headers:**
  - `Authorization: Bearer {ADMIN_TOKEN}`
  - `Accept: application/json`
- **Params:** لا يوجد
- **Body:** لا يوجد

### Response (`200 OK`)
```json
{
  "status": true,
  "images": [
    {
      "id": 1,
      "image": "point_images/abc123.png",
      "image_url": "https://your-domain.com/storage/point_images/abc123.png",
      "created_at": "2026-12-26T21:30:00.000000Z",
      "updated_at": "2026-12-26T21:30:00.000000Z"
    },
    {
      "id": 2,
      "image": "point_images/def456.jpg",
      "image_url": "https://your-domain.com/storage/point_images/def456.jpg",
      "created_at": "2026-12-26T21:31:00.000000Z",
      "updated_at": "2026-12-26T21:31:00.000000Z"
    }
  ]
}
```

---

## 2. عرض صورة واحدة (Show Point Image)

- **API:** `GET /admin/point_images/{id}`
- **Route Name:** `admin.point_images.show`
- **الشرح:** يرجع بيانات صورة نقطة محددة حسب `id`.
- **Headers:**
  - `Authorization: Bearer {ADMIN_TOKEN}`
  - `Accept: application/json`
- **Path Params:**

| Param | النوع | إجباري | الوصف |
|---|---|---|---|
| `id` | `integer` | نعم | معرّف الصورة في جدول `point_images` |

- **Body:** لا يوجد

### Response (`200 OK`)
```json
{
  "status": true,
  "image": {
    "id": 1,
    "image": "point_images/abc123.png",
    "image_url": "https://your-domain.com/storage/point_images/abc123.png",
    "created_at": "2026-12-26T21:30:00.000000Z",
    "updated_at": "2026-12-26T21:30:00.000000Z"
  }
}
```

### Error Response (`404 Not Found`)
```json
{
  "status": false,
  "message": "Point image not found"
}
```

---

## 3. إضافة صورة جديدة (Create Point Image)

- **API:** `POST /admin/point_images`
- **Route Name:** `admin.point_images.store`
- **الشرح:** يقوم برفع صورة جديدة داخل `storage/app/public/point_images` وحفظ مسارها في قاعدة البيانات.
- **Headers:**
  - `Authorization: Bearer {ADMIN_TOKEN}`
  - `Accept: application/json`
  - `Content-Type: multipart/form-data`
- **Params:** لا يوجد
- **Body (`form-data`):**

| Field | النوع | إجباري | القيود | الوصف |
|---|---|---|---|---|
| `image` | `file` | نعم | `image`, `mimes:jpeg,png,jpg,gif,webp,svg`, `max:5120` (5MB) | ملف الصورة المراد رفعها |

### Response (`201 Created`)
```json
{
  "status": true,
  "message": "You add data success",
  "image": {
    "id": 3,
    "image": "point_images/xyz789.webp",
    "image_url": "https://your-domain.com/storage/point_images/xyz789.webp",
    "created_at": "2026-12-26T21:35:00.000000Z",
    "updated_at": "2026-12-26T21:35:00.000000Z"
  }
}
```

### Error Response (`422 Unprocessable Entity`)
```json
{
  "status": false,
  "message": "validation error",
  "errors": {
    "image": [
      "The image field is required."
    ]
  }
}
```

---

## 4. تعديل / استبدال صورة (Update Point Image)

- **API:** `POST /admin/point_images/{id}` أو `PUT /admin/point_images/{id}`
  > يُنصح باستخدام `POST` عند إرسال `multipart/form-data` لتجنب مشاكل قراءة الملفات مع `PUT` في PHP.
- **Route Name:** `admin.point_images.update` (على مسار `POST`)
- **الشرح:** يقوم برفع صورة جديدة وحذف الصورة القديمة من السيرفر تلقائياً ثم تحديث السجل في قاعدة البيانات.
- **Headers:**
  - `Authorization: Bearer {ADMIN_TOKEN}`
  - `Accept: application/json`
  - `Content-Type: multipart/form-data`
- **Path Params:**

| Param | النوع | إجباري | الوصف |
|---|---|---|---|
| `id` | `integer` | نعم | معرّف الصورة المراد تحديثها |

- **Body (`form-data`):**

| Field | النوع | إجباري | القيود | الوصف |
|---|---|---|---|---|
| `image` | `file` | نعم | `image`, `mimes:jpeg,png,jpg,gif,webp,svg`, `max:5120` (5MB) | ملف الصورة الجديدة |

### Response (`200 OK`)
```json
{
  "status": true,
  "message": "You update data success",
  "image": {
    "id": 3,
    "image": "point_images/new999.png",
    "image_url": "https://your-domain.com/storage/point_images/new999.png",
    "created_at": "2026-12-26T21:35:00.000000Z",
    "updated_at": "2026-12-26T21:40:00.000000Z"
  }
}
```

### Error Responses
- **`404 Not Found`:**
```json
{
  "status": false,
  "message": "Point image not found"
}
```
- **`422 Unprocessable Entity`:**
```json
{
  "status": false,
  "message": "validation error",
  "errors": {
    "image": [
      "The image must be an image."
    ]
  }
}
```

---

## 5. حذف صورة (Delete Point Image)

- **API:** `DELETE /admin/point_images/{id}`
- **Route Name:** `admin.point_images.destroy`
- **الشرح:** يقوم بحذف ملف الصورة من السيرفر (`storage/app/public/point_images`) ثم حذف السجل من قاعدة البيانات.
- **Headers:**
  - `Authorization: Bearer {ADMIN_TOKEN}`
  - `Accept: application/json`
- **Path Params:**

| Param | النوع | إجباري | الوصف |
|---|---|---|---|
| `id` | `integer` | نعم | معرّف الصورة المراد حذفها |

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
  "message": "Point image not found"
}
```

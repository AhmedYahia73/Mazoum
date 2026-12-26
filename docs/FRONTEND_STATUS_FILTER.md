# تحديث الـ API: إضافة Filter by Status لقوائم مدعوين الإيفنت

تم إضافة دعم الفلترة حسب حقل `status` عبر الـ query string في الـ 12 endpoint الخاصة بتفاصيل مدعوين الإيفنت في لوحة التحكم (Admin).

---

## طريقة الاستخدام

يمكن تمرير `status` كـ query parameter اختياري مع أي طلب:

### 1. قيمة واحدة
```http
GET /admin/all-invited-users/{event_id}?page=1&search=&status=hold
```

### 2. أكثر من قيمة (Array)
```http
GET /admin/all-invited-users/{event_id}?page=1&search=&status[]=hold&status[]=failed
```

### 3. بدون فلتر (الوضع الافتراضي)
لو لم يتم إرسال `status` أو تم إرساله فارغًا (`?status=`) يرجع الباك إند نفس النتائج السابقة بدون أي فلتر إضافي.

### 4. الـ Pagination
تم تفعيل `withQueryString()` في جميع الـ endpoints، وبالتالي روابط الصفحات (`next_page_url`, `prev_page_url`, `links`) ستحافظ تلقائيًا على `search` و `status`.

---

## القيم المعروفة لحقل `status`

القيم الأساسية المعتمدة في النظام:
- `hold`
- `sent`
- `delivered`
- `read`
- `attend`
- `not-attend`
- `failed`

> **ملاحظة:** توجد أيضًا حالة `failed-v2` في بعض مسارات الإرسال بالباك إند.

---

## الـ Endpoints التي تم تحديثها

Base URL: `https://mazoom.online`

| # | Endpoint | نوع البيانات | ملاحظة حول `status` |
|---|----------|--------------|----------------------|
| 1 | `GET /admin/all-invited-users/{id}` | كل المدعوين | يقبل أي قيمة لـ `status` |
| 2 | `GET /admin/event-qr-details/{id}` | المؤكدين بالـ QR (`scan = yes`) | يقبل أي قيمة لـ `status` |
| 3 | `GET /admin/confirmed-event-details/{id}` | الذين ينوون الحضور (`accept_count > 0`) | يقبل أي قيمة لـ `status` |
| 4 | `GET /admin/not-attend-event-details/{id}` | المعتذرون | **مقيّد أصلًا بـ** `status = not-attend` |
| 5 | `GET /admin/hold-event-details/{id}` | المنتظرون | **مقيّد أصلًا بـ** `status = hold` |
| 6 | `GET /admin/failed-event-details/{id}` | لم يتم تأكيد الحضور | يستبعد `not-attend` أصلًا |
| 7 | `GET /admin/qr-sent-event-details/{id}` | تم إرسال QR لهم (`qr_sent = yes`) | يقبل أي قيمة لـ `status` |
| 8 | `GET /admin/is_remember/{id}` | تم تذكيرهم (`remember = 1`) | يقبل أي قيمة لـ `status` |
| 9 | `GET /admin/not_remeber_users/{id}` | المؤهلون للتذكير | يقبل أي قيمة لـ `status` |
| 10 | `GET /admin/non-attendance-event-details/{id}` | عدم الحضور فعليًا | **مقيّد أصلًا بـ** `status = attend` |
| 11 | `GET /admin/confirmed-users-web-chat/{id}` | المؤكدون من الشات ويب | يقبل أي قيمة لـ `status` |
| 12 | `GET /admin/faild_users/{id}` | فشل الإرسال | **مقيّد أصلًا بـ** `status = failed` |

---

## ملاحظات مهمة للفرونت إند

1. **التوافق العكسي (Backward Compatibility):**
   - التعديل اختياري بالكامل. لو لم يرسل الفرونت `status` لن يتغير أي سلوك أو شكل للـ response.
   - شكل الـ JSON response لم يتغير في أي endpoint.
2. **الـ Endpoints المقيّدة مسبقًا بـ `status`:**
   - في الـ endpoints أرقام (4، 5، 10، 12) إذا تم إرسال `status` مختلف عن الشرط الثابت للـ endpoint (مثال: إرسال `?status=sent` على `hold-event-details`)، سترجع القائمة فارغة لأن الفلتر يُضاف (`AND`) على الشرط الأصلي.
3. **مثال سريع مع `URLSearchParams` (JavaScript / TypeScript):**
   ```ts
   const params = new URLSearchParams({
     page: String(page),
     search: search ?? '',
   });

   if (Array.isArray(status)) {
     status.filter(Boolean).forEach((s) => params.append('status[]', s));
   } else if (status) {
     params.set('status', status);
   }

   const url = `/admin/all-invited-users/${eventId}?${params.toString()}`;
   ```
4. **تنبيه خاص بالبحث في `non-attendance-event-details`:**
   - فلتر `search` في هذا الـ endpoint معطّل مسبقًا من الباك إند (commented out) ولم يتم تغييره ضمن هذا التعديل.

---

## مثال عملي للروابط

```text
https://mazoom.online/admin/all-invited-users/2437?page=1&search=&status=hold
https://mazoom.online/admin/event-qr-details/2437?page=1&search=&status=attend
https://mazoom.online/admin/confirmed-event-details/2437?page=1&search=&status=delivered
https://mazoom.online/admin/failed-event-details/2437?page=1&search=&status[]=sent&status[]=failed
https://mazoom.online/admin/is_remember/2437?page=1&search=&status=read
```

# توثيق تعديلات `congratulation_msg` — تطبيق المستخدم / الماسح (User & Scanner Guide)

## 1. الشرح العام
تمت إضافة خاصية `congratulation_msg` (من نوع `boolean`، القيمة الافتراضية `true`) على مستوى الحدث (`Events` و `CustomEvent`) للتحكم في إرسال رسالة التهنئة للمدعو على الواتساب فور مسح رمز الـ QR الخاص به عند الدخول.

- **عندما تكون `congratulation_msg = true` (الافتراضي)**:
  عند مسح QR المدعو في الحدث أو الحدث المخصص، يصل للمدعو رسالة تهنئة ترحيبية على الواتساب (`"حياكـم الله ،، اكتمل حفلنا بحضوركم نتمنى لكم ليلة ممتعة ... وقت الحضور ..."`).
- **عندما تكون `congratulation_msg = false`**:
  يتم تسجيل حضور المدعو ومسح الـ QR بشكل طبيعي وإرجاع استجابة النجاح، **دون** إرسال رسالة التهنئة على الواتساب.

---

## 2. شرح التعديلات المؤثرة على جهة المستخدم / الماسح

| المكون | التأثير |
|---|---|
| جدول `events` و `custom_event` | إضافة عمود `congratulation_msg` بقيمة افتراضية `true`. أي استعلام يعيد بيانات الحدث (`Events` أو `CustomEvent`) سيحتوي على الحقل `"congratulation_msg": true/false`. |
| `EventUersController@scan_qr` | عند مسح QR مدعو في حدث عادي، لا تُرسل رسالة التهنئة (سواء عبر UltraMsg أو WhatsApp Template `wedding_data_v10_ar_new`) إذا كانت `congratulation_msg` للحدث `false`. |
| `CustomEventController@scan_qr` | عند مسح QR مدعو في حدث مخصص، لا تُرسل رسالة التهنئة عبر UltraMsg إذا كانت `congratulation_msg` للحدث المخصص `false`. |

*(ملاحظة: دوال المسح `mobile_scan_qr` و `mobile_custom_scan_qr` في `AuthController` لا ترسل رسائل تهنئة أصلاً، لذلك لم تتأثر بهذه الخاصية).*

---

## 3. Headers المطلوبة
```http
Authorization: Bearer {sanctum_token}
Accept: application/json
Content-Type: application/json
Accept-Language: ar
```

---

## 4. APIs مسح الـ QR (Scanner / Client)

### 4.1 مسح QR لحضور حدث عادي
- **Endpoint**: `POST /admin/scan_qr`
- **Params**: لا يوجد.
- **Body**:
```json
{
  "qr_id": "550e8400-e29b-41d4-a716-446655440000",
  "users_count": 2
}
```
| الحقل | النوع | مطلوب | الوصف |
|---|---|---|---|
| `qr_id` | string | نعم | قيمة `uu_id` الخاصة بكود الـ QR (موجود في جدول `qr_code`). |
| `users_count` | numeric | نعم | عدد الأشخاص الداخلين بهذه الدعوة. |

- **Response (200 OK)**:
```json
{
  "success": "تم عمل QR Scan  بنجاح"
}
```
*(في حال كانت `congratulation_msg = true` تصل رسالة التهنئة للمدعو على الواتساب؛ وفي حال `false` يتم المسح بنفس الاستجابة بدون إرسال رسالة التهنئة).*

- **Response (400 Bad Request — أمثلة الأخطاء)**:
```json
{
  "errors": "عفوا هذا QR غير متاح"
}
```
أو في حالة وجود طلبات غير مدفوعة لصاحب الحدث:
```json
{
  "errors": "عفوا، يوجد لديك طلبات غير مدفوعة"
}
```

---

### 4.2 مسح QR لحضور حدث مخصص (Custom Event)
- **Endpoint**: `POST /admin/custom_events/scan_qr`
- **Params**: لا يوجد.
- **Body**:
```json
{
  "qr_id": "550e8400-e29b-41d4-a716-446655440000",
  "users_count": 1
}
```
| الحقل | النوع | مطلوب | الوصف |
|---|---|---|---|
| `qr_id` | string | نعم | قيمة `uu_id` الخاصة بالمستخدم المدعو (موجود في جدول `custom_event_users`). |
| `users_count` | numeric | نعم | عدد الأشخاص الداخلين بهذه الدعوة. |

- **Response (200 OK)**:
```json
{
  "success": "تم عمل QR Scan  بنجاح"
}
```
*(في حال كانت `congratulation_msg = true` تصل رسالة التهنئة للمدعو على الواتساب؛ وفي حال `false` يتم المسح بنفس الاستجابة بدون إرسال رسالة التهنئة).*

- **Response (400 Bad Request)**:
```json
{
  "errors": "عفوا هذا QR غير متاح"
}
```

---

## 5. شكل الحقل في بيانات الحدث (Event / CustomEvent Payload)
عند جلب بيانات أي حدث (`Events` أو `CustomEvent`) من خلال الموديل أو الـ APIs التي ترجع كائن الحدث كاملاً، سيظهر الحقل بالشكل التالي:

```json
{
  "id": 10,
  "title": "حفل زفاف",
  "congratulation_msg": true
}
```
- `congratulation_msg`: قيمة منطقية (`boolean`) — `true` تعني تفعيل رسالة التهنئة عند مسح الـ QR، و `false` تعني إيقافها.

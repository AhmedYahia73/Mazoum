# WhatsApp Meta Chat (`watts_chat_meta`) — Documentation & AI Frontend Prompt

---

## 1. شرح التعديل (What Was Improved & Why)

1. **حل مشكلة فقدان تفاصيل الـ Templates عند وصول Webhook الحالة:**
   - في `app/Services/WhatsApp/MetaChatSyncService.php` كان `syncStatusesFromWebhook()` بيعمل overwrite كامل لحقل `meta_payload` عند وصول حالة رسالة (`sent` / `delivered` / `read` / `failed`).
   - تم تعديله ليحفظ بيانات الـ status داخل مفتاح `last_status_webhook` مع **الحفاظ على أي بيانات سابقة** مثل `template_params`.

2. **جلب تفاصيل الـ Templates الحقيقية من Meta Graph API مع Cache:**
   - تم إنشاء الخدمة الجديدة `app/Services/WhatsApp/MetaTemplateResolverService.php`.
   - بتجيب تعريفات الـ Templates من Meta عبر:
     `GET https://graph.facebook.com/v19.0/{WABA_ID}/message_templates?limit=250&fields=id,name,language,category,status,components`
   - بتعمل لها Cache لمدة 30 دقيقة (مع إمكانية تحديثها عبر `?refresh_templates=1`).
   - بترجع `template_details` لكل رسالة نوعها `template` (الـ `header`, `body`, `rendered_body`, `footer`, `buttons`, `category`, `language`, `approval_status`, `parameters`).
   - لو `WHATSAPP_WABA_ID` مش متضاف أو التوكن ناقص، الـ API بيكمل شغله عادي بدون Crash ويرجع `templates_synced: false` و `templates_source: "missing_waba_id"`.

3. **ضبط حالة الرسالة بشكل مطابق لواتساب (WhatsApp-like Status & Ticks):**
   - تم إضافة حساب حالة فعلية (`resolveEffectiveStatus`) بناءً على حقل `status` وأعمدة التوقيت (`sent_at`, `delivered_at`, `read_at`, `failed_at`).
   - تم إضافة:
     - `ticks`: `none` | `clock` | `single` | `double_gray` | `double_blue` | `error`
     - `is_sent`, `is_delivered`, `is_read`, `is_failed` (Booleans جاهزة للفرونت)
     - `status_ar`: وصف عربي واضح للحالة
     - `time_formatted`: وقت جاهز للعرض مثل `04:30 PM`
     - `date_key`: تاريخ لتجميع الرسائل في فواصل يومية مثل `2026-12-26`
   - تم إضافة `summary` في أعلى الـ response بعدّادات المحادثة (إجمالي، وارد، صادر، templates، مرسلة، مستلمة، مقروءة، فاشلة، قيد الإرسال).

4. **تحسين حفظ الرسائل المرسلة:**
   - في `app/Helpers/WattsChatHelper.php`: تم توسيع `log_sent_watts_message()` بباراميترات اختيارية (`$parameters`, `$message_type`) مع حفظ `status = 'sent'` و `sent_at = now()` و `message_type = 'template'` (متوافق تماماً مع كل الاستدعاءات القديمة).
   - في `app/Http/Controllers/Admin/AdminWattsChatController.php`: دالة `sendMessage()` أصبحت تحفظ `message_type = 'text'`, `status = 'sent'`, `sent_at = now()`.

---

## 2. إعداد مهم في `.env` (لتفعيل جلب نصوص الـ Templates تلقائياً لكل الأرقام)

بما إن عندك أكتر من حساب واتساب (WABA) تحت نفس الـ Business، ضيف **Business ID** فقط في `.env`:

```env
META_BUSINESS_ID=567075289153034
```

والسيرفر هيعمل **Auto-Discovery تلقائي** لكل الأرقام الحالية وأي رقم جديد تضيفه من الداشبورد مستقبلاً عن طريق:
`GET /v19.0/{META_BUSINESS_ID}/owned_whatsapp_business_accounts?fields=id,name,phone_numbers{id,display_phone_number}`
ويربط كل `phone_numer_id` بالـ `WABA_ID` بتاعه لوحده مع Cache لمدة 24 ساعة (بيتحدث لما تبعت `?refresh_templates=1`).

> اختيارياً لو عندك رقم واحد فقط تقدر تحط `WHATSAPP_WABA_ID=...` كـ fallback.
> Meta Access Token يتم جلبه تلقائياً من جدول `settings` (`access_token` / `sa_access_token`) أو من `.env` (`WHATSAPP_ACCESS_TOKEN` / `WHATSAPP_TOKEN`).

---

## 3. API Documentation

### A) جلب المحادثة (Meta Chat)

- **Endpoint:** `GET /admin/watts_chat_meta`
- **Full Example URL:** `https://mazoom.online/admin/watts_chat_meta?phone=96595557649&phone_numer_id=7`
- **Auth:** مطلوب (Sanctum Admin Token)

#### Headers
| Header | القيمة | إجباري |
|---|---|---|
| `Authorization` | `Bearer {ADMIN_TOKEN}` | نعم |
| `Accept` | `application/json` | نعم |

#### Query Params
| Param | النوع | إجباري | الوصف |
|---|---|---|---|
| `phone` | `string` | نعم | رقم العميل (مع كود الدولة، بدون `+` أو يتم تنظيفه تلقائياً) |
| `phone_numer_id` | `integer` | نعم | معرّف الإعداد في جدول `new_settings` (`exists:new_settings,id`) |
| `refresh_templates` | `boolean` | لا | أرسل `1` أو `true` لإعادة جلب الـ templates من Meta وتحديث الـ cache |

#### Body
لا يوجد (GET request).

#### Success Response (`200 OK`)
```json
{
  "status": "success",
  "source": "meta_webhook_sync",
  "templates_synced": true,
  "templates_source": "meta_api",
  "phone": "96595557649",
  "phone_numer_id": "123456789012345",
  "display_phone_number": "96590000000",
  "summary": {
    "total": 3,
    "incoming": 1,
    "outgoing": 2,
    "templates": 1,
    "sent": 0,
    "delivered": 0,
    "read": 1,
    "failed": 1,
    "pending": 0
  },
  "data": [
    {
      "id": 101,
      "message_id": "wamid.HBgMOTY1OTU1NTc2NDkVAgARGBI...",
      "phone": "96595557649",
      "name": "أحمد محمد",
      "direction": "outgoing",
      "is_sent_by_me": true,
      "message_type": "template",
      "message": "مرحباً أحمد، نتشرف بدعوتكم لحضور حفل الزفاف يوم الجمعة.",
      "raw_message": "wedding_invite_ar",
      "template_name": "wedding_invite_ar",
      "template_details": {
        "name": "wedding_invite_ar",
        "language": "ar",
        "category": "UTILITY",
        "approval_status": "APPROVED",
        "header": {
          "type": "image",
          "text": null
        },
        "body": "مرحباً {{1}}، نتشرف بدعوتكم لحضور حفل الزفاف يوم الجمعة.",
        "rendered_body": "مرحباً أحمد، نتشرف بدعوتكم لحضور حفل الزفاف يوم الجمعة.",
        "footer": "فريق معزوم",
        "buttons": [
          {
            "type": "quick_reply",
            "text": "تأكيد الحضور",
            "url": null,
            "phone_number": null
          },
          {
            "type": "quick_reply",
            "text": "اعتذار",
            "url": null,
            "phone_number": null
          }
        ],
        "parameters": ["أحمد"],
        "source": "meta_api"
      },
      "status": "read",
      "status_ar": "تمت القراءة",
      "ticks": "double_blue",
      "is_sent": true,
      "is_delivered": true,
      "is_read": true,
      "is_failed": false,
      "sent_at": "2026-12-26 20:10:00",
      "delivered_at": "2026-12-26 20:10:03",
      "read_at": "2026-12-26 20:11:15",
      "failed_at": null,
      "time_formatted": "08:10 PM",
      "date_key": "2026-12-26",
      "error_code": null,
      "error_message": null,
      "event_id": 15,
      "event_user_id": 442,
      "phone_numer_id": "123456789012345",
      "meta_payload": {
        "template_params": ["أحمد"],
        "last_status_webhook": {
          "id": "wamid.HBgMOTY1OTU1NTc2NDkVAgARGBI...",
          "status": "read",
          "timestamp": "1798315875",
          "recipient_id": "96595557649"
        }
      },
      "created_at": "2026-12-26 20:10:00",
      "updated_at": "2026-12-26 20:11:15"
    },
    {
      "id": 102,
      "message_id": "wamid.INCOMING...",
      "phone": "96595557649",
      "name": "أحمد محمد",
      "direction": "incoming",
      "is_sent_by_me": false,
      "message_type": "button",
      "message": "تأكيد الحضور",
      "raw_message": "تأكيد الحضور",
      "template_name": null,
      "template_details": null,
      "status": "received",
      "status_ar": "رسالة واردة",
      "ticks": "none",
      "is_sent": false,
      "is_delivered": false,
      "is_read": false,
      "is_failed": false,
      "sent_at": null,
      "delivered_at": null,
      "read_at": null,
      "failed_at": null,
      "time_formatted": "08:12 PM",
      "date_key": "2026-12-26",
      "error_code": null,
      "error_message": null,
      "event_id": null,
      "event_user_id": null,
      "phone_numer_id": "123456789012345",
      "meta_payload": null,
      "created_at": "2026-12-26 20:12:00",
      "updated_at": "2026-12-26 20:12:00"
    },
    {
      "id": 103,
      "message_id": "wamid.FAILED...",
      "phone": "96595557649",
      "name": "أحمد محمد",
      "direction": "outgoing",
      "is_sent_by_me": true,
      "message_type": "text",
      "message": "شكراً لتأكيد حضورك!",
      "raw_message": "شكراً لتأكيد حضورك!",
      "template_name": null,
      "template_details": null,
      "status": "failed",
      "status_ar": "فشل الإرسال",
      "ticks": "error",
      "is_sent": false,
      "is_delivered": false,
      "is_read": false,
      "is_failed": true,
      "sent_at": "2026-12-26 20:13:00",
      "delivered_at": null,
      "read_at": null,
      "failed_at": "2026-12-26 20:13:02",
      "time_formatted": "08:13 PM",
      "date_key": "2026-12-26",
      "error_code": "131047",
      "error_message": "Re-engagement message - More than 24 hours have passed since the customer last replied to this number.",
      "event_id": null,
      "event_user_id": null,
      "phone_numer_id": "123456789012345",
      "meta_payload": null,
      "created_at": "2026-12-26 20:13:00",
      "updated_at": "2026-12-26 20:13:02"
    }
  ]
}
```

#### Error Response (`400 Bad Request`)
```json
{
  "errors": {
    "phone": ["The phone field is required."],
    "phone_numer_id": ["The selected phone numer id is invalid."]
  }
}
```

---

### B) إرسال رسالة نصية (Send Text Message)

- **Endpoint:** `POST /admin/send_watt_message`
- **Headers:**
  - `Authorization: Bearer {ADMIN_TOKEN}`
  - `Accept: application/json`
  - `Content-Type: application/json`
- **Body:**
```json
{
  "phone": "96595557649",
  "message": "أهلاً بك، تم تأكيد دعوتك بنجاح."
}
```
- **Success Response (`200 OK`):**
```json
{
  "status": "success",
  "message": "تم إرسال الرسالة بنجاح",
  "message_id": "wamid.HBgM..."
}
```

---

### C) جدول الحالات وعلامات الصح (WhatsApp Ticks Mapping)

| `status` | `ticks` | `status_ar` | الشكل في الـ UI |
|---|---|---|---|
| `pending` | `clock` | قيد الإرسال | أيقونة ساعة رمادية |
| `sent` | `single` | تم الإرسال | علامة صح واحدة رمادية (`✓`) |
| `delivered` | `double_gray` | تم التسليم | علامتين صح رمادية (`✓✓`) |
| `read` | `double_blue` | تمت القراءة | علامتين صح زرقاء (`✓✓` `#53bdeb`) |
| `failed` | `error` | فشل الإرسال | أيقونة تحذير حمراء مع Tooltip لـ `error_code` و `error_message` |
| `received` | `none` | رسالة واردة | بدون علامات (جهة العميل) |

---

## 4. جاهز للنسخ — Prompt للـ AI لبناء شاشة الشات مثل واتساب

انسخ البرومبت التالي وابعته للـ AI اللي بيبني لك الـ Frontend:

```text
You are a senior frontend engineer. Build a polished, RTL-ready (Arabic) WhatsApp Web–style chat viewer using the existing admin API endpoint:

GET /admin/watts_chat_meta?phone={phone}&phone_numer_id={phone_numer_id}
Optional query param: refresh_templates=1 (triggered by a "تحديث القوالب" button).
Auth header: Authorization: Bearer {ADMIN_TOKEN}, Accept: application/json.

To send a new text reply:
POST /admin/send_watt_message
Body JSON: { "phone": "{phone}", "message": "{text}" }
(After success, re-fetch GET /admin/watts_chat_meta.)

API Response structure:
{
  status, source, templates_synced, templates_source,
  phone, phone_numer_id, display_phone_number,
  summary: { total, incoming, outgoing, templates, sent, delivered, read, failed, pending },
  data: [
    {
      id, message_id, phone, name,
      direction: "outgoing" | "incoming",
      is_sent_by_me: boolean,
      message_type: "text" | "template" | "button" | "interactive" | string,
      message: string,             // ready-to-display text (uses rendered_body for templates)
      raw_message: string,
      template_name: string | null,
      template_details: null | {
        name, language, category, approval_status,
        header: { type, text } | null,
        body: string | null,
        rendered_body: string | null,
        footer: string | null,
        buttons: Array<{ type, text, url, phone_number }>,
        parameters: string[],
        source: "meta_api" | "local_only"
      },
      status: "pending" | "sent" | "delivered" | "read" | "failed" | "received",
      status_ar: string,
      ticks: "none" | "clock" | "single" | "double_gray" | "double_blue" | "error",
      is_sent: boolean,
      is_delivered: boolean,
      is_read: boolean,
      is_failed: boolean,
      sent_at, delivered_at, read_at, failed_at,
      time_formatted: string,      // e.g. "08:10 PM"
      date_key: string,            // e.g. "2026-12-26"
      error_code: string | null,
      error_message: string | null
    }
  ]
}

UI/UX Requirements (must feel like WhatsApp Web):
1. Header:
   - Contact phone number & name (from first incoming message or phone), display_phone_number badge.
   - Compact stats bar using `summary`: total, read, delivered, failed, templates.
   - Badge showing template sync status: if `templates_synced === false`, show a subtle warning chip (e.g. "القوالب غير مزامنة مع ميتا").
   - "تحديث القوالب" button that calls the endpoint with `refresh_templates=1`.
2. Message List:
   - Subtle WhatsApp-style chat background.
   - Group messages by `date_key` with centered pill date dividers (اليوم / أمس / formatted date).
   - Outgoing messages (`is_sent_by_me === true`): right side (in RTL), light green bubble (#d9fdd3).
   - Incoming messages (`is_sent_by_me === false`): left side (in RTL), white bubble (#ffffff).
   - Smooth auto-scroll to the newest message on load/send.
3. Rich Template Card (`message_type === "template"` or `template_details !== null`):
   - Top small badge showing `template_name` (and `category` / `language` if available).
   - If `template_details.header?.text`: render bold header text. If `header.type === "image" | "video" | "document"`, render a neat media type badge.
   - Main body: show `template_details.rendered_body || template_details.body || message` preserving line breaks (`whitespace-pre-line`).
   - If `template_details.footer`: render small muted footer text.
   - If `template_details.buttons.length > 0`: render stacked WhatsApp-style interactive button rows separated by thin dividers (with link/phone/reply icons).
4. Message Status & Ticks (for outgoing messages):
   - Use `ticks`:
     - `clock`: gray clock icon
     - `single`: single gray check
     - `double_gray`: double gray check
     - `double_blue`: double blue check (#53bdeb)
     - `error`: red alert icon
   - Show a tooltip/popover on hover (or click) displaying `status_ar` and exact timestamps (`sent_at`, `delivered_at`, `read_at`, `failed_at`).
   - If `is_failed === true`: display a crisp red error strip below the message showing `error_code` and `error_message`.
5. Bottom Composer:
   - Input box + Send button calling `POST /admin/send_watt_message` with loading state and optimistic refresh.
6. Keep empty, loading (skeleton bubbles), and error states clean and responsive.
```

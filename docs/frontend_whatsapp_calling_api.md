# دليل مطور الفرونت إند — مكالمات واتساب (Meta WhatsApp Business Calling API + WebRTC)

**Base URL:** `https://mazoom.online`

> **ملاحظة مهمة:** في جميع الطلبات التالية، قيمة `phone_numer_id` هي **`id` الصف في جدول `new_settings`** (مثل `11` لرقم `+965 9884 0907` المفعّل للمكالمات الصادرة والواردة، أو `9` للمكالمات الواردة فقط).

---

## 1. الـ Headers المطلوبة في كل الـ APIs
```http
Authorization: Bearer <ADMIN_TOKEN>
Accept: application/json
Content-Type: application/json
```

---

## 2. سيناريو العمل خطوة بخطوة في الفرونت إند (Outbound Call Flow)

### الخطوة 1: فحص صلاحية الاتصال بالعميل
قبل عرض زر "اتصال"، استدعِ `GET /admin/whatsapp_call/permission` لتعرف هل العميل أعطى إذن اتصال أم لا:
- إذا رجع `data.permission.status === "permanent"` أو `"temporary"` (أو `start_call.can_perform_action === true`) -> **العميل جاهز للاتصال مباشرة (انتقل للخطوة 3)**.
- إذا رجع `data.permission.status === "no_permission"` -> **انتقل للخطوة 2** لإرسال قالب طلب إذن الاتصال.

### الخطوة 2: طلب إذن الاتصال من العميل
استدعِ `POST /admin/whatsapp_call/request_permission` باسم القالب المعتمد `mazoom_call_permission_ar` ولغة `ar`.
- ستصل رسالة واتساب للعميل فيها زر موافقة.
- بعد أن يضغط العميل **"موافقة / Allow"**، أعد فحص الخطوة 1 للتأكد أن `start_call.can_perform_action === true`.

### الخطوة 3: تجهيز WebRTC SDP Offer وبدء المكالمة (`connect`)
ميتا لا ترن على موبايل العميل بدون **WebRTC SDP Offer** حقيقي من المتصفح:
```javascript
// 1. طلب إذن الميكروفون من المتصفح
const stream = await navigator.mediaDevices.getUserMedia({ audio: true });

// 2. إنشاء RTCPeerConnection مع خادم STUN
const pc = new RTCPeerConnection({
  iceServers: [{ urls: 'stun:stun.l.google.com:19302' }]
});

// 3. ربط الصوت الصادر والصادر الوارد
stream.getTracks().forEach(track => pc.addTrack(track, stream));
pc.ontrack = (event) => {
  const remoteAudio = new Audio();
  remoteAudio.srcObject = event.streams[0];
  remoteAudio.play();
};

// 4. إنشاء SDP Offer وانتظار اكتمال ICE gathering (أو جمع الـ candidates)
const offer = await pc.createOffer();
await pc.setLocalDescription(offer);

await new Promise((resolve) => {
  if (pc.iceGatheringState === 'complete') return resolve();
  pc.onicegatheringstatechange = () => {
    if (pc.iceGatheringState === 'complete') resolve();
  };
  setTimeout(resolve, 2000); // fallback timeout
});

// 5. إرسال الـ SDP Offer إلى الباك إند لبدء المكالمة
const response = await fetch('https://mazoom.online/admin/whatsapp_call/connect', {
  method: 'POST',
  headers: {
    'Authorization': `Bearer ${ADMIN_TOKEN}`,
    'Accept': 'application/json',
    'Content-Type': 'application/json'
  },
  body: JSON.stringify({
    phone: '201206610346',
    phone_numer_id: 11,
    session: {
      sdp_type: 'offer',
      sdp: pc.localDescription.sdp
    }
  })
});
```

### الخطوة 4: استقبال الـ SDP Answer وتشغيل الصوت
عندما يرد العميل على المكالمة، ترسل ميتا الـ `SDP Answer` إلى الـ Webhook في الباك إند (أو عبر Socket/Pusher للفرونت)، ويطبقه الفرونت إند:
```javascript
await pc.setRemoteDescription(new RTCSessionDescription({
  type: 'answer',
  sdp: sdpAnswerFromWebhook
}));
```

### الخطوة 5: إنهاء المكالمة (`terminate`) أو إدارة مكالمة واردة
عند الضغط على زر "إنهاء المكالمة" استدعِ `POST /admin/whatsapp_call/action` بـ `action: "terminate"` و `call_id`.

---

## 3. مرجع الـ APIs بالكامل

### 3.1 فحص إذن الاتصال بالعميل
- **Method & URL:** `GET /admin/whatsapp_call/permission`
- **Headers:** `Authorization`, `Accept`
- **Query Params:**
  | الاسم | النوع | إجباري | الوصف |
  | :--- | :--- | :--- | :--- |
  | `phone` | string | نعم | رقم العميل بكود الدولة بدون `+` (مثال: `201206610346`) |
  | `phone_numer_id` | integer | نعم | `id` من جدول `new_settings` (مثال: `11`) |

- **Response (`200 OK` - يوجد إذن):**
```json
{
  "status": true,
  "http_code": 200,
  "data": {
    "messaging_product": "whatsapp",
    "permission": {
      "status": "permanent"
    },
    "actions": [
      {
        "action_name": "send_call_permission_request",
        "can_perform_action": false,
        "limits": [
          { "time_period": "PT24H", "current_usage": 1, "max_allowed": 1 },
          { "time_period": "P7D", "current_usage": 1, "max_allowed": 2 }
        ]
      },
      {
        "action_name": "start_call",
        "can_perform_action": true,
        "limits": [
          { "time_period": "PT24H", "current_usage": 0, "max_allowed": 100 }
        ]
      }
    ]
  }
}
```
- **Response (`200 OK` - لا يوجد إذن بعد):**
```json
{
  "status": true,
  "http_code": 200,
  "data": {
    "messaging_product": "whatsapp",
    "permission": { "status": "no_permission" },
    "actions": [
      {
        "action_name": "send_call_permission_request",
        "can_perform_action": true
      }
    ]
  }
}
```

---

### 3.2 تفعيل ميزة المكالمات على رقم الإرسال (مرة واحدة لكل رقم)
- **Method & URL:** `POST /admin/whatsapp_call/enable`
- **Headers:** `Authorization`, `Accept`, `Content-Type`
- **Body:**
  | الحقل | النوع | إجباري | القيم المسموحة | الوصف |
  | :--- | :--- | :--- | :--- | :--- |
  | `phone_numer_id` | integer | نعم | `exists:new_settings,id` | `id` من جدول `new_settings` |
  | `status` | string | لا | `ENABLED`, `DISABLED` | تفعيل أو إيقاف المكالمات (الافتراضي `ENABLED`) |
  | `call_icon_visibility` | string | لا | `DEFAULT`, `DISABLE_ALL` | إظهار أيقونة الاتصال للعملاء |
  | `callback_permission_status` | string | لا | `ENABLED`, `DISABLED` | تفعيل طلب إذن الاتصال (اجعله `DISABLED` للأرقام التي تدعم المكالمات الواردة فقط مثل مصر) |

```json
{
  "phone_numer_id": 11,
  "status": "ENABLED",
  "call_icon_visibility": "DEFAULT",
  "callback_permission_status": "ENABLED"
}
```
- **Response (`200 OK`):**
```json
{
  "status": true,
  "http_code": 200,
  "data": {
    "success": true
  }
}
```

---

### 3.3 إرسال قالب طلب إذن الاتصال للعميل
- **Method & URL:** `POST /admin/whatsapp_call/request_permission`
- **Headers:** `Authorization`, `Accept`, `Content-Type`
- **Body:**
  | الحقل | النوع | إجباري | الوصف |
  | :--- | :--- | :--- | :--- |
  | `phone` | string | نعم | رقم العميل بكود الدولة بدون `+` |
  | `phone_numer_id` | integer | نعم | `id` من جدول `new_settings` |
  | `template_name` | string | نعم | اسم القالب المعتمد (مثال: `mazoom_call_permission_ar`) |
  | `language` | string | لا | كود اللغة (الافتراضي `ar`) |
  | `components` | array | لا | متغيرات القالب إن وجدت |

```json
{
  "phone": "201206610346",
  "phone_numer_id": 11,
  "template_name": "mazoom_call_permission_ar",
  "language": "ar"
}
```
- **Response (`200 OK`):**
```json
{
  "status": true,
  "http_code": 200,
  "data": {
    "messaging_product": "whatsapp",
    "contacts": [
      { "input": "201206610346", "wa_id": "201206610346" }
    ],
    "messages": [
      {
        "id": "wamid.HBgMMjAxMjA2NjEwMzQ2...",
        "message_status": "accepted"
      }
    ]
  }
}
```

---

### 3.4 بدء مكالمة صادرة (`connect`)
- **Method & URL:** `POST /admin/whatsapp_call/connect`
- **Headers:** `Authorization`, `Accept`, `Content-Type`
- **Body:**
  | الحقل | النوع | إجباري | الوصف |
  | :--- | :--- | :--- | :--- |
  | `phone` | string | نعم | رقم العميل بكود الدولة بدون `+` |
  | `phone_numer_id` | integer | نعم | `id` من جدول `new_settings` |
  | `session` | object | نعم (من ميتا) | كائن WebRTC يحتوي `sdp_type` و `sdp` |
  | `session.sdp_type` | string | نعم مع `session` | `"offer"` أو `"answer"` |
  | `session.sdp` | string | نعم مع `session` | نص الـ SDP الناتج من `RTCPeerConnection` |
  | `call_id` | string | لا | معرّف مخصص اختياري للمكالمة |

```json
{
  "phone": "201206610346",
  "phone_numer_id": 11,
  "session": {
    "sdp_type": "offer",
    "sdp": "v=0\r\no=- 461173... 2 IN IP4 127.0.0.1\r\n..."
  }
}
```
- **Response (`200 OK`):**
```json
{
  "status": true,
  "http_code": 200,
  "data": {
    "messaging_product": "whatsapp",
    "calls": [
      { "id": "wacid.HBgMMjAxMjA2NjEwMzQ2..." }
    ],
    "success": true
  }
}
```
- **Response (`400` - لو لم يُمرر `session`):**
```json
{
  "status": false,
  "http_code": 400,
  "data": {
    "error": {
      "message": "Parameter value is not valid",
      "code": 131009,
      "error_data": { "details": "Missing session parameter" }
    }
  }
}
```

---

### 3.5 إدارة مكالمة قائمة (`pre_accept` / `accept` / `reject` / `terminate`)
يُستخدم لإنهاء مكالمة صادرة (`terminate`) أو الرد/رفض مكالمة واردة من العميل (`pre_accept`, `accept`, `reject`).
- **Method & URL:** `POST /admin/whatsapp_call/action`
- **Headers:** `Authorization`, `Accept`, `Content-Type`
- **Body:**
  | الحقل | النوع | إجباري | القيم المسموحة | الوصف |
  | :--- | :--- | :--- | :--- | :--- |
  | `phone_numer_id` | integer | نعم | `exists:new_settings,id` | `id` من جدول `new_settings` |
  | `call_id` | string | نعم | - | معرّف المكالمة (`wacid...`) |
  | `action` | string | نعم | `pre_accept`, `accept`, `reject`, `terminate` | الإجراء المطلوب |
  | `session` | object | عند `accept` | `{ sdp_type: "answer", sdp: "..." }` | SDP Answer عند قبول مكالمة واردة |

```json
{
  "phone_numer_id": 11,
  "call_id": "wacid.HBgMMjAxMjA2NjEwMzQ2...",
  "action": "terminate"
}
```
- **Response (`200 OK`):**
```json
{
  "status": true,
  "http_code": 200,
  "data": {
    "success": true
  }
}
```

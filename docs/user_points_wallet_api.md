# User Points & Wallet API Documentation

توثيق كامل لواجهات المستخدم الخاصة بعرض رصيد المحفظة والنقاط واستبدال النقاط برصيد في المحفظة.

---

## Base URL & Authentication

- **Base URL:** `https://mazoom.online/api`
- **Middleware:** `IsUser` (`UserMiddleware`)
- **Headers المطلوبة:**

| Header | Value | Required | Description |
| :--- | :--- | :--- | :--- |
| `token` | `<user_token>` | Yes | توكن المستخدم المُرجع من `/api/login` (يُرسل في الهيدر باسم `token` وليس `Authorization: Bearer`) |
| `language` | `ar` أو `en` | No | لغة الاستجابة (الافتراضي `ar`) |
| `Accept` | `application/json` | Yes | نوع الاستجابة |

---

## آلية العمل (Business Logic)

1. **تحديد عملة المستخدم (`currency_id`):**
   - يتم أخذ `User.mobile_code` وإزالة أي رموز منه (مثل `+` أو `-` أو المسافات).
   - يتم مطابقته مع `MobileCodes.code` بعد إزالة الرموز منه أيضاً.
   - يتم جلب `currency_id` من سجل `MobileCodes` المطابق.
2. **جلب قيمة التحويل (`RedeemPoint`):**
   - يتم البحث داخل `RedeemPoint.wallet` عن العنصر الذي يطابق `currency_id` الخاص بالمستخدم للحصول على `mony`.
   - مع `RedeemPoint.point` (عدد النقاط المطلوبة لكل وحدة تحويل).
3. **حساب الاستبدال (بدون كسور):**
   - `units = floor(User.points / RedeemPoint.point)` (قسمة صحيحة بدون كسور).
   - `added_wallet = units * mony` (يُضاف إلى `User.wallet`).
   - `deducted_points = units * RedeemPoint.point` (يُخصم من `User.points`).
   - تُنفذ العملية داخل Database Transaction مع `lockForUpdate` لمنع التكرار المتزامن.

---

## 1. Fetch My Wallet & Points

- **Endpoint:** `GET /api/user/wallet_points`
- **الوصف:** جلب رصيد المحفظة الحالي، عدد النقاط، عملة المستخدم، ومعدل الاستبدال المتاح حالياً.
- **Params / Body:** لا يوجد.

### Success Response (`200 OK`)

```json
{
  "status": true,
  "data": {
    "wallet": 0,
    "points": 250,
    "currency_id": 4,
    "currency": {
      "id": 4,
      "en_name": "SAR",
      "ar_name": "ريال سعودي"
    },
    "redeem_rate": {
      "point": 100,
      "mony": 10,
      "currency_id": 4,
      "redeemable_units": 2,
      "redeemable_wallet": 20
    }
  }
}
```

#### Response Fields

| Field | Type | Description |
| :--- | :--- | :--- |
| `data.wallet` | `float` | الرصيد الحالي في محفظة المستخدم |
| `data.points` | `integer` | عدد النقاط الحالي للمستخدم |
| `data.currency_id` | `integer \| null` | معرف عملة المستخدم (أو `null` إذا لم يكن كود الدولة مربوطاً بعملة) |
| `data.currency` | `object \| null` | بيانات العملة (`id`, `en_name`, `ar_name`) |
| `data.redeem_rate` | `object \| null` | تفاصيل التحويل لعملة المستخدم (`point`, `mony`, `redeemable_units`, `redeemable_wallet`) |

---

## 2. Redeem Points to Wallet

- **Endpoint:** `POST /api/user/wallet_points/redeem`
- **الوصف:** تحويل جميع الوحدات الصحيحة المتاحة من نقاط المستخدم إلى رصيد في المحفظة حسب عملة المستخدم.
- **Params / Body:** لا يوجد (يعتمد على المستخدم المصادق عليه وإعدادات `RedeemPoint`).

### Success Response (`200 OK`)

مثال: المستخدم لديه `250` نقطة، والإعداد `100` نقطة = `10` ريال سعودي:

```json
{
  "status": true,
  "message": "Points redeemed successfully.",
  "data": {
    "wallet": 20,
    "points": 50,
    "currency_id": 4,
    "units": 2,
    "added_wallet": 20,
    "deducted_points": 200
  }
}
```

#### Response Fields

| Field | Type | Description |
| :--- | :--- | :--- |
| `data.wallet` | `float` | رصيد المحفظة الجديد بعد الإضافة |
| `data.points` | `integer` | النقاط المتبقية بعد الخصم |
| `data.currency_id` | `integer` | معرف العملة المستخدمة في التحويل |
| `data.units` | `integer` | عدد الوحدات الصحيحة التي تم استبدالها |
| `data.added_wallet` | `float` | المبلغ الذي تمت إضافته للمحفظة |
| `data.deducted_points` | `integer` | عدد النقاط التي تم خصمها |

---

### Error Responses

#### 1. نقاط غير كافية (`400 Bad Request`)
يحدث عندما يكون `User.points < RedeemPoint.point`:

```json
{
  "status": false,
  "message": "Insufficient points to redeem."
}
```

#### 2. عدم وجود عملة أو إعدادات تحويل (`404 Not Found`)

- إذا لم يكن كود دولة المستخدم مربوطاً بعملة في `mobile_codes`:
```json
{
  "status": false,
  "message": "User currency could not be resolved from mobile_code."
}
```

- إذا لم يتم ضبط إعدادات `RedeemPoint` بعد:
```json
{
  "status": false,
  "message": "Redeem points configuration is not available."
}
```

- إذا لم تكن عملة المستخدم مضافة داخل `RedeemPoint.wallet`:
```json
{
  "status": false,
  "message": "No redeem rate configured for user currency."
}
```

#### 3. خطأ مصادقة (`401 Unauthorized`)
إذا كان الهيدر `token` مفقوداً أو غير صحيح:

```json
{
  "status": false,
  "errNum": "E100",
  "msg": null
}
```

# Rich user chat messages

Both user and admin chat send endpoints accept `multipart/form-data`:

- User: `POST /api/user_chat/send_message`
- Admin or employee: `POST /api/admin/user_chat/send_message` (include `user_id`)

Existing fields remain supported: `msg`, `image`, `voice`, `client_msg_id`, and `reply_to_id`.

## New request fields

| Field | Form value | Notes |
| --- | --- | --- |
| `images[]` | One or more image files | Up to 10 images, each up to 20 MB |
| `video` | Video file | MP4, MOV, WEBM, or MKV, up to 100 MB |
| `quality` | `standard` or `hd` | Optional client-selected upload quality; the server stores the uploaded original and does not transcode it |
| `document` | Document file | PDF, Word, Excel, PowerPoint, CSV, TXT, ODT, or ODS, up to 50 MB |
| `location[lat]` | Number | Latitude from -90 to 90; required with a location |
| `location[lng]` | Number | Longitude from -180 to 180; required with a location |
| `location[address]` | Text | Optional address label |
| `location[is_live]` | `0` or `1` | Optional live-location indicator |
| `location[live_duration]` | Integer minutes | Optional, 1–1440 |
| `contact[name]` | Text | Required with a contact |
| `contact[phone]` | Text | Required with a contact |

Send at least one of `msg`, an existing or new file field, `location`, or `contact`.
The admin endpoint also requires `user_id`. The API chooses `message_type` on the server (`text`, `image`, `video`, `document`, `voice`, `location`, `contact`, or `mixed`).

`message_type` is stored on `user_chats`; files are stored as rows in `user_chat_attachments`, which supports multiple attachments per message. Location and contact data are stored as JSON in `user_chats.location` and `user_chats.contact`. Existing `image` and `voice` columns stay intact for older clients.
For live locations, the server adds `location.live_expires_at` based on `live_duration`; location updates themselves should be sent as subsequent location messages.

## Response fields

The normal message response includes:

```json
{
  "message_type": "mixed",
  "attachments": [
    {
      "id": 25,
      "type": "image",
      "url": "https://example.com/storage/user_chats/images/example.jpg",
      "name": "example.jpg",
      "mime_type": "image/jpeg",
      "size": 123456,
      "metadata": null
    }
  ],
  "location": {"lat": 29.3759, "lng": 47.9774, "address": "Kuwait City"},
  "contact": {"name": "Example", "phone": "+96500000000"}
}
```

Forwarding uses the existing endpoint `POST /api/user_chat/messages/{id}/forward` with `target_user_ids[]` on the admin side. It preserves message type, location, contact, and attachment references.

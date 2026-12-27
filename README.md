# BenchSMS

Self-hosted SMS/MMS gateway. Replaces paid SMS providers (Twilio etc.) with an
Android phone on a SIM: client apps POST to a plain HTTP API, the phone app
(BenchSMS.App) polls the outbox and sends/receives over the cellular network.

```
Client app ──POST {to,body}──► BenchSMS ──outbox poll──► BenchSMS.App (Android)
   ▲                            │                          │  SmsManager
   └────── webhook (Twilio form fields) ◄──── inbound ◄─────┘
```

## Components

- **This repo** -- the gateway server: CodeIgniter 4 (PHP 8.2+), SQLite by
  default (env-overridable to Postgres/MySQL), embedded admin UI.
- **BenchSMS.App** -- the Android companion app that owns the SIM.

## Run it

**From scratch on Debian 13** (bare-metal Apache or Docker):

```bash
./install.sh          # interactive: picks bare-metal or docker
./install.sh --bare   # or force one: --docker, --port, --domain, --password
```

Or manually:

```bash
cp env .env          # set ADMIN_PASSWORD + app.baseURL
docker compose up -d --build
# or locally:
composer install && php spark migrate && php spark serve --port 8085
```

Full walkthrough (server + phone + client wiring + ops): **[INSTALL.md](INSTALL.md)**.

Then open `/` -- log in with `ADMIN_PASSWORD`, go to **Settings**:

1. **API keys** -- create one for each client app.
2. **Generate pairing code** -- enter it in the Android app to pair the phone.
3. **Webhooks** -- add your app's inbound URL (e.g. TechBench's
   `https://<host>/api/webhooks/sms/{token}`) as an `inbound` webhook so
   received texts get pushed to it.

## Example client: TechBench

Any app that can POST JSON works -- the API is deliberately Twilio-shaped.
TechBench, for instance, uses its **Generic HTTP** SMS provider:

| Field | Value |
|---|---|
| POST Endpoint URL | `https://benchsms.example.com/api/v1/messages` |
| Authorization header value | `Bearer bsms_…` (the API key) |
| From Number | the phone's number (informational -- the SIM sends) |

The **twilio** provider also works: point it at
`POST /2010-04-01/Accounts/{anything}/Messages.json` -- same handler, Basic auth
where the password is your API key, accepts `To`/`From`/`Body`/`MediaUrlN`.

## API surface

### Client-facing (`Authorization: Bearer <api_key>`)

| Method | Path | Notes |
|---|---|---|
| `POST` | `/api/v1/messages` | `{to, body, from?, media?: [urls]}` **or** form `To/From/Body/MediaUrlN` → `{id, sid, status:"queued"}` |
| `GET` | `/api/v1/messages/{id\|sid}` | Twilio-flavoured status |
| `GET` | `/api/v1/messages?direction=&limit=` | List |
| `GET` | `/api/v1/status` | Device online/battery/signal + queue depth |

### Device-facing (`Authorization: Bearer <device_token>`)

| Method | Path | Notes |
|---|---|---|
| `POST` | `/api/v1/device/pair` | `{name, phone_number, code}` → `{device_id, token}` |
| `POST` | `/api/v1/device/heartbeat` | `{battery?, signal?, app_version?}` |
| `GET` | `/api/v1/device/outbox?limit=10` | Claims queued → `sending`, returns `{id,to,body,type,media[]}` |
| `POST` | `/api/v1/device/messages/{id}/result` | `{status: sent\|delivered\|failed, error?, segments?}` |
| `POST` | `/api/v1/device/inbound` | `{from, body?, type?, attachments?: [{mime,filename,data(b64)}]}` |
| `GET` | `/api/v1/device/attachment/{id}` | Download outbound MMS media |

### Media URLs in webhooks

Inbound MMS media is exposed as signed, unguessable URLs:
`GET /media/{attachment_id}/{token}` -- no auth header needed; the token is an
HMAC of the path. Included in webhook payloads as `MediaUrl0..N` +
`NumMedia` (Twilio convention).

## Message lifecycle

`queued` → (phone polls) → `sending` → `sent` / `failed` → (optional) `delivered`
Inbound arrives as `received`. `sent`/`failed` transitions fire `status`
webhooks; inbound fires `inbound` webhooks.

Webhook retries: up to 8 attempts, 2^n-minute backoff, driven by
`php spark benchsms:deliver` -- cron'd every minute in the Docker image.

## Notes / limits

- **Emoji/Unicode**: fully supported (UTF-8 end-to-end). Emoji switch SMS
  encoding to UCS-2, so segments shrink to ~70 chars -- handled by the app.
- **MMS**: supported both directions; the app must be the phone's *default SMS
  app* (it asks for the role on first run).
- **RCS**: not possible. Android exposes no API for third-party RCS -- it lives
  inside Google Messages/carrier infrastructure. Texts to RCS-enabled contacts
  simply fall back to SMS/MMS from the SIM, which is what you want for a
  Twilio-style replacement anyway.
- Single-phone design: one device = one SIM = the gateway's number.

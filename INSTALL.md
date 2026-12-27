# BenchSMS -- Setup Guide

Turn an Android phone with a SIM into an SMS/MMS gateway for your own apps
(anything that can POST HTTP -- TechBench is the reference client).
Three pieces:

| Piece | Where | What |
|---|---|---|
| `BenchSMS` | server | queue, API keys, webhooks, admin UI |
| `BenchSMS.App` | Android phone | sends/receives over the SIM |
| client app | e.g. TechBench | talks to BenchSMS via a plain-HTTP provider |

```
client app ──POST──► BenchSMS ──poll──► phone (SIM) ──send──► carrier
   ▲                  │                     ▲
   └── webhook ◄──────┴── inbound ◄─────────┘
```

---

## 1. Install the server

### Option A -- Docker (easiest)

```bash
git clone <repo> benchsms && cd benchsms
cp env .env    # set ADMIN_PASSWORD + app.baseURL first!
# or skip .env entirely: ADMIN_PASSWORD=secret docker compose up -d --build
docker compose up -d --build
```

Listens on `:8085` by default. SQLite lives in a named volume
(`benchsms-data`) -- back it up with `docker run --rm -v benchsms_benchsms-data:/v -v $PWD:/b alpine tar czf /b/benchsms-backup.tgz -C /v .`.

### Option B -- Bare metal (Debian 13)

```bash
git clone <repo> benchsms && cd benchsms
./install.sh            # pick "bare" or run: ./install.sh --bare
```

Installs Apache + PHP 8.4 + Composer, deploys to `/var/www/benchsms`,
writes `.env`, enables the site on port 8085, runs migrations, installs the
webhook-retry cron. Flags: `--port`, `--domain`, `--password`, `--docker`.

Manual equivalent (what the script does):

```bash
apt install apache2 cron git unzip curl php8.4 php8.4-cli php8.4-sqlite3 \
    php8.4-curl php8.4-mbstring php8.4-intl php8.4-xml php8.4-zip \
    libapache2-mod-php8.4 composer
composer install --no-dev --optimize-autoloader
# .env: CI_ENVIRONMENT=production, app.baseURL, ADMIN_PASSWORD
php spark migrate --all
```

### Option C -- Docker inside Debian 13

`./install.sh --docker` installs `docker.io` + `docker-compose-v2` if needed,
then `docker compose up -d --build`. Same `.env` knobs.

## 2. HTTPS

BenchSMS sees bearer tokens and message bodies -- put it behind TLS before
going anywhere near the internet. Easiest is a reverse proxy (nginx/caddy/
Traefik) terminating TLS and proxying to `:8085`, then set `app.baseURL` to
the `https://` URL (it's baked into webhook media links).

When proxying, tell BenchSMS to trust the proxy's forwarded headers or it
will see every client as the proxy IP (and won't mark session cookies
Secure):

```
# .env -- comma-separated IPs/subnets, optionally =HeaderName
app.trustedProxies = "127.0.0.1,10.0.0.0/8=X-Forwarded-For"
```

Direct Apache installs with `SSLEngine on` need nothing extra -- the app
detects HTTPS itself and sets the Secure cookie flag automatically.

## 2b. Security notes

- API keys, device tokens, media tokens and webhook secrets are stored as
  SHA-256/HMAC hashes only; plaintext is shown once at creation.
- Admin login is rate-limited (10 attempts / 5 min / IP) and all admin POSTs
  require CSRF tokens; sessions regenerate on login.
- Remote MMS media URLs are SSRF-guarded: private/reserved IPs and
  non-http(s) schemes are refused, DNS answers are validated and pinned for
  the fetch (rebinding-safe), redirects are re-validated per hop, and
  downloads cap at 5MB.
- Stored attachments serve with `nosniff` + a sandboxed CSP; active types
  (svg/html/xml/js/pdf) are forced to download.
- Device tokens can only read attachments belonging to their own messages.

## 3. Admin UI walkthrough

Log in at `http://host:port/` with `ADMIN_PASSWORD` (change it in
Settings → Admin password).

1. **API keys** → *Create key* -- copy it; it's shown once.
2. **Devices** → *Generate pairing code* -- 10-minute, single-use.
3. **Webhooks** → *Add* the TechBench inbound URL
   (`https://<techbench>/api/webhooks/sms/<token>` -- TechBench shows it in
   Settings → SMS). Optional signing secret adds an
   `X-BenchSMS-Signature: sha256=<hmac>` header if the receiver supports it.
4. **Send** → queue a test message to your own number.

## 4. Phone setup (BenchSMS.App)

1. Install the APK (`app-debug.apk` or build a release).
2. Open it, enter: server URL (`https://sms.example.com`), device name,
   the SIM's number in `+61…` form, and the pairing code.
3. Tap in order:
   - **Grant SMS permissions**
   - **Set as default SMS app** (required -- this is what unlocks MMS and
     the inbound hooks; on a dedicated gateway phone that's correct anyway)
   - **Pair with BenchSMS**
   - **Start gateway**
4. Tap **Exclude from battery optimisation** and accept the prompt. Doze is
   the #1 reason a gateway phone silently stops polling.
5. Set **poll interval** (seconds) and **messages per poll** -- defaults
   30s/10. The running gateway picks up changes without restarting.
6. Leave it on charge. The persistent notification = it's alive; tapping it
   opens the status screen.

Verification: dashboard shows the device **online** with battery/signal;
Messages shows your test SMS go `queued → sending → sent` and the webhook
delivery log shows a 200.

## 5. Client wiring (example: TechBench)

Settings → SMS → provider **Generic HTTP**:

| Field | Value |
|---|---|
| POST Endpoint URL | `https://benchsms/api/v1/messages` |
| Authorization header value | `Bearer bsms_…` (your API key) |
| From Number | the SIM's number (informational) |

Inbound texts flow: phone → BenchSMS → webhook → TechBench
`/api/webhooks/sms/{token}` → matched to customer → notification + thread.

The Twilio provider also works if you ever need it: BenchSMS serves
`POST /2010-04-01/Accounts/{any}/Messages.json` with form `To/From/Body`
and Basic auth where the password is the API key -- point the base URL at
BenchSMS instead of api.twilio.com.

## 6. Operations

- **Message states**: `queued → sending → sent/delivered/failed` (outbound),
  `received` (inbound). Stuck `sending` (>5 min) is re-claimed automatically;
  `queued` >24h fails as `expired`.
- **Webhook retries**: 8 attempts, exponential backoff, `php spark
  benchsms:deliver` runs it (cron'd every minute in both install paths).
- **DB**: SQLite file by default (`writable/benchsms.db`, in the docker
  volume on containers). Postgres/MySQL via `database.default.*` env vars.
- **Backups**: the DB + `writable/uploads/` (MMS media) are all state.

## 7. Troubleshooting

| Symptom | Likely cause |
|---|---|
| Device "offline" on dashboard | Phone asleep/offline, or service stopped -- open app, check status line |
| `queued` messages never send | Pairing token wrong (re-pair), no signal, or batch full -- check `Messages` for `failed` |
| SMS sends but no reply to TechBench | Webhook URL wrong or unreachable -- Settings → webhook **Test** button shows HTTP code; check delivery log |
| MMS receive silent | Needs mobile data ON the SIM + default SMS app; carrier MMSC quirks vary -- check `WAP_PUSH_DELIVER` reached the app |
| MMS send fails | `sendMultimediaMessage` needs default-SMS role; some carriers reject -- falls back to sending as SMS only if you add the media URL to body |
| `Invalid or expired pairing code` | Codes are single-use + 10 min -- generate a fresh one |

## 8. Limits / honest notes

- **RCS is impossible** for a third-party app on Android -- it's inside
  Google Messages/carrier infrastructure. Recipients on RCS get SMS/MMS.
- MMS is the fragile part: PDUs, carrier MMSC quirks, and APN routing vary.
  Test on the actual SIM/carrier before relying on it.
- Delivery reports depend on carrier support -- `sent` is always reported,
  `delivered` only when the network cooperates.
- One phone = one SIM = the gateway number. Outbound `from` is the SIM.

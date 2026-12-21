# Exposing the local stack through ngrok

How to let someone **outside the local network** open the app running on your
machine, for a one-off test or demo. This is not a production deploy.

## Architecture: one tunnel, never two

The rule this whole playbook hangs on. Frontend and backend run on different
ports, but **only the frontend port is tunneled**. The Quasar dev server proxies
`/api` to Laravel and the MinIO bucket path to MinIO, and the SPA calls the API
through a relative URL.

```
                       ┌─────────────────── your machine ───────────────────┐
                       │  quasar dev (8080)  ──/api────────►  nginx (8989)   │
visitor ──► ngrok ────►│    + SPA assets     ──/noxus-animals─►  minio (9000)│
  (https)              │                                                     │
                       └─────────────────────────────────────────────────────┘
```

With two tunnels the https frontend would have to call the API on another
domain: **CORS** between ngrok domains, and **mixed content** as soon as an
`http://localhost` URL is involved — which in the visitor's browser points at
*their* machine, not yours. One tunnel makes everything same-origin: no CORS, no
mixed content, and `config/cors.php` stays irrelevant.

## What is already configured

Both changes live in the frontend; the backend API needs none.

| File | Change |
|---|---|
| `frontend-noxus/quasar.config.js` → `build.env.API_URL` | `/api/` in dev (relative, not `http://localhost:8989/api/`) |
| `frontend-noxus/quasar.config.js` → `devServer` | `host: '0.0.0.0'`, `allowedHosts` wildcards, proxy for `/api` and `/noxus-animals`, both with `changeOrigin: false` |

`allowedHosts` uses wildcards (`.ngrok-free.app`), never a specific subdomain —
`ngrok http` mints a new one on every run. It is inert on the Vite 2 that
`@quasar/app-vite` v1 ships (host checking arrived in Vite 5.4.12) and starts
mattering after an upgrade.

**`changeOrigin: false` is not decoration.** Vite's string shorthand
(`'/api': 'http://localhost:8989'`) quietly sets `changeOrigin: true`, which
replaces the incoming `Host` header with the target's. That breaks MinIO's
signature check outright (verified: `SignatureDoesNotMatch` with the shorthand,
`200` with the object form) and would point Laravel's redirects at
`localhost:8989` — the visitor's own machine. Hence the object form for both rules.

`host: '0.0.0.0'` rather than the more common `host: true`: app-vite v1
interpolates `true` literally and prints — and auto-opens — `http://true:8080`.
ngrok itself would work either way, since the agent connects over loopback; the
bind matters only for reaching the dev server from another device on the LAN.

The one backend value that *does* change per session is `AWS_ENDPOINT_PUBLIC` —
see below. `scripts/share-ngrok.sh` handles it.

## Photos and documents (MinIO) — the project-specific catch

`AnimalImageResource` and `DocumentResource` hand the browser **presigned** MinIO
URLs built from the `s3_public` disk, whose endpoint is `AWS_ENDPOINT_PUBLIC`.
Left at `http://localhost:9000`, every image in a shared demo resolves to the
visitor's own machine and is blocked as mixed content.

The fix keeps the single-tunnel rule, and it works because presigned URLs here
are **path-style** — `{endpoint}/{bucket}/{key}?X-Amz-...`:

1. Set `AWS_ENDPOINT_PUBLIC=https://<sub>.ngrok-free.app` (the tunnel origin, no
   path). Presigned URLs then come out as
   `https://<sub>.ngrok-free.app/noxus-animals/<key>?X-Amz-...` — same origin as
   the page.
2. The dev server proxies `/noxus-animals` to `localhost:9000` **without
   rewriting the path and with `changeOrigin: false`**. SigV4 signs both the
   request path and the `Host` header, so MinIO recomputes the signature over
   exactly what was signed and accepts it.

Never add a path prefix to the endpoint (`.../minio`): stripping it in the proxy
breaks the signature, and keeping it makes MinIO read the prefix as the bucket
name.

## Running it

```sh
cd backend-noxus  && docker compose up -d
cd frontend-noxus && npm run dev
ngrok http 8080                          # the FRONTEND port, never 8989

cd backend-noxus && ./scripts/share-ngrok.sh up
```

`share-ngrok.sh up` backs up `.env` to `.env.backup`, points
`AWS_ENDPOINT_PUBLIC` at the live tunnel, sets `APP_DEBUG=false`, verifies every
layer, and prints the link. Config is not cached here, so `.env` takes effect on
the next request — no `config:clear`, no container restart.

Tearing down:

```sh
./scripts/share-ngrok.sh down    # restores .env
# Ctrl+C on ngrok and on quasar dev
cd backend-noxus && docker compose down
```

`./scripts/share-ngrok.sh status` shows which ports are up, the current `.env`
values, and the live tunnel URL.

## Verifying by hand

Test the layers in order — it isolates exactly where things broke. `401` means
Laravel answered and the route requires auth; `403` is MinIO's `AccessDenied` on
the private bucket, i.e. MinIO answered.

`Accept: application/json` is required on the API probes: without it Laravel
treats the call as a browser navigation and answers `302` to the login route
instead of `401`.

```sh
A='Accept: application/json'
curl -s -o /dev/null -w "%{http_code}\n" -H "$A" http://localhost:8989/api/users      # 401 backend
curl -s -o /dev/null -w "%{http_code}\n" -H "$A" http://localhost:8080/api/users      # 401 /api proxy
curl -s -o /dev/null -w "%{http_code}\n" http://localhost:8080/noxus-animals/         # 403 minio proxy
curl -s -o /dev/null -w "%{http_code}\n" -H "$A" -H "ngrok-skip-browser-warning: true" \
     https://SUB.ngrok-free.app/api/users                                             # 401 tunnel
curl -s -o /dev/null -w "%{http_code}\n" -H "$A" -H "ngrok-skip-browser-warning: true" \
     -X POST -H "Content-Type: application/json" -d '{"email":"a@b.c","password":"x"}' \
     https://SUB.ngrok-free.app/api/auth/login                                        # 401/422 POST
```

To rehearse the whole thing — script included — without opening a public tunnel,
pretend the dev server itself is the tunnel:

```sh
TUNNEL_URL=http://localhost:8080 ./scripts/share-ngrok.sh up
./scripts/share-ngrok.sh down
```

That exercises every layer including a freshly presigned MinIO object fetched
back through the proxy, which is the part most likely to break.

## Known traps

**ngrok's warning page (free plan).** The first visit shows an interstitial; the
visitor clicks "Visit Site", a cookie is set, and later `fetch` calls pass
through. Without that click the first fetch receives HTML instead of JSON. In
`curl`, bypass it with `ngrok-skip-browser-warning: true` — browsers never send
that header on their own.

**The URL changes on every `ngrok http`.** No fixed subdomain on the free plan.
The `allowedHosts` wildcard means no reconfiguration, but the link must be
re-shared, and `share-ngrok.sh up` must be re-run so the presigned URLs are
signed for the new host.

**The auth cookie is already tunnel-safe.** `AuthController::respondWithToken`
issues the `token` cookie with `Secure` + `SameSite=None` and no `Domain`. It
works on `http://localhost` (a secure context for browsers) and on the https
tunnel, host-only, with nothing to change.

**Piping a build to `tail` hides progress.** `docker compose up --build 2>&1 |
tail -30` prints nothing until it finishes. Leave long builds unpiped.

**The PHP image build takes minutes the first time** (extension compilation),
then is instant. Only pass `--build` when the `Dockerfile` changed.

## Before sharing the link

- **`APP_DEBUG=false`** — with debug on, any error returns a stack trace with
  paths and env vars, MinIO credentials and `JWT_SECRET` included. The script
  sets it.
- **The URL is public.** Anyone holding the link reaches the login page. To gate
  it: `ngrok http 8080 --basic-auth "user:senha"`.
- **Seeded demo data only.** The tunnel exposes whatever is in the local MySQL
  and the MinIO bucket — no real adopter, donor or volunteer records.
- **Take the tunnel down when you are done.** Do not leave it running.

## When ngrok is not the right tool

| Situation | Better option |
|---|---|
| Show it to someone, once | **ngrok** (this playbook) |
| Reach it from your own phone/laptop | **Tailscale** — private network, nothing public |
| Needs to stay up for days | **Cloudflare Tunnel** — free, fixed URL, own domain |
| Router port forwarding | Usually a dead end — Brazilian ISPs use CGNAT |

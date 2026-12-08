# heimdall-gusgato: plan

> Status: **v2, approved by Tom 2026-12-04.** Phases 0–1 done; Phase 2 (accounts) parked by Tom; redesign added (direction **B, Glass**, chosen 2026-12-04). v1 was written 2026-12-04 from a read-only recon of upstream `linuxserver/Heimdall` @ `v2.8.5` (`1d1f324`, 2026-12-01) and `linuxserver/docker-heimdall` @ `cd84b15` (2026-11-28). Nothing has been built. Tom's answers to the open questions (2026-12-04) are in §7.

## 1. Goal

One self-hosted dashboard that keeps Heimdall's tile/user/app model and adds:

1. **Multi-user** on one instance (Tom and Eva, separate tiles)
2. **Mobile / PWA** (installs to the iPhone home screen)
3. **Live status** per tile, polled server-side
4. **Multi-host awareness** (barad-dûr, minas-tirith, isengard): container state on linked tiles, group/filter by host
5. **Redesign (Glass):** a modular dashboard. Widgets sit on a 12-column snap grid that you rearrange by drag and drop, and the layout is saved per user. Desktop comes first and the layout scales down for the PWA.
6. **Custom backgrounds:** each user uploads their own image, which sits behind frosted-glass panels, with their own accent colour.
7. **Live widgets:** first batch is internet (UniFi), weather, shared calendar, DAS 1 free space and "needs attention"; then Beszel host stats and more
8. (nice-to-have) per-app stats through enhanced apps

**Done when** one instance serves Tom and Eva separately, each with their own layout, background and accent; it installs on iPhone, shows live status on every tile, shows Beszel/UniFi/Kuma widgets and host grouping for all 3 hosts; both old Heimdalls are retired, and Notion + the repo are updated.

## 2. What upstream actually is (recon findings)

| Area | Finding | Handoff said |
|---|---|---|
| Framework | Laravel **13**, PHP `^8.4` (image ships PHP 8.5) | Laravel 11 ⚠️ wrong |
| Assets | **Vite 8** + `laravel-vite-plugin`, jQuery 3, bootstrap-sass 3, Sortable, select2. `npm run dev` output in `public/build` **is committed**; `vendor/` is committed too | Laravel Mix ⚠️ wrong |
| DB | SQLite at `/config/www/app.sqlite`. Migrations **run automatically on boot** when needed (`AppServiceProvider::needsDBUpdate`) | — |
| Tests | PHPUnit 12, Feature + Unit suites (dash roles, SSRF, import/export, CSRF…) | — |

### 2a. Users and auth

- `users`: `username` (unique), `email`, `avatar`, `password` (nullable), `autologin` (uuid), `public_front`, `remember_token`.
- `items.user_id` → **tiles are already per user**. Settings are per user via `setting_user` pivot.
- **User id 1 is the admin.** Only user 1 can manage users (`CheckAllowed` middleware).
- A user with **no password is open to anyone** who can reach the app. `public_front` makes that user's dash and tag pages public even with a password.
- With no session, the app shows the first user with `public_front`, else user 1. `/userselect` lists users; `/autologin/{uuid}` logs in a user with no password prompt, so that link is a bearer credential.
- ⇒ Multi-user (#3) is mostly configuration: two users, both with passwords, `public_front` off for both, no autologin links shared. Code work is small: a "remember me" default for phones, and hiding the user picker if wanted.

### 2b. Enhanced apps

- The app list comes from `APP_SOURCE` (default `https://appslist.heimdall.site/`). The PHP class for each enhanced app is **downloaded at runtime** into `/config/www/SupportedApps` and executed. That is a supply-chain point, and it is noted for §6.
- Live stats run when the **browser** calls `GET /get_stats/{id}` and the server then fetches the app. Fetches go through `SafeUrlFetcher`, which blocks private addresses unless `ALLOW_INTERNAL_REQUESTS=true`. On a LAN dashboard that flag is effectively required, so it becomes a documented setting of this app, not a finding.

### 2c. Tiles

- `items`: `title, colour, icon, url, description, pinned, order, type (0 item / 1 tag), class, appid, appdescription, role, user_id`, soft deletes. Tags are items with `type=1`, linked through `item_tag`.
- New columns for this fork (status target, host, container) are additive migrations. ⚠️ Once they run, the DB can't go back to stock Heimdall without a restore, so back up appdata first.

### 2d. How the LSIO image builds and starts

- `Dockerfile`: `FROM ghcr.io/linuxserver/baseimage-alpine-nginx:3.24`, PHP 8.5 extensions, nginx fastcgi params, opcache with `validate_timestamps=0`. It downloads the **release tarball** of `linuxserver/Heimdall` into `/app/www-tmp`.
- `init-heimdall-config` (s6): on a new container it moves `/app/www-tmp` to `/app/www`. It symlinks only **data** into `/config/www` (avatars, backgrounds, icons, logs, `SupportedApps`, `app.sqlite`, `.env`, `searchproviders.yaml`), and generates `APP_KEY` on first run.
- **Answer to handoff Q4:** the code is **not** copied into `/config`. It lives in the image layer, and `/config` holds only data. So an **overlay works**: take the pinned LSIO image and swap `/app/www-tmp` for the fork's code. No separate PHP-FPM/nginx image is needed.
- Background work: s6 `svc-queue` runs `artisan queue:work database`. **There is no scheduler.** Live status needs one more s6 service that runs `artisan schedule:work`.

## 3. Proposed architecture

```
ghcr.io/thattomjohnson/heimdall-gusgato:<semver>     (multi-arch: amd64 + arm64)
  FROM lscr.io/linuxserver/heimdall:<pinned upstream tag>
  - replace /app/www-tmp with this fork's tree (vendor + public/build built in CI)
  - add s6 svc-scheduler  → php artisan schedule:work
/config  (bind mount, same layout as stock → existing appdata can be copied in)
```

- **Status (#1):** a scheduled job checks each tile's status target every N seconds through `SafeUrlFetcher` (bounded timeout, no redirects followed to other hosts). It stores `status, http_code, latency_ms, checked_at` in a new `item_status` table. The dash reads the cache through one JSON endpoint. **The browser never contacts the targets** (no CORS or mixed content, and it works off-LAN).
- **Multi-host (#5):** one `HostProvider` interface. The first implementation calls the **Portainer API directly**: one main Portainer with 3 environments if the 2026-11-28 consolidation plan lands, otherwise 3 Portainers. Results are cached server-side, and tiles link to `host + container`. Use the least-privileged Portainer account that can read the environments, and keep token values only in the Portainer env UI.
- **Host and exposure:** runs on **isengard** (Docker Desktop, `host.docker.internal` for local targets), with a **public Cloudflare Tunnel route behind an Access policy** (household OTP) for Eva. This route is a **recorded doctrine exception** (§6).
- **Glass shell + grid (#5):** keep Blade + server rendering (no SPA). Add **gridstack.js**, a vanilla JS library, pinned at build time and bundled by Vite. It provides drag, snap and resize on a 12-column grid, plus a one-column layout for phones. A new `widgets` table has `id, user_id, type, x, y, w, h, config (json)`. Below 768 px the grid becomes one column in the saved order (no separate phone layout for now; add one only if the one-column order isn't good enough). Layouts are edited on a wider screen. Tiles move inside an **Apps** widget (each widget is a tag group, or All with tabs), so the existing items, tags and import/export keep working. An "Edit layout" mode turns on dragging, and Save posts the layout to one JSON endpoint. Out of edit mode the grid is static, so nothing moves by accident on a phone.
- **Custom backgrounds (#6):** upstream already stores **one background image per user**: Settings → Background image is saved in `setting_user`, and the file goes to `/config/www/backgrounds`. The fork builds on that:
  - an **Appearance** panel in the user menu with a live preview, so a background doesn't have to be set through the Settings table;
  - a separate optional **phone image**, used under about 700 px wide, with fall back to the desktop image;
  - **fit + focal point**, by tapping the part of the image that must stay in view on narrow screens;
  - **dim** and **glass blur** sliders, so text stays readable over busy photos;
  - an **accent colour** picker that suggests a colour taken from the image;
  - limits on uploads: the browser resizes the longest edge to 3840 px and re-saves as JPEG, which strips EXIF (phone photos carry GPS) and converts HEIC where the browser can open it; the server accepts JPEG, PNG or WebP up to 10 MB.
  - Upstream's SVG backgrounds are turned off, which removes the sanitizer path from this feature.
  - With no image set, the user gets a plain dark default.
  - Background files are served from `storage/` without a login check. That is acceptable because names are random hashes and the public route is behind Access. It is noted, not changed.
- **Widgets (#7):** every widget reads from a **server-side cache** filled by the scheduler. The browser polls one JSON endpoint and never talks to Beszel, UniFi or Kuma directly. Each source uses a read-only credential: a Beszel read-only user, a UniFi local API key with view-only rights, and a Kuma API key or a status-page JSON. Values are `${VAR}` in the Portainer env UI. Each one gets a register row.
  - **Internet (UniFi):** WAN up/down, ISP latency and loss, last speed test, and outages in the past 24 h, from the gateway's local API (`192.168.1.1`, reachable from isengard's Docker Desktop, tested 2026-12-01). Uses a view-only local API key `${UNIFI_API_KEY}`.
  - **Weather:** Open-Meteo (free, no key). The location comes from `${WEATHER_LAT}` / `${WEATHER_LON}` in the Portainer env UI and is never committed, because this repo is public.
  - **Shared calendar:** Google Calendar's "Secret address in iCal format" as `${CALENDAR_ICS_URL}`. That address is a credential: Tom enters it, it is never logged, and the widget shows only event times and titles. Read-only, next 7 days, fetched every 15 min, available to both users.
  - **DAS 1 free space:** from the native disk-stats helper on barad-dûr (containers only see the VM disk). Shows free space and an estimated "days until full".
  - **Needs attention:** one list combining monitors down in Kuma, unhealthy Portainer stacks and Diun updates.
  - **Later:** a custom API widget (admin only, host allowlist, keys only as env names), notes, links, Plex/Jellyfin now playing via Tautulli, Sonarr/Radarr upcoming, qBittorrent + VPN check, Librarium, Beszel. Not AdGuard (being retired). Mealie dinner only if Mealie runs again.
- **PWA (#3):** `manifest.webmanifest`, icons (180/192/512 + maskable), a service worker that caches **the app shell only** (never the dash HTML or the status JSON), iOS `apple-mobile-web-app-*` meta tags, `viewport-fit=cover` + safe-area insets, a responsive tile grid. PWAs need HTTPS for the service worker.

## 4. Branching and upstream sync

- `2.x` (upstream default branch, fork created 2026-12-04 at `1d1f324` = `v2.8.5`) stays an exact mirror of upstream (fast-forward only).
- Work happens on **`gusgato`** (default branch of the fork). Feature branches → PR → `gusgato`.
- `deploy` ref moved by CI after a version-bump PR merges (homelab rule 5).
- On each upstream release: merge the upstream tag into `gusgato` in a PR. Never rebase `gusgato`.

## 5. Phases (each ends at a hard stop for Tom)

| # | Phase | Output | Gate |
|---|---|---|---|
| 0 | Recon + plan | `PLAN.md` | ✅ 2026-12-04 |
| 1 | Packaging | Overlay image `0.1.0`, CI → GHCR, git-backed Portainer stack on isengard | ✅ 2026-12-04 |
| 2 | Accounts | admin + tom + eva, Eva's tiles and cats background moved, Access app then `apps.` route | ⏸ parked by Tom (manual steps A–C sent) |
| 3 | **Glass shell + grid** | `0.2.0`: Glass dashboard at `/` (upstream's at `/classic`), gridstack edit mode, `widgets` table + `PUT /widgets`, Apps widget (tabs, or one tag), clock widget, per-user layout, migrations on every start | Tom tries it on his Mac and phone |
| 4 | **Custom backgrounds** | `0.3.0`: Appearance panel (menu → Appearance, live preview): desktop picture (stored in upstream's `background_image`, so `/classic` matches) + optional phone picture, focus point, darken, glass blur, accent (from picture, 6 presets, custom); browser shrinks to 3840 px and re-saves as JPEG (drops EXIF, opens HEIC where the browser can); server takes JPEG/PNG/WebP ≤ 10 MB; replaced files kept on disk | Tom and Eva each set theirs |
| 5 | PWA | Manifest, icons, SW (shell only), iOS meta, safe areas | Installs on Tom's and Eva's iPhones |
| 6 | Live status | Scheduler checks, `item_status`, **status dot on the tile** (up / down / not checked), optional LAN check URL | Tom checks the dots against reality |
| 7 | **Live widgets** | `0.4.0` (Tom moved this ahead of 5 and 6 on 2026-12-08): `feeds` cache table filled by `gusgato:feeds` (scheduler, every minute; weather 10 min, internet 1 min, calendar 15 min), `GET /widgets/data`, Add widget → Weather (Open-Meteo, °F/mph, 5 days), Internet (UniFi `stat/health`: up/down, latency, last speed test, availability, outages this dashboard saw in 24 h; API key, view-only local account as fallback), Calendar (secret iCal address, next 7 days, recurring events expanded with sabre/vobject). Next `0.5.0`: DAS 1 space → needs attention | Tom enters WEATHER_LAT/LON, UNIFI_API_KEY and CALENDAR_ICS_URL in Portainer |
| 8 | Multi-host | Portainer API provider, host chip on tiles, filter by host | Tom creates the least-privilege token |
| 9 | Per-app stats | Enhanced-app work, vendored | Optional |

Each phase is a PR that bumps the version (0.2.0, 0.3.0, …), ships through CI and is followed by a git-backed redeploy. Back up appdata before any phase that adds a migration (3, 4, 6, 7).

## 6. Homelab constraints that apply

- Pinned tags only (base image and ours), never `:latest`. Keep the previous tag for rollback.
- Explicit `ipam` on the next free `10.200.N.0/24` **for the chosen host** (checked live and against repo pins at Phase 1).
- Secrets only in the Portainer stack env UI: `APP_KEY` stays in `/config/www/.env` (generated), Portainer token(s) as `${VAR}`.
- Rule 5: Tom's own app → GHCR image + git-backed Portainer stack; `middle-earth` gets a pointer README, not a copy of the compose.
- **Doctrine exception (Tom, 2026-12-04):** this app runs on isengard **and** gets a public Tunnel route, although doctrine says nothing on isengard is Tunnel-routed and a Portainer-token holder (§10) never gets a route. It must be written into Notion Doctrine as a dated exception, with its reason, in the same sitting as the Phase 1 deploy and before the route exists. Conditions that still apply: an Access policy before the route goes live (rule 12 is not waived), both app users have passwords and `public_front` off, no autologin links, and a least-privilege Portainer token.
- Enhanced-app code downloaded at runtime from `APP_SOURCE`: pin or vendor the apps used, and consider pointing `APP_SOURCE` at nothing.
- Same-sitting Notion Services row + register rows + Changelog for every deploy and retirement.

## 7. Decisions (Tom, 2026-12-04)

| # | Question | Answer |
|---|---|---|
| 1 | Placement | **isengard** |
| 2 | Eva's access | **Public route behind Access**, as a doctrine exception (§6). Eva also has Tailscale. |
| 3 | Upstream sync | **Merge** each upstream tag into `gusgato` through a PR, never rebase (Portainer polls that branch) |
| 4 | Packaging | **GHCR + git-backed Portainer stack** (rule 5); the image is `ghcr.io/thattomjohnson/heimdall-gusgato:<semver>` |
| 5 | Status | "Up" = any 2xx/3xx from the server-side check. Each tile gets an optional LAN check URL for tiles whose public URL is behind Access. Checks run every 60 s. |
| 6 | Host data | **Portainer API directly** |
| 7 | Redesign order | Design → PWA → status → multi-host; mockups before code |
| 8 | Look | **B, Glass** (frosted panels over the user's background), from the canvas https://claude.ai/artifact/YCAWHB1aa5MLFLXULVSuyM |
| 9 | Layout | Modular, drag and drop on a snap grid, live widgets (Beszel, UniFi, …) |
| 10 | Form factor | Desktop first, scaled for the PWA |
| 11 | Personalisation | Per-user background **(custom upload)** and accent |
| 12 | Status | On the tile |
| 13 | Phone background | **Yes**: a separate optional phone image, falling back to the desktop one |
| 14 | Eva's first background | Her cats picture from the old Heimdall (copied by hand in Phase 2 or 4) |
| 15 | First widgets (2026-12-08) | Internet via UniFi, weather, Google shared calendar (both users); plus DAS space and needs attention, as suggested |

Still to settle in Phase 1: the next free `10.200.N.0/24` on isengard and the LAN port (checked live), and the public hostname (reuse `eva.` or a new name).

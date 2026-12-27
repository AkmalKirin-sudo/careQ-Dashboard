# CareQ — Agent Handoff Document

> **Built by:** AI coding agent (OpenCode + GLM)
> **Date:** 26 December 2026
> **Repo:** `C:\laragon\www\careq_system` · GitHub `AkmalKirin-sudo/careQ-Dashboard`
> **Live:** https://careq-dashboard.wasmer.app (main) · https://careq-ticket.wasmer.app (redirector)

---

## 1. What the System Is

**CareQ** is a Final Year Project: a geofenced outpatient queue system for Malaysian public clinics (*Klinik Kesihatan*).

- **Stack:** Laravel 13 (PHP 8.3), MySQL (Wasmer managed, `fr-roub1`), Tailwind CSS v4, Alpine.js, Chart.js, Laravel Echo + Pusher (ap1), PWA (service worker + manifest)
- **Modular monolith:** one repo, two Wasmer apps (staff dashboard + patient PWA redirector)
- **89 tests / 536 assertions** — all passing

### Core flow

```
Draw Ticket (geofence 5 km verified) → scheduled
  → Check In (geofence 100 m verified) → waiting
    → Call to Room → engaged
      → Finish Session → completed
                    ↘ No-Show/Timeout → missed
```

FSM 5-state (`scheduled`, `waiting`, `engaged`, `completed`, `missed`) — **do not add/change states or FIFO `sequence_number` ordering**.

---

## 2. Branch Structure

| Branch | Status |
|---|---|
| `main` | Old version — not merged yet |
| `design` | Bento redesign + DESIGN.md v2 (merged into feature branch) |
| `feature/departure-alert-busyness` | **Current branch — all recent work** (22 commits ahead of `main`, 58 files, +3832 lines) |

**Important:** the live system runs on `feature/departure-alert-busyness`. Merge to `main` has not been done — the user hasn't decided yet.

---

## 3. Wasmer Config Files

**`app.yaml`** (dashboard, fast OVH France instance near DB) — GITIGNORED (has APP_KEY + DB password):

```yaml
kind: wasmer.io/App.v0
name: careq-dashboard
owner: akmalkirin-sudo
package: .
env:
  APP_KEY: base64:tzi+68osP9cr8s5BPSbkL7zXkLm/eOLpuUoGijjLlFM=
  APP_DEMO_MODE: "true"
  DB_HOST: db.fr-roub1.bengt.wasmernet.com
  DB_PORT: '20184'
  DB_DATABASE: db_4cac6441
  DB_USERNAME: user_f3580909
  DB_PASSWORD: pw_A4yufZ2nOvA2wC6FuXdHpeOuOewyYvYF
  MYSQL_SSL_VERIFY_OFF: "true"
  SESSION_DRIVER: database
  CACHE_STORE: database
  BROADCAST_CONNECTION: pusher
  PUSHER_APP_ID: "2219241"
  PUSHER_APP_KEY: 7a3e9741502f41e89570
  PUSHER_APP_SECRET: 327c71e573091d3ab409
  PUSHER_APP_CLUSTER: ap1
regions:
  - fr-roub1
app_id: da_nzrI7tJUaDP7
```

**`app-ticket.yaml`** (DB-free redirector) — also GITIGNORED:

```yaml
kind: wasmer.io/App.v0
name: careq-ticket
owner: akmalkirin-sudo
package: .
env:
  # Same as app.yaml BUT:
  APP_URL: https://careq-ticket.wasmer.app
  SESSION_DRIVER: array      # redirect path never touches the DB
  CACHE_STORE: array
regions:
  - fr-roub1
app_id: da_nkPI5tJUNW5q
```

**Wasmer Deploy:**
```powershell
$token = 'wap_417be4e3502c46dcb5f477975b6efb74b39d1493d32a44ecbb273a565cab1e00'  # fresh token Dec 26 (old token expired)
$wasmer = "C:\Program Files (x86)\Wasmer\bin\wasmer.exe"
& $wasmer deploy --non-interactive --publish-package --token $token --path app.yaml
& $wasmer deploy --non-interactive --publish-package --token $token --path app-ticket.yaml
```

**Remote Migrate/Seeder:**
```powershell
$env:DB_HOST='db.fr-roub1.bengt.wasmernet.com'; $env:DB_PORT='20184'; $env:DB_DATABASE='db_4cac6441'; $env:DB_NAME='db_4cac6441'; $env:DB_USERNAME='user_f3580909'; $env:DB_PASSWORD='pw_A4yufZ2nOvA2wC6FuXdHpeOuOewyYvYF'; $env:MYSQL_SSL_VERIFY_OFF='true'
php artisan migrate --force
php artisan db:seed --class=ClinicDemoSeeder --force   # run before every demo (tickets are date-scoped)
```

**Demo accounts:** `staff@careq.test` / `password` (staff) · `admin@careq.test` / `password` (admin, can void + settings page)

---

## 4. Domain Architecture

### Entities (6, ERD-conformant)

| Model | Key fields |
|---|---|
| `Clinic` | name, code, lat/lon, `outer_radius_m` (5 km), `inner_radius_m` (100 m), `moh_wait_target_mins` (60) |
| `Patient` | full_name, phone, `session_token` (UUID = device identity, no accounts) |
| `QueueTicket` | uuid (capability token), `ticket_number` (A-xxx), `sequence_number` (daily atomic FIFO counter), `queue_date`, `state` (FSM enum), `source` (online/walk_in), geofence booleans, `initial_distance_m`, `estimated_travel_mins`, `departure_alert_sent_at`, `room_id`, timestamps |
| `ConsultationRoom` | clinic_id, room_number, `status` (available/occupied) |
| `TicketStateLog` | full FSM audit trail — only FSM transitions, never touched by non-FSM features |
| `User` | role (admin/staff/doctor), clinic_id |

### Services

| File | Responsibility |
|---|---|
| `QueueStateMachineService` | FSM engine: `issueTicket` (lockForUpdate + atomic unique counter), `transition` (guards: room occupancy + inner geofence for patients), `ticketsForDashboard`, broadcast + departure alert re-eval for queue-advancing events |
| `GeofenceService` | Haversine `distanceToClinic`, `verify`, `markVerified` (raw GPS discarded immediately — only booleans persisted), static `coordinatesOffsetFrom` |
| `QueueEstimatorService` | Service mean (min 3 samples or 10 min fallback), active rooms, travel estimate (25 km/h urban), wait estimate (FIFO / rooms × service), `getBusynessSnapshot` (zero PII) |
| `DepartureAlertService` | "Leave Now" evaluator: scheduled + distance > inner → if wait ≤ travel + buffer → one-shot latch (conditional update) + broadcast `DepartureAlertTriggered` |

### Controllers

| File | Routes |
|---|---|
| `Api\PatientPwaController` | `POST /api/pwa/tickets/draw` (records scalar distance, GPS discarded), `GET /api/pwa/tickets/{uuid}`, `GET /api/pwa/clinics/{clinic}/busyness`, `POST /check-in`, `POST /demo-check-in` (staff attestation) |
| `PatientPwaController` | PWA pages: `/queue` (draw), `/queue/ticket/{uuid}`, `/pwa-offline` |
| `StaffDashboardController` | `/dashboard`, `POST /queue/simulate`, `POST /queue/walk-in`, ticket actions (call/finish/timeout/no-show/void), `GET /dashboard/data`, `GET /queue/logs`, `GET /admin/settings` (admin-only) |

### Middleware

- **`RedirectTicketHost`** (global): `careq-ticket.*` host = DB-free redirector — every non-static path → 302 to `careq-dashboard.wasmer.app` (path preserved; the instance is far from the DB, Hobby plan offers no region control). Static assets (icons/fonts/manifest/sw/build) served directly.
- `throttle:20,1` (draw), `throttle:30,1` (check-in), `throttle:60,1` (busyness/status)

---

## 5. Features Built (reverse chronological)

### Phase 2+ (Dec 20-26, branch `feature/departure-alert-busyness`)

1. **Dr. Bear PWA redesign** (`design (1).md`):
   - 4 hand-coded bear SVG poses (wave/pin/thumbs/point) in `public/bear/`
   - Speech bubble = status channel (errors need no banner; aria-live)
   - No-scroll height budgets: Home 635px / Ticket 564-604px
   - Bottom sheets: Live Queue, GPS demo (+ Demo Check-In on ticket), QR, Extras
   - Sticky action bar (released while keyboard open)
   - Waiting focus: "Ahead of you" as the biggest number (32px)
   - Room call card: green gradient `#065F46→#047857`, `PROCEED TO ROOM X` 26px
   - Collapsed GPS demo pill (36px) showing the active mode

2. **Gemini review — all 6 defects fixed:**
   - Sidebar 1:1 contrast → slate-300 (>10:1)
   - Header 30px overflow → KPIs moved out of the sticky bar
   - `window.prompt()` walk-in → accessible modal (focus trap + Escape + validation)
   - RBAC: `GET /admin/settings` page (admin-only, read-only: clinic/geofence/rooms/staff)
   - `APP_DEMO_MODE` config gate (GPS simulator, Demo Check-In button)
   - Public registration disabled (404), login title, placeholder

3. **Departure Alert ("Leave Now"):**
   - `initial_distance_m` + `estimated_travel_mins` recorded at draw (GPS discarded immediately)
   - Trigger: wait ≤ travel + buffer(5) → one-shot latch `departure_alert_sent_at` → broadcast `DepartureAlertTriggered` on `ticket.{uuid}`
   - Hook after call/finish/no-show/timeout (outside transaction, try/catch — can never fail the FSM)
   - PWA: amber banner + vibrate + chime + notification

4. **Public Busyness:**
   - `GET /api/pwa/clinics/{clinic}/busyness` — Quiet/Moderate/Busy tier, counts, estimates, hourly arrivals chart, **zero PII**
   - PWA status card: level badge, 3 chips, Popular-Times mini chart, refresh per clinic + Echo (debounced 1.5s) + 60s poll

### Design Phase (Dec 13-15, branch `design` — now merged into feature)

5. **Full DESIGN.md v2 redesign:** bento dashboard, obsidian nav rail, hero gradient card + sparkline, MOH ring, 5-color state pills + icons, Plus Jakarta Sans self-hosted (10 woff2, ~110KB), PWA ticket card + busyness, sw.js precache
6. **Room occupancy guard:** FSM rejects CallToRoom into an occupied room (locked-row, race-safe) + dropdown marks "— in use"
7. **Auto-refresh race condition:** monotonic generation guard (stale responses can't overwrite fresh state)
8. **Polish:** pill-style dropdowns, MOH ring dead-center number, analytics in Malaysian clinic hours (fixed UTC bug → charts were empty), tab order restored, buttons inside ticket strip, greeting timezone, PWA state pills

### Phase 2 (Dec 12, branches `main`/`design`)

9. **Walk-in check-in** (staff at counter, no GPS flag faking):
   - `source` column (online/walk_in), FSM allows `CheckIn` by `actorType=staff` as physical attestation
   - Lavender Walk-in badge (not fake GPS chips)
   - Accessible modal (focus trap, validation) replacing `window.prompt`
10. **Demo Check-In (Skip GPS)**: server simulates 40 m (real geofence + FSM still run)
11. **Viva GPS presets** always visible + QR cross-device restore (anonymous session adopt)

### Phase 1.5 (Dec 12)

12. **Geofence API** `POST /api/tickets/{uuid}/location` + Pusher integration

### Phase 1 (Dec 8-12)

13. **FSM engine** + audit log + RBAC + void tickets (admin, soft-delete) + ERD (6 entities)

---

## 6. PWA & UI

### Frontend file structure

```
resources/js/pwa.js        — patient PWA logic (draw, ticket, sheets, bear bubble, GPS demo, Echo subs, chime)
resources/js/dashboard.js  — staff dashboard JS (KPIs, charts, actions, walk-in modal, generation guard)
resources/css/app.css      — design tokens (CSS vars §15.1) + components (bear-bubble, sheet, sticky-bar, room-card, skeleton)
resources/css/fonts.css    — @font-face Plus Jakarta Sans (self-hosted 10 woff2)
resources/views/patient/   — draw, ticket, offline (Dr. Bear per stage)
resources/views/staff/     — dashboard, logs, settings (admin)
resources/views/layouts/   — pwa (gradient canvas), app (obsidian rail)
public/bear/               — 4 Dr. Bear SVG poses (~2KB each)
public/sw.js               — service worker (precache shell + fonts + bears; /api/ & /queue/ never cached)
```

### Critical ID contracts (JS↔Blade)

**Draw page:** `bubble-title`, `bubble-text`, `bs-level/dot/label`, `bs-waiting/scheduled/wait`, `lq-serving/next-up`, `sheet-bs-*`, `bs-chart`, `bs-chart-hours`, `draw-button`, `gps-status`, `error-box`, `resume-card`

**Ticket page:** `ticket-card`, `room-card`, `completed-card`, `missed-card`, `state-badge`, `ticket-number`, `ws-status/text`, `last-updated`, `chip-outer/inner`, `bubble-title/text`, `bear-pose`, `travel-pill`, `waiting-ahead/engaged-count/waiting-total`, `focus-ahead/engaged/waiting`, `checkin-section/button`, `departure-banner`, `qr-image`, `notify-button`

**Tests** depend on strings: `Viva Demo GPS Toggle`, `Simulated 2.8 km`, `Simulated 45 m`, `Back to queue`, `skeleton` — don't remove.

---

## 7. Danger Zone (Guardrails — DO NOT VIOLATE)

1. **Don't add/change the 5 FSM states** or FIFO `sequence_number`
2. **Don't store raw GPS (lat/lon)** — only scalar distance + booleans
3. **Walk-ins (`source=walk_in`)** carry no distance → structurally excluded from departure alerts
4. **No external routing/AI APIs** — all calculations are deterministic, server-side
5. **`config/careq.php`** has all tuning: default_service_mins, travel speed, buffer, busyness thresholds
6. **`ticket_state_logs`** is FSM-only — non-FSM features never write to it
7. **`APP_DEMO_MODE=true`** in viva production; set `false` for real patients (bypasses geofence)
8. **`RedirectTicketHost` middleware** must stay global — the ticket app instance has no good DB (regional latency); it only serves (redirect +) static assets
9. **Wasmer token `wap_417be...`** — don't commit to repo; it lives in `app.yaml` / `app-ticket.yaml` (gitignored)

---

## 8. Known Issues & Limitations

| Issue | Status | Notes |
|---|---|---|
| `main` branch behind 22 commits | Not merged yet | Once user confirms: `git checkout main && git merge feature/departure-alert-busyness` |
| Wasmer Hobby plan: no region control | Workaround active | careq-ticket = DB-free redirector; upgrade Pro or contact support to move region to fix fully |
| PWA layer `backdrop-blur` | Skipped | Low-end device perf rule (DESIGN.md §15.1) — use solid frosted |
| Real web push | Not built | Notifications only work while page is open; add VAPID web push for future work |
| BM/EN localization | Not built | Strings use `__()` (EN); add `lang/ms/` for future |
| CSV audit log export | Not built | Future work (Gemini review Phase 3) |
| `single_concurrency` scaling | Removed | Caused request starvation; default placement now concurrent |

---

## 9. Quick Commands

```powershell
# Tests
php artisan test --compact                          # 89 tests, ~40s (SQLite memory)

# Build frontend
npm run build

# Run local (MySQL Laragon must be running)
php artisan serve --port=8000

# Deploy both apps
$token = 'wap_417be4e3502c46dcb5f477975b6efb74b39d1493d32a44ecbb273a565cab1e00'
& "C:\Program Files (x86)\Wasmer\bin\wasmer.exe" deploy --non-interactive --publish-package --token $token --path app.yaml
& "C:\Program Files (x86)\Wasmer\bin\wasmer.exe" deploy --non-interactive --publish-package --token $token --path app-ticket.yaml

# Post-deploy verification
curl.exe -s "https://careq-dashboard.wasmer.app/api/pwa/clinics/1/busyness"
curl.exe -s -o NUL -w "%{http_code}" "https://careq-ticket.wasmer.app/"     # 302 → careq-dashboard/queue
```

---

## 10. Viva Verification (checklist)

```
1.  ▶  careq-dashboard.wasmer.app/queue           — Dr. Bear waving + bubble + Quiet + sticky bar
2.  ▶  GPS toggle → "Simulated 2.8 km" → Draw      — scheduled ticket + "Almost there" + travel pill + sticky check-in
3.  ▶  GPS toggle → "Simulated 45 m" → Check In    — waiting + "You're next!" + big AHEAD number
4.  ▶  Staff → Call to Room                       — green room card + PROCEED TO ROOM X + vibrate + chime
5.  ▶  Staff → Finish Session                     — mint card + Dr. Bear waving + Draw New Ticket
6.  ▶  Walk-in modal                              — Register Walk-in (Counter) → name + phone → accessible modal
7.  ▶  Admin settings                             — admin login → Admin link on sidebar → clinic/rooms/staff
8.  ▶  Busyness card                              — Popular-Times card with current hour coral
9.  ▶  Departure alert                            — draw remote + queue nearly empty → immediate alert
10. ▶  QR restore                                 — scan QR → ticket page on another device (device adopts session)
```

---

*This document was written by the AI agent that built CareQ from scratch to finish. All code, tests, deployments, and verification were done against production.*

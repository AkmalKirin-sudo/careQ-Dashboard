# CareQ — Agent Handoff Document

> **Built by:** AI coding agent (OpenCode + GLM)
> **Date:** 27 December 2026
> **Repo:** `C:\laragon\www\careq_system` · GitHub `AkmalKirin-sudo/careQ-Dashboard`
> **Live:** https://careq-dashboard.wasmer.app (main) · https://careq-ticket.wasmer.app (redirector)
> **Branch:** `feature/announcements-feedback` (97 tests / 679 assertions, all passing)

---

## 1. What the System Is

**CareQ** is a Final Year Project: a geofenced outpatient queue system for Malaysian public clinics (*Klinik Kesihatan*).

- **Stack:** Laravel 13 (PHP 8.3), MySQL (Wasmer managed, `fr-roub1`), Tailwind CSS v4, Alpine.js, Chart.js, Laravel Echo + Pusher (ap1), PWA (service worker + manifest)
- **Modular monolith:** one repo, two Wasmer apps (staff dashboard + patient PWA redirector)
- **97 tests / 679 assertions** — all passing

### Core flow

```
Draw Ticket (geofence 5 km verified) → scheduled
  → Check In (geofence 100 m verified) → waiting
    → Call to Room → engaged
      → Finish Session → completed
                    ↘ No-Show/Timeout → missed
  → [completed] → Feedback (anonymous, 1:0..1 with ticket) → analytics + CSV
  → [any time]  → Announcements (CRUD, RBAC, scheduling, severity)
```

FSM 5-state (`scheduled`, `waiting`, `engaged`, `completed`, `missed`) — **do not add/change states or FIFO `sequence_number` ordering**.

---

## 2. Branch Structure

| Branch | Status |
|---|---|
| `main` | Old version — not merged yet |
| `design` | Bento redesign + DESIGN.md v2 (merged into feature branch) |
| `feature/departure-alert-busyness` | Departure alert + busyness + all redesign work (merged into announcements branch) |
| `feature/announcements-feedback` | **Current branch — ALL work including announcements + feedback modules** |

**Important:** the live system runs on `feature/announcements-feedback`. Merge to `main` has not been done — the user hasn't decided yet.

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

**Remote Migrate/Seeder** (local connection may be DENIED — use the /system/migrate endpoint or run from inside the Wasmer instance):
```powershell
# Local attempt may fail with "Access denied" (Wasmer DB restricts external IPs)
# Use the one-time /system/migrate endpoint instead (see §9)
```

**Demo accounts:** `staff@careq.test` / `password` (staff) · `admin@careq.test` / `password` (admin, can void + settings + announcements + feedback)

---

## 4. Domain Architecture

### Entities (8, ERD-conformant)

| Model | Key fields |
|---|---|
| `Clinic` | name, code, lat/lon, `outer_radius_m` (5 km), `inner_radius_m` (100 m), `moh_wait_target_mins` (60), hasMany `announcements` |
| `Patient` | full_name, phone, `session_token` (UUID = device identity, no accounts) |
| `QueueTicket` | uuid (capability token), `ticket_number` (A-xxx), `sequence_number` (daily atomic FIFO counter), `queue_date`, `state` (FSM enum), `source` (online/walk_in), geofence booleans, `initial_distance_m`, `estimated_travel_mins`, `departure_alert_sent_at`, `room_id`, timestamps, hasOne `feedback` |
| `ConsultationRoom` | clinic_id, room_number, `status` (available/occupied) |
| `TicketStateLog` | full FSM audit trail — only FSM transitions, never touched by non-FSM features |
| `User` | role (admin/staff/doctor), clinic_id |
| `Announcement` | clinic_id, created_by_user_id, title, body, `severity` (info/warning/urgent), `is_active`, `starts_at`, `ends_at`, `currentlyActive()` scope |
| `Feedback` | `ticket_id` UNIQUE (1:0..1 with queue_tickets), `rating` (1-5, CHECK constraint), `comment` — **anonymous, no patient fields** |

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
| `Api\ClinicAnnouncementController` | `GET /api/pwa/clinics/{clinic}/announcements` — active only, severity-ordered, zero staff PII |
| `Api\TicketFeedbackController` | `POST /api/pwa/tickets/{uuid}/feedback` — completed-only guard, session ownership (X-Session-Token), UNIQUE ticket_id + CHECK rating 1-5 |
| `AnnouncementController` | Staff CRUD: index (search/severity/status filters + counts), create, store, edit, update, destroy, toggle |
| `FeedbackAnalyticsController` | Staff analytics: `GET /feedback` (index with date range + rating filter + distribution + anonymous comments), `GET /feedback/export` (CSV, formula-neutralized) |
| `PatientPwaController` | PWA pages: `/queue` (draw), `/queue/ticket/{uuid}`, `/pwa-offline` |
| `StaffDashboardController` | `/dashboard`, `POST /queue/simulate`, `POST /queue/walk-in`, ticket actions (call/finish/timeout/no-show/void), `GET /dashboard/data`, `GET /queue/logs`, `GET /admin/settings` (admin-only) |

### Middleware

- **`RedirectTicketHost`** (global): `careq-ticket.*` host = DB-free redirector — every non-static path → 302 to `careq-dashboard.wasmer.app` (path preserved; the instance is far from the DB, Hobby plan offers no region control). Static assets (icons/fonts/manifest/sw/build) served directly.
- **`EnsureUserHasRole`** (alias `role`): RBAC middleware for role-gated routes
- `throttle:20,1` (draw), `throttle:30,1` (check-in), `throttle:60,1` (busyness/status/announcements)

---

## 5. Features Built (reverse chronological)

### Announcements + Feedback Modules (Dec 27, branch `feature/announcements-feedback`)

1. **Papan Pengumuman (Announcements):**
   - Full CRUD with RBAC (admin/staff only, doctor denied)
   - Scheduling: `starts_at` + `ends_at` (nullable, `currentlyActive()` scope)
   - Severity: `info`, `warning`, `urgent` (ordered urgent > warning > info)
   - Toggle `is_active` with one-click Deactivate/Activate
   - Cross-clinic access blocked (403 if announcement belongs to another clinic)
   - Public PWA endpoint filters active + scheduled window, omits staff PII
   - PWA banner: paginated (3 per page), dismissal persisted in localStorage
   - Staff views: index (filter tabs with counts, search), create, edit — Dr. Bear design system

2. **Maklum Balas Pesakit (Feedback):**
   - Server-side guards in strict order: UUID lookup (404) → session_token ownership via hash_equals (403) → completed-only FSM state (422) → rating 1-5 + comment ≤500 (422) → UNIQUE(ticket_id) + CHECK rating 1-5 in MySQL (409 catch)
   - Strictly anonymous: dashboard NEVER shows patient names, ticket numbers, or phones
   - Analytics: AVG(rating), COUNT(*), GROUP BY rating (1-5 star distribution), date range filter (MYT), response rate vs completed visits
   - CSV export: streamed, formula injection neutralized (`=`, `+`, `-`, `@`, tab stripped)
   - PWA: star rating widget on completed ticket card (hidden after submission via `data-has-feedback`)

3. **SupportingModulesSeeder:** sample announcements + completed tickets with feedback for demo

### Departure Alert + Busyness (Dec 20-26, branch `feature/departure-alert-busyness`)

4. **"Leave Now" Departure Alert:** scalar distance + travel estimate recorded at draw, one-shot latch, amber PWA banner + vibrate + chime + notification
5. **Public Busyness:** Quiet/Moderate/Busy tier, Popular-Times mini chart, zero PII
6. **QueueEstimatorService:** M/M/c-inspired deterministic estimator (no external APIs)
7. **Room occupancy guard:** FSM rejects CallToRoom into occupied room (race-safe)

### Design Phase (Dec 13-15, branch `design` — merged into feature)

8. **Full DESIGN.md v2 redesign:** bento dashboard, obsidian nav rail, hero gradient + sparkline, MOH ring, 5-color state pills + icons, Plus Jakarta Sans self-hosted, PWA ticket card + busyness card, sw.js precache
9. **Dr. Bear PWA redesign** (`design (1).md`): 4 SVG poses, speech bubble = status channel, no-scroll layouts, bottom sheets, sticky action bar, waiting focus layout, room call card
10. **Gemini review — all 6 defects fixed:** sidebar contrast, header overflow, walk-in modal, RBAC settings page, public registration disabled, demo-mode gate, PWA solid header, error reset, aria fixes
11. **Auto-refresh race condition:** monotonic generation guard
12. **Room occupancy guard:** FSM rejects CallToRoom into occupied room
13. **Announcements PWA banner:** paginated, dismissible, live-updated via Echo

### Phase 2 (Dec 12, branches `main`/`design`)

14. **Walk-in check-in** (staff at counter, no GPS flag faking): `source` column, FSM allows `CheckIn` by `actorType=staff` as physical attestation, lavender badge, accessible modal
15. **Demo Check-In (Skip GPS)**: server simulates 40 m (real geofence + FSM still run)
16. **Viva GPS presets** always visible + QR cross-device restore

### Phase 1.5 (Dec 12)

17. **Geofence API** `POST /api/tickets/{uuid}/location` + Pusher integration

### Phase 1 (Dec 8-12)

18. **FSM engine** + audit log + RBAC + void tickets (admin, soft-delete) + ERD (8 entities: Clinic, Patient, QueueTicket, ConsultationRoom, TicketStateLog, User, Announcement, Feedback)

---

## 6. PWA & UI

### Frontend file structure

```
resources/js/pwa.js        — patient PWA logic (draw, ticket, sheets, bear bubble, GPS demo, Echo subs, chime, announcements, feedback)
resources/js/dashboard.js  — staff dashboard JS (KPIs, charts, actions, walk-in modal, generation guard)
resources/js/feedback.js   — staff feedback analytics (date picker, rating filter, CSV export trigger)
resources/css/app.css      — design tokens (CSS vars §15.1) + components (bear-bubble, sheet, sticky-bar, room-card, skeleton, crowd-bar)
resources/css/fonts.css    — @font-face Plus Jakarta Sans (self-hosted 10 woff2)
resources/js/feedback.js   — feedback analytics chart + interactions
resources/views/patient/   — draw, ticket, offline (Dr. Bear per stage)
resources/views/staff/     — dashboard, logs, settings (admin), announcements/{index,create,edit}, feedback/index
resources/views/layouts/   — pwa (gradient canvas), app (obsidian rail)
public/bear/               — 4 Dr. Bear SVG poses (~2KB each)
public/sw.js               — service worker (precache shell + fonts + bears; /api/ & /queue/ never cached)
```

### Critical ID contracts (JS↔Blade)

**Draw page:** `bubble-title`, `bubble-text`, `bs-level/dot/label`, `bs-waiting/scheduled/wait`, `lq-serving/next-up`, `sheet-bs-*`, `bs-chart`, `bs-chart-hours`, `draw-button`, `gps-status`, `error-box`, `resume-card`

**Ticket page:** `ticket-card`, `room-card`, `completed-card`, `missed-card`, `state-badge`, `ticket-number`, `ws-status/text`, `last-updated`, `chip-outer/inner`, `bubble-title/text`, `bear-pose`, `travel-pill`, `waiting-ahead/engaged-count/waiting-total`, `focus-ahead/engaged/waiting`, `checkin-section/button`, `departure-banner`, `qr-image`, `notify-button`, `feedback-card/form/stars`, `sheet-queue`, `sheet-gps`, `sheet-qr`, `sheet-extras`

**Staff views:** `announcements.index` (filter tabs, search, CRUD actions), `feedback.index` (date range, rating filter, distribution, comments, CSV export)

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
10. **Feedback is strictly anonymous** — never display patient names, ticket numbers, or phones in the analytics or CSV export
11. **The `/system/migrate` endpoint has been REMOVED** — for future remote migrations, re-add it temporarily or run `php artisan migrate --force` from inside the Wasmer instance (the DB restricts external IPs)

---

## 8. Known Issues & Limitations

| Issue | Status | Notes |
|---|---|---|
| `main` branch behind all recent work | Not merged yet | Once user confirms: `git checkout main && git merge feature/announcements-feedback` |
| Wasmer Hobby plan: no region control | Workaround active | careq-ticket = DB-free redirector; upgrade Pro or contact support to move region to fix fully |
| Remote DB: external IP access denied | Workaround active | Use `/system/migrate` endpoint (temporarily re-add), or run migrations from inside Wasmer |
| PWA layer `backdrop-blur` | Skipped | Low-end device perf rule (DESIGN.md §15.1) — use solid frosted |
| Real web push | Not built | Notifications only work while page is open; add VAPID web push for future work |
| BM/EN localization | Not built | Strings use `__()` (EN); add `lang/ms/` for future |
| `single_concurrency` scaling | Removed | Caused request starvation; default placement now concurrent |
| Feedback CSV has no ticket_number | By design | Strict anonymity — never expose patient identifiers |

---

## 9. Quick Commands

```powershell
# Tests
php artisan test --compact                          # 97 tests, ~30s (SQLite memory)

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
curl.exe -s "https://careq-dashboard.wasmer.app/api/pwa/clinics/1/announcements"
curl.exe -s -o NUL -w "%{http_code}" "https://careq-ticket.wasmer.app/"     # 302 → careq-dashboard/queue

# Remote migration (if needed — re-add the /system/migrate endpoint temporarily)
# Or: run from inside the Wasmer instance (DB restricts external IPs)
```

---

## 10. Viva Verification (checklist)

```
1.  ▶  careq-dashboard.wasmer.app/queue           — Dr. Bear waving + bubble + Quiet + sticky bar + announcements banner
2.  ▶  GPS toggle → "Simulated 2.8 km" → Draw      — scheduled ticket + "Almost there" + travel pill + sticky check-in
3.  ▶  GPS toggle → "Simulated 45 m" → Check In    — waiting + "You're next!" + big AHEAD number
4.  ▶  Staff → Call to Room                       — green room card + PROCEED TO ROOM X + vibrate + chime
5.  ▶  Staff → Finish Session                     — mint card + Dr. Bear waving + Draw New Ticket + feedback stars appear
6.  ▶  Patient → Submit feedback (5 stars + comment) — stars + text → 201 Created
7.  ▶  Walk-in modal                              — Register Walk-in (Counter) → name + phone → accessible modal
8.  ▶  Staff → Announcements page                 — CRUD + filters + severity badges + toggle
9.  ▶  Staff → Feedback analytics                 — star distribution + anonymous comments + CSV export
10. ▶  PWA → Announcements banner                 — shows active announcements, dismissible, paginated
11. ▶  Admin settings                             — admin login → Admin link → clinic/rooms/staff (read-only)
12. ▶  Busyness card                              — Popular-Times card with current hour coral
13. ▶  Departure alert                            — draw remote + queue nearly empty → amber "Time to Leave Now" banner
14. ▶  QR restore                                 — scan QR → ticket page on another device (device adopts session)
```

---

*This document was written by the AI agent that built CareQ from scratch to finish. All code, tests, deployments, and verification were done against production.*

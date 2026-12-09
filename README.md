# CareQ — Geofenced Clinic Queue System

**A real-time outpatient queue management system for Malaysian public clinics (*Klinik Kesihatan*).**

CareQ digitises the clinic waiting room: patients join a virtual queue verified by GPS geofencing, while staff manage the queue from a live dashboard with strict state-machine guarantees, WebSocket updates, and MOH waiting-time analytics.

> Final Year Project — Phase 1 (Staff Web Dashboard & Backend)

---

## ✨ Features

### Queue Engine
- **Deterministic 5-State FSM** (Moore-type) — every ticket follows a strict transition map; invalid jumps are rejected with `HTTP 422`
- **Concurrency-safe ticket issuance** — sequence numbers (`A-001`, `A-002`, …) are allocated inside `DB::transaction()` with `lockForUpdate()`, preventing duplicates during morning surges
- **Complete audit trail** — every transition and void is logged to `ticket_state_logs` with actor, timestamp, and reason
- **Soft delete (void)** — admin-only, requires a reason, preserves the audit trail; sequence numbers are never reused
- **Privacy-preserving geofencing** — only verification booleans are stored (`outer_geofence_verified` / `inner_geofence_verified`), never raw GPS history

### Staff Dashboard
- **Live KPI summary** — 5 state counters, mean waiting time (turns red above the 60-min MOH benchmark), no-show ratio
- **5-state control panel** — tabs ordered along the patient journey (Off-Site → On-Site → In Consultation → Completed → Missed), with per-state action buttons and per-tab search
- **Real-time sync** — Laravel Reverb WebSockets push every queue change to all open staff screens instantly (no page refresh)
- **Operational analytics (Chart.js)** — hourly arrivals (bar), live queue composition (doughnut), mean wait vs MOH target (line with threshold)
- **Audit log page** — searchable, filterable (all events / voided), paginated
- **RBAC** — `admin`, `staff`, `doctor` roles enforced via Laravel Policies

### Design
- 60-30-10 color system: `#F6F6F6` canvas · `#C7FFD8`/white surfaces · `#161D6F` navy accent
- Mobile-first responsive layout, pill-button language, consistent CareQ branding across landing, login, register, and dashboard

---

## 🖥 Tech Stack

| Layer | Technology |
|---|---|
| Framework | Laravel 13 (PHP 8.3) |
| Database | MySQL 8.4 (InnoDB) |
| Auth | Laravel Breeze (Blade) + custom RBAC |
| Real-time | Laravel Reverb + Laravel Echo |
| Frontend | Tailwind CSS, Alpine.js, Chart.js, Vite |
| Testing | PHPUnit (48 tests, 242 assertions) |
| Code style | Laravel Pint |

---

## 🔄 The 5-State Queue FSM

```mermaid
stateDiagram-v2
    [*] --> scheduled : e1 draw_ticket
    scheduled --> waiting : e2 check_in (100 m geofence)
    scheduled --> missed : e5 check_in_timeout
    waiting --> engaged : e3 call_to_room (requires room)
    waiting --> missed : e5 no_show
    engaged --> completed : e4 finish_session
    completed --> [*]
    missed --> [*]
```

- `completed` and `missed` are **terminal (immutable)** — no transitions out
- Admin **void** is *not* a state transition: it soft-deletes the ticket and writes a final `ticket_voided` audit entry

---

## 🗄 Database Schema

| Table | Purpose |
|---|---|
| `clinics` | Clinic profile + geofence config (`outer_radius_m`, `inner_radius_m`, `moh_wait_target_mins`) |
| `users` | Staff accounts with `clinic_id` FK and `role` enum |
| `queue_tickets` | Tickets with `uuid`, state, state timestamps, geofence booleans, unique `(clinic_id, queue_date, sequence_number)` |
| `ticket_state_logs` | Immutable audit trail: `from_state`, `to_state`, `event_name`, `actor_type`, `notes` |

---

## 🚀 Local Setup

### Prerequisites
- PHP 8.3+, Composer 2, Node.js 18+, MySQL 8 (or Laragon)

### Install

```bash
git clone https://github.com/AkmalKirin-sudo/careQ-Dashboard.git careq
cd careq

composer install
npm install

cp .env.example .env
php artisan key:generate
```

Configure the database in `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=careq
DB_USERNAME=root
DB_PASSWORD=
```

Create the database and seed demo data:

```bash
mysql -u root -e "CREATE DATABASE careq CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
php artisan migrate --seed
```

### Run

```bash
# Terminal 1 — web server
php artisan serve            # http://127.0.0.1:8000

# Terminal 2 — WebSocket server (required for live updates)
php artisan reverb:start     # ws://127.0.0.1:8080
```

Frontend assets are pre-built (`public/build/`). To rebuild during development: `npm run dev`.

### Demo Accounts

| Role | Email | Password |
|---|---|---|
| Staff | `staff@careq.test` | `password` |
| Admin | `admin@careq.test` | `password` |

The seeder creates **Klinik Kesihatan Jasin** (lat 2.3100, lon 102.4300) with 15 demo tickets spread across all 5 states — the dashboard and charts render immediately. **Re-run the seeder each demo day** so tickets carry today's date:

```bash
php artisan db:seed --class=ClinicDemoSeeder --force
```

---

## ✅ Testing

```bash
php artisan test              # full suite (48 tests)
vendor/bin/pint               # code style
```

Coverage highlights: FSM transition guards, invalid-transition 422s, terminal immutability, sequence-number allocation (incl. after voids), RBAC (staff cannot void), audit-trail retention, dashboard rendering and live data endpoints.

---

## 📁 Project Structure

```
app/
├── Enums/                  # TicketState, TicketEvent, UserRole
├── Events/                 # QueueStateUpdated (ShouldBroadcastNow), QueueTicketVoided
├── Exceptions/             # InvalidStateTransitionException (renders 422)
├── Http/Controllers/       # StaffDashboardController + auth controllers
├── Models/                 # Clinic, QueueTicket, TicketStateLog, User
├── Policies/               # QueueTicketPolicy (void = admin only)
├── Services/               # QueueStateMachineService — the FSM engine
database/
├── migrations/             # clinics, queue_tickets, ticket_state_logs, RBAC, soft deletes
├── seeders/ClinicDemoSeeder.php
resources/
├── js/dashboard.js         # Chart.js + Echo listeners + live rendering
└── views/staff/            # dashboard.blade.php, logs.blade.php
routes/web.php              # dashboard + 7 queue action routes
```

---

## 🗺 Roadmap

- **Phase 1 (this repo)** — backend, FSM engine, WebSockets, RBAC, staff dashboard ✅
- **Phase 2** — Patient Mobile PWA (live GPS geofencing, `ticket.{uuid}` private channel, ticket drawing, self check-in)

---

## 📄 License

Academic project — Final Year Project submission. © 2026

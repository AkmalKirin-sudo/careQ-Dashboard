# CareQ — Agent Handoff Document

> **Dibina oleh:** AI coding agent (OpenCode + GLM)
> **Tarikh:** 26 Disember 2026
> **Repo:** `C:\laragon\www\careq_system` · GitHub `AkmalKirin-sudo/careQ-Dashboard`
> **Lokasi Live:** https://careq-dashboard.wasmer.app (utama) · https://careq-ticket.wasmer.app (redirector)

---

## 1. Apa Sistem Ini

**CareQ** ialah FYP (Final Year Project): sistem giliran pesakit luar (outpatient) ber-geofence untuk klinik kesihatan awam Malaysia (*Klinik Kesihatan*).

- **Stack:** Laravel 13 (PHP 8.3), MySQL (Wasmer managed, `fr-roub1`), Tailwind CSS v4, Alpine.js, Chart.js, Laravel Echo + Pusher (ap1), PWA (service worker + manifest)
- **Seni bina modular monolith:** satu repo, dua app Wasmer (staff dashboard + patient PWA redirector)
- **89 ujian / 536 assertion** — semua lulus

### Aliran teras

```
Draw Ticket (geofence 5 km verified) → scheduled
  → Check In (geofence 100 m verified) → waiting
    → Call to Room → engaged
      → Finish Session → completed
                    ↘ No-Show/Timeout → missed
```

FSM 5-state (`scheduled`, `waiting`, `engaged`, `completed`, `missed`) — **jangan tambah/ubah state atau FIFO ordering `sequence_number`**.

---

## 2. Struktur Branch

| Branch | Status |
|---|---|
| `main` | Versi lama — belum digabungkan (merge) |
| `design` | Reka bentuk (Redesign) bento + DESIGN.md v2 (digabungkan dalam feature branch) |
| `feature/departure-alert-busyness` | **Branch semasa — semua kerja terkini** (22 komitmen (commit) di hadapan (ahead of) `main`, 58 fail, +3832 baris) |

**Penting:** sistem langsung (live) berjalan pada branch `feature/departure-alert-busyness`. Penggabungan (merge) ke `main` belum dibuat — pengguna belum memutuskan.

---

## 3. Fail Konfigurasi Wasmer

**`app.yaml`** (dashboard, instance pantas OVH Perancis dekat DB) — GITIGNORED (ada APP_KEY + DB password):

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

**`app-ticket.yaml`** (redirector DB-free) — juga GITIGNORED:

```yaml
kind: wasmer.io/App.v0
name: careq-ticket
owner: akmalkirin-sudo
package: .
env:
  # Sama seperti app.yaml TAPI:
  APP_URL: https://careq-ticket.wasmer.app
  SESSION_DRIVER: array      # redirect path tak sentuh DB
  CACHE_STORE: array
regions:
  - fr-roub1
app_id: da_nkPI5tJUNW5q
```

**Penyediaan Semula Wasmer (Deploy):**
```powershell
$token = 'wap_417be4e3502c46dcb5f477975b6efb74b39d1493d32a44ecbb273a565cab1e00'  # token baharu Dec 26 (token lama tamat tempoh)
$wasmer = "C:\Program Files (x86)\Wasmer\bin\wasmer.exe"
& $wasmer deploy --non-interactive --publish-package --token $token --path app.yaml
& $wasmer deploy --non-interactive --publish-package --token $token --path app-ticket.yaml
```

**Migrasi/Seeder jarak jauh (remote):**
```powershell
$env:DB_HOST='db.fr-roub1.bengt.wasmernet.com'; $env:DB_PORT='20184'; $env:DB_DATABASE='db_4cac6441'; $env:DB_NAME='db_4cac6441'; $env:DB_USERNAME='user_f3580909'; $env:DB_PASSWORD='pw_A4yufZ2nOvA2wC6FuXdHpeOuOewyYvYF'; $env:MYSQL_SSL_VERIFY_OFF='true'
php artisan migrate --force
php artisan db:seed --class=ClinicDemoSeeder --force   # jalankan sebelum setiap demo (tiket adalah terikat pada tarikh/takrif)
```

**Akaun demo:** `staff@careq.test` / `password` (staf) · `admin@careq.test` / `password` (pentadbir, boleh membatalkan (void) + halaman tetapan (settings page))

---

## 4. Seni Bina Domain

### Entiti (6, akurat ERD)

| Model | Kunci (Key) |
|---|---|
| `Clinic` | name, code, lat/lon, `outer_radius_m` (5 km), `inner_radius_m` (100 m), `moh_wait_target_mins` (60) |
| `Patient` | full_name, phone, `session_token` (UUID = identiti peranti, tiada akaun) |
| `QueueTicket` | uuid (token keupayaan (capability)), `ticket_number` (A-xxx), `sequence_number` (kaunter atomik harian FIFO), `queue_date`, `state` (enum FSM), `source` (online/walk_in), geofence boolean, `initial_distance_m`, `estimated_travel_mins`, `departure_alert_sent_at`, `room_id`, cap masa (timestamps) |
| `ConsultationRoom` | clinic_id, room_number, `status` (available/occupied) |
| `TicketStateLog` | log audit (audit trail) penuh — hanya transisi FSM, tidak sekali-kali (never) diubah oleh ciri (feature) selain FSM |
| `User` | role (admin/staff/doctor), clinic_id |

### Perkhidmatan (Services)

| Fail | Tanggungjawab |
|---|---|
| `QueueStateMachineService` | Enjin FSM: `issueTicket` (lockForUpdate + kaunter atomik unik), `transition` (guard: penghuni bilik (room occupancy) + geofence dalaman untuk pesakit), `ticketsForDashboard`, penyiaran (broadcast) + re-evaluasi alert keberangkatan (departure alert) untuk peristiwa (events) memajukan barisan giliran (queue-advancing events) |
| `GeofenceService` | Haversine `distanceToClinic`, `verify`, `markVerified` (koordinat GPS mentah dibuang segera — hanya boolean disimpan), `coordinatesOffsetFrom` statik |
| `QueueEstimatorService` | Purata masa perkhidmatan (minimum 3 sampel atau sandaran 10 minit), bilik aktif, anggaran perjalanan (25 km/j bandar), anggaran menunggu (FIFO / bilik × masa perkhidmatan), `getBusynessSnapshot` (tiada PII langsung) |
| `DepartureAlertService` | Penilai "Leave Now": tiket dijadwalkan + jarak > inner → jika wait ≤ travel + buffer → one-shot latch (kemas kini bersyarat/kemas kini bersyarat) + penyiaran `DepartureAlertTriggered` |

### Kawalan (Controllers)

| Fail | Laluan (Routes) |
|---|---|
| `Api\PatientPwaController` | `POST /api/pwa/tickets/draw` (rakam jarak skalar, GPS dibuang), `GET /api/pwa/tickets/{uuid}`, `GET /api/pwa/clinics/{clinic}/busyness`, `POST /check-in`, `POST /demo-check-in` (persetujuan staf (staff attestation)) |
| `PatientPwaController` | Halaman PWA: `/queue` (lukis), `/queue/ticket/{uuid}`, `/pwa-offline` |
| `StaffDashboardController` | `/dashboard`, `POST /queue/simulate`, `POST /queue/walk-in`, tindakan tiket (call/finish/timeout/no-show/void), `GET /dashboard/data`, `GET /queue/logs`, `GET /admin/settings` (khusus pentadbir) |

### Middleware

- **`RedirectTicketHost`** (global): hos `careq-ticket.*` = redirector tanpa-DB — setiap laluan bukan statik → 302 ke `careq-dashboard.wasmer.app` (path dipelihara; instance jauh dari DB, rancangan Hobby Wasmer tidak mempunyai kawalan rantau (region)). Aset statik (icons/fonts/manifest/sw/build) disajikan terus.
- `throttle:20,1` (lukis), `throttle:30,1` (check-in), `throttle:60,1` (busyness/status)

---

## 5. Ciri (Features) Terbina (kronologi terbalik)

### Fasa 2+ (Dis 20-26, branch `feature/departure-alert-busyness`)

1. **Reka bentuk semula (redesign) PWA Dr. Bear** (`design (1).md`):
   - 4 pose SVG beruang (wave/pin/thumbs/point) di `public/bear/`
   - Gelembung ucapan = saluran status (ralat (errors) tiada banner; aria-live)
   - Belanjangan tinggi tanpa tatal (no-scroll): Rumah 635px / Tiket 564-604px
   - Bottom sheets: Live Queue, GPS demo (+ Demo Check-In di tiket), QR, Extras
   - Bar tindakan melekat (Sticky action bar) (dilepaskan semasa papan kekunci dibuka)
   - Fokus menunggu (Waiting focus): "Ahead of you" sebagai nombor terbesar (32px)
   - Kad panggilan bilik (Room call): gradien hijau `#065F46→#047857`, `PROCEED TO ROOM X` 26px
   - Pil GPS demo runtuh (36px) menunjukkan mod aktif

2. **Kajian semula (review) Gemini — semua 6 pepijat (defect) dibaiki:**
   - Kontras sidebar 1:1 → slate-300 (>10:1)
   - Lupapan (overflow) header 30px → KPI keluar dari bar melekat
   - `window.prompt()` walk-in → modal aksesibiliti (focus trap + Escape + validation)
   - RBAC: halaman `GET /admin/settings` (khusus pentadbir, hanya-baca (read-only): klinik/geofence/bilik/staf)
   - `APP_DEMO_MODE` config gate (GPS simulator, butang Demo Check-In)
   - Pendaftaran awam (Public registration) dilumpuhkan (404), tajuk log masuk (login title), placeholder

3. **Isyarat Keberangkatan (Departure Alert)** — "Leave Now":
   - `initial_distance_m` + `estimated_travel_mins` dirakam pada masa lukis (GPS dibuang segera)
   - Trigger: wait ≤ travel + buffer(5) → latch one-shot `departure_alert_sent_at` → siaran (broadcast) `DepartureAlertTriggered` pada `ticket.{uuid}`
   - Hook selepas call/finish/no-show/timeout (di luar transaksi, try/catch — tidak akan gagalkan FSM)
   - PWA: banner ambar (amber banner) + vibrate + chime + notification

4. **Status Kesibakan Awam (Public Busyness):**
   - `GET /api/pwa/clinics/{clinic}/busyness` — tahap Quiet/Moderate/Busy, kiraan (counts), anggaran (estimates), carta tiba per jam (hourly arrivals), **tiada PII**
   - Kad status PWA: badge tahap, 3 cip, carta Popular-Times mini, segar semula ikut klinik + Echo (debounce 1.5s) + poll 60s

### Fasa Reka Bentuk (Design) (Dis 13-15, branch `design` — kini digabungkan dalam feature)

5. **Reka bentuk semula sepenuhnya DESIGN.md v2:** bento dashboard, rail nav obsidian, kad gradien hero + sparkline, cincin (ring) MOH, pil state 5 warna + ikon, fon Plus Jakarta Sans di-host sendiri (self-hosted, 10 woff2, ~110KB), kad tiket PWA + busyness, sw.js precache
6. **Penghuni bilik (Room occupancy guard):** FSM menolak CallToRoom ke bilik yang diduduki (locked-row, race-safe) + dropdown menyatakan "— in use"
7. **Penghad kelaparan penyegaran semula (Auto-refresh race condition):** generation guard monotonic (respons basi (stale) tidak boleh membatalkan (overwrite) yang segar)
8. **Pembersihan (Polish):** dropdown gaya pil, angka tengah mutlak (dead-center) cincin MOH, analitik ikut jam klinik Malaysia (puncak (bug UTC)→ carta kosong), susunan tab semula, butang dalam baris tiket, zon waktu (timezone) ucapan, state pill PWA

### Fasa 2 (Dis 12, branch `main`/`design`)

9. **Kemas kini masuk walk-in (Walk-in check-in)** (staf di kaunter, tanpa pemalsuan flag GPS):
   - `source` kolum (online/walk_in), FSM membenarkan `CheckIn` oleh `actorType=staff` sebagai persetujuan fizikal
   - Badge lavender Walk-in (bukan cip GPS palsu)
   - Modal aksesibiliti (Accessible modal) (focus trap, validation)
10. **Semak masuk demo (Demo Check-In (Skip GPS))**: pelayan mensimulasikan 40 m (geofence sebenar + FSM masih berjalan)
11. **Pratetap GPS viva** sentiasa kelihatan + togol QR cross-device (peranti silang) (sesi tanpa nama mengambil alih (anonymous session adopt))

### Fasa 1.5 (Dis 12)

12. **API geofence** `POST /api/tickets/{uuid}/location` + integrasi Pusher

### Fasa 1 (Dis 8-12)

13. **FSM enjin** + audit log + RBAC + void tikit (tiket) (admin, hanya-baca (soft-delete)) + ERD (6 entiti)

---

## 6. PPA & UI

### Struktur fail hadapan (Frontend)

```
resources/js/pwa.js        — logik PWA pesakit (draw, ticket, sheets, bear bubble, GPS demo, Echo subs, chime)
resources/js/dashboard.js  — JS papan pemuka (papan pemuka) staff (KPIs, carta, tindakan, modal walk-in, generation guard)
resources/css/app.css      — token reka bentuk (design tokens) (CSS vars §15.1) + komponen (bear-bubble, sheet, sticky-bar, room-card, skeleton)
resources/css/fonts.css    — @font-face Plus Jakarta Sans (self-hosted 10 woff2)
resources/views/patient/   — draw, ticket, offline (Dr. Bear setiap peringkat)
resources/views/staff/     — dashboard, logs, settings (admin)
resources/views/layouts/   — pwa (gradient canvas), app (obsidian rail)
public/bear/               — 4 pose SVG Dr. Bear (~2KB setiap satu)
public/sw.js               — service worker (precache shell + fonts + bears; /api/ & /queue/ tidak pernah dicache)
```

### Kontrak ID penting (JS↔Blade)

**Halaman lukis (Draw):** `bubble-title`, `bubble-text`, `bs-level/dot/label`, `bs-waiting/scheduled/wait`, `lq-serving/next-up`, `sheet-bs-*`, `bs-chart`, `bs-chart-hours`, `draw-button`, `gps-status`, `error-box`, `resume-card`

**Halaman tiket (Ticket):** `ticket-card`, `room-card`, `completed-card`, `missed-card`, `state-badge`, `ticket-number`, `ws-status/text`, `last-updated`, `chip-outer/inner`, `bubble-title/text`, `bear-pose`, `travel-pill`, `waiting-ahead/engaged-count/waiting-total`, `focus-ahead/engaged/waiting`, `checkin-section/button`, `departure-banner`, `qr-image`, `notify-button`

**Ujian (Tests)** bergantung pada rentetan (strings): `Viva Demo GPS Toggle`, `Simulated 2.8 km`, `Simulated 45 m`, `Back to queue`, `skeleton` — jangan padam.

---

## 7. Zon Bahaya (Guardrails — JANGAN langgar)

1. **Jangan tambah/ubah 5 state FSM** atau FIFO `sequence_number`
2. **Jangan simpan GPS (lat/lon) mentah** — hanya jarak skalar + boolean
3. **Walk-in (`source=walk_in`)** tidak mempunyai jarak → dikecualikan daripada alert keberangkatan (departure alerts) secara struktur (structurally)
4. **Tiada API perutean (routing) AI/luaran (paid)** — semua pengiraan adalah deterministik, sisi pelayan (server-side)
5. **`config/careq.php`** mempunyai semua penalaan (tuning): masa_perkhidmatan_lalai (default_service_mins), kelajuan_perjalanan (travel speed), penampan (buffer), ambang kesibakan (busyness thresholds)
6. **`ticket_state_logs`** adalah khusus untuk transisi FSM — ciri (feature) selain FSM tidak menulis log ke sini
7. **`APP_DEMO_MODE=true`** dalam produksi viva; tetapkan kepada `false` untuk pesakit sebenar (bypass (bypass) geofence)
8. **`RedirectTicketHost` middleware** mesti kekal global — instance app tiket (ticket app) tidak mempunyai DB yang baik (latency serantau (regional)); hanya mempunyai (redirect +) aset statik (static assets)
9. **Token Wasmer `wap_417be...`** — jangan commit ke repo; simpan dalam `app.yaml` / `app-ticket.yaml` (diabaikan oleh git/gitignored)

---

## 8. Isu Diketahui (Known Issues) & Had

| Isu | Status | Catatan |
|---|---|---|
| `main` branch ketinggalan 22 komitmen (commits) | Belum digabungkan (merge) | Sebaik sahaja pengguna mengesahkan, `git checkout main && git merge feature/departure-alert-busyness` |
| Rancangan (plan) Hobby Wasmer: tiada kawalan rantau (region control) | Sekitaran (Workaround) aktif | careq-ticket = redirector tanpa-DB; naik taraf (upgrade) Pro atau minta sokongan (support) untuk memindahkan rantau (region) untuk betulkan sepenuhnya |
| Lapisan PWA `backdrop-blur` | Diketepikan (Diketepikan) |Peraturan prestasi (perf rule) peranti hujung rendah (low-end device) (DESIGN.md §15.1) — gunakan frosted pepejal (solid frosted) |
| Web push sebenar (sebenar (real) push sebenar) | Belum dibina | Notifikasi hanya berfungsi semasa halaman dibuka; Tambah (Add) web push VAPID untuk ciri masa depan (future work) |
| BM/EN localization | Belum dibina | Rentetan (Strings) menggunakan `__()` (EN); Tambah `lang/ms/` untuk masa depan (future) |
| CSV eksport log audit | Belum dibina | Masa depan (Future work) (kajian semakan (review) Gemini Fasa (Phase) 3) |
| `single_concurrency` scaling | Dibuang | Menyebabkan kebuluran (starvation) permintaan (request starvation); Penempatan (deployment) lalai (default) kini serentak (concurrent) |

---

## 9. Arahan Pantas

```powershell
# Ujian (Tests)
php artisan test --compact                          # 89 ujian (tests), ~40s (SQLite memory)

# Bina (Build) hadapan (frontend)
npm run build

# Jalankan tempatan (Run local) (MySQL Laragon mesti hidup)
php artisan serve --port=8000

# Deploy kedua-dua aplikasi (Deploy both apps)
$token = 'wap_417be4e3502c46dcb5f477975b6efb74b39d1493d32a44ecbb273a565cab1e00'
& "C:\Program Files (x86)\Wasmer\bin\wasmer.exe" deploy --non-interactive --publish-package --token $token --path app.yaml
& "C:\Program Files (x86)\Wasmer\bin\wasmer.exe" deploy --non-interactive --publish-package --token $token --path app-ticket.yaml

# Pengesihan (Verification) pasca-deploy (post-deploy)
curl.exe -s "https://careq-dashboard.wasmer.app/api/pwa/clinics/1/busyness"
curl.exe -s -o NUL -w "%{http_code}" "https://careq-ticket.wasmer.app/"     # 302 → careq-dashboard/queue
```

---

## 10. Pengesihan Semula Viva (Viva) (senarai semak (checklist))

```
1.  ▶  careq-dashboard.wasmer.app/queue           — Dr. Bear melambai + bubble + Quiet + sticky bar
2.  ▶  Togol GPS → "Simulated 2.8 km" → Draw      — tiket scheduled + "Almost there" + travel pill + check-in sticky
3.  ▶  Togol GPS → "Simulated 45 m" → Check In    — waiting + "You're next!" + big AHEAD number
4.  ▶  Staff → Call to Room                       — bilik hijau (green room) card + PROCEED TO ROOM X + vibrate + chime
5.  ▶  Staff → Finish Session                     — kad pudina (mint card) + Dr. Bear melambai + Draw New Ticket
6.  ▶  Walk-in modal                              — Register Walk-in (Counter) → nama + telefon → modal aksesibiliti
7.  ▶  Admin settings                             — login admin → Admin link di sidebar → clinic/rooms/staff
8.  ▶  Busyness card                              — kad Popular-Times dengan jam semasa koral
9.  ▶  Departure alert                            — draw jauh + barisan giliran (queue) hampir kosong → alert segera
10. ▶  QR restore                                 — imbas (scan) QR → halaman tiket peranti lain (device lain) (peranti mengambil alih (adopts) sesi (session adopts))
```

---

*Dokumen ini ditulis oleh AI agent yang membina CareQ dari awal hingga akhir. Semua kod, ujian (tests), penyebaran (deployments), dan pengesihan (verification) telah dilakukan secara langsung di production.*

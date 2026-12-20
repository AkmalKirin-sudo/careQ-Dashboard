/*
 * CareQ Patient PWA (Phase 2)
 *
 * - Session restore via session_token (localStorage)
 * - Geolocation capture with viva demo GPS presets (?demo=1)
 * - Echo subscriptions to clinic.{id}.queue and ticket.{uuid}
 * - Room-call alert: vibration + chime + speech + system notification
 * - 5-second polling fallback when WebSockets are unavailable
 * - Service worker registration (offline shell)
 */

import QRCode from 'qrcode';

const METERS_PER_DEGREE_LATITUDE = 111320;

const STATE_META = {
    scheduled: { label: 'Scheduled (Off-Site Waiting)', dot: 'bg-[#4A9EE5]', pill: 'bg-[#E8F4FD] text-[#1D6FA5]' },
    waiting: { label: 'On-Site Ready', dot: 'bg-[#2AB3A6]', pill: 'bg-[#E3F8F2] text-[#0F766E]' },
    engaged: { label: 'In Consultation', dot: 'bg-[#34D399]', pill: 'bg-[#18212D] text-white' },
    completed: { label: 'Completed', dot: 'bg-[#94A3B8]', pill: 'bg-[#F1F5F9] text-[#475569]' },
    missed: { label: 'Missed', dot: 'bg-[#F87171]', pill: 'bg-[#FDECEB] text-[#B91C1C]' },
};

let wsConnected = false;

/* ---------------- GPS source (real device or viva presets) --------- */

window.__careqGpsSource = window.__careqGpsSource ?? 'real';

const coordinatesFromOffset = (clinicLat, clinicLon, meters) => ({
    latitude: Number((clinicLat + meters / METERS_PER_DEGREE_LATITUDE).toFixed(7)),
    longitude: clinicLon,
});

const HOSPITAL_COORDINATES = { latitude: 2.30445, longitude: 102.43046 };

/**
 * Resolves the patient's current coordinates: either the real device
 * GPS (W3C Geolocation API), a viva-demo preset, or the real Jasin
 * Hospital coordinates (an adjacent landmark ~620 m from the clinic).
 * The chosen source only populates the (lat, lon) sent to the backend —
 * the server-side Haversine verification always runs for real.
 */
const getPatientCoordinates = () => new Promise((resolve, reject) => {
    const source = window.__careqGpsSource;

    if (source === 'hospital') {
        resolve({ ...HOSPITAL_COORDINATES });

        return;
    }

    if (source !== 'real') {
        const clinicLat = Number(document.querySelector('[data-clinic-lat]')?.dataset.clinicLat ?? 0);
        const clinicLon = Number(document.querySelector('[data-clinic-lon]')?.dataset.clinicLon ?? 0);

        resolve(coordinatesFromOffset(clinicLat, clinicLon, Number(source)));

        return;
    }

    if (!navigator.geolocation) {
        reject(new Error('Geolocation is not supported by this browser.'));

        return;
    }

    navigator.geolocation.getCurrentPosition(
        (position) => resolve({
            latitude: Number(position.coords.latitude.toFixed(7)),
            longitude: Number(position.coords.longitude.toFixed(7)),
        }),
        (error) => {
            const messages = {
                1: 'Location permission was denied. Please enable it in your browser settings, or use the viva demo GPS toggle.',
                2: 'Location unavailable. Please make sure GPS is turned on and try again near a window or outdoors.',
                3: 'GPS signal timed out. Please try again — it may take a moment outdoors.',
            };

            reject(new Error(messages[error.code] ?? 'Could not acquire your location.'));
        },
        { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 },
    );
});

const formatDistance = (meters) => (meters >= 1000
    ? `${(meters / 1000).toFixed(1)} km`
    : `${Math.round(meters)} m`);

function toast(message, kind = 'info') {
    const container = document.getElementById('careq-toast');
    const element = document.createElement('div');

    element.className = `rounded-xl px-4 py-3 text-sm font-medium text-white shadow-lg ${
        kind === 'error' ? 'bg-rose-600' : 'bg-careq-900'
    }`;
    element.textContent = message;
    container?.appendChild(element);

    setTimeout(() => element.remove(), 4500);
}

/* ------------------------------------------------------------------ */
/* Draw page (step 1): GPS verify + ticket draw                        */
/* ------------------------------------------------------------------ */

const drawPage = document.getElementById('draw-form');

// Extended Alpine component: overrides the base patientDraw() declared
// in the page's inline script (must be defined before Alpine starts).
window.patientDraw = (isDemo) => ({
    gpsSource: window.__careqGpsSource ?? 'real',
    ticketDrawn: false,
    form: {
        clinic_id: document.getElementById('clinic_id')?.value ?? '',
        full_name: localStorage.getItem('careq_patient_name') ?? '',
        phone_number: localStorage.getItem('careq_patient_phone') ?? '',
    },

    setGpsSource(source) {
        this.gpsSource = source;
        window.__careqGpsSource = source;

        // Switching the GPS source invalidates any prior error message
        // (e.g. a stale "6.5 km out of range" banner from an earlier
        // attempt) — review finding #6.
        document.getElementById('error-box')?.classList.add('hidden');
    },

    showGpsStatus() {
        document.getElementById('gps-status')?.classList.remove('hidden');
    },

    hideGpsStatus() {
        document.getElementById('gps-status')?.classList.add('hidden');
    },

    showError(message) {
        const box = document.getElementById('error-box');
        box?.classList.remove('hidden');
        if (box) {
            box.textContent = message;
        }
    },

    hideError() {
        document.getElementById('error-box')?.classList.add('hidden');
    },

    async requestCoordinates() {
        // Resolve the coordinates of the SELECTED clinic from the
        // clinics JSON exposed on the form (with lat/lon).
        const clinics = JSON.parse(document.getElementById('draw-form')?.dataset.clinics ?? '[]');
        const clinic = clinics.find((c) => c.id == this.form.clinic_id)
            ?? { lat: 0, lon: 0 };

        if (this.gpsSource === 'hospital') {
            // Real adjacent landmark: Jasin Hospital (~620 m away).
            return { ...HOSPITAL_COORDINATES };
        }

        if (this.gpsSource !== 'real') {
            return coordinatesFromOffset(clinic.lat, clinic.lon, Number(this.gpsSource));
        }

        if (!navigator.geolocation) {
            throw new Error('Geolocation is not supported by this browser.');
        }

        this.showGpsStatus();

        return new Promise((resolve, reject) => {
            navigator.geolocation.getCurrentPosition(
                (position) => {
                    this.hideGpsStatus();
                    resolve({
                        latitude: Number(position.coords.latitude.toFixed(7)),
                        longitude: Number(position.coords.longitude.toFixed(7)),
                    });
                },
                (error) => {
                    this.hideGpsStatus();

                    const messages = {
                        1: 'Location permission was denied. Please enable it in your browser settings to verify you are within the clinic perimeter.',
                        2: 'Location unavailable. Please make sure GPS is turned on and try again near a window or outdoors.',
                        3: 'GPS signal timed out. Please try again — it may take a moment outdoors.',
                    };

                    reject(new Error(messages[error.code] ?? 'Could not acquire your location.'));
                },
                { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 },
            );
        });
    },

    async submitDraw() {
        this.hideError();

        const button = document.getElementById('draw-button');
        const originalHTML = button.innerHTML;
        button.disabled = true;
        button.innerHTML = 'Working…';

        try {
            const coordinates = await this.requestCoordinates();

            const response = await fetch('/api/pwa/tickets/draw', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    clinic_id: this.form.clinic_id,
                    full_name: this.form.full_name.trim(),
                    phone_number: this.form.phone_number.trim() || null,
                    latitude: coordinates.latitude,
                    longitude: coordinates.longitude,
                    session_token: localStorage.getItem('careq_session_token'),
                }),
            });

            const payload = await response.json();

            if (!response.ok) {
                this.showError(payload.message ?? `Request failed (${response.status})`);

                return;
            }

            // Persist the session: closing/refreshing the browser
            // restores this ticket automatically.
            localStorage.setItem('careq_session_token', payload.session_token);
            localStorage.setItem('careq_ticket_uuid', payload.ticket.uuid);
            localStorage.setItem('careq_patient_name', this.form.full_name.trim());

            window.location.href = `/queue/ticket/${payload.ticket.uuid}`;
        } catch (error) {
            this.showError(error.message ?? 'Something went wrong. Please try again.');
        } finally {
            button.disabled = false;
            button.innerHTML = originalHTML;
        }
    },
});

/* ------------------------------------------------------------------ */
/* Draw page: live queue board for the selected clinic                 */
/* ------------------------------------------------------------------ */

const escapeHtml = (value) => {
    const div = document.createElement('div');
    div.textContent = value ?? '';

    return div.innerHTML;
};

if (drawPage) {
    const clinicSelect = document.getElementById('clinic_id');
    const lqDot = document.getElementById('lq-dot');
    let lqWsConnected = false;
    let lqSubscribedClinicId = null;

    const setLqStatus = (connected) => {
        lqWsConnected = connected;
        lqDot?.classList.toggle('bg-emerald-400', connected);
        lqDot?.classList.toggle('bg-amber-400', !connected);
    };

    const renderLiveQueue = (data) => {
        document.getElementById('lq-clinic').textContent = data.clinic_name;
        document.getElementById('lq-count-waiting').textContent = data.counts.waiting;
        document.getElementById('lq-count-engaged').textContent = data.counts.engaged;
        document.getElementById('lq-count-scheduled').textContent = data.counts.scheduled;

        const serving = document.getElementById('lq-serving');
        serving.innerHTML = data.serving.length
            ? data.serving.map((item) => `
                <div class="flex items-center justify-between rounded-[14px] bg-[var(--surface-subtle)] px-3 py-2">
                    <span class="font-bold tabular-nums text-[var(--ink-900)]">${escapeHtml(item.ticket_number)}</span>
                    <span class="text-xs text-[var(--ink-500)]">${escapeHtml(item.room_number ?? '—')}</span>
                </div>`).join('')
            : '<div class="text-[var(--ink-500)] text-xs py-1">Nobody is in a consultation room right now.</div>';

        const nextUp = document.getElementById('lq-next-up');
        nextUp.innerHTML = data.next_up.length
            ? data.next_up.map((item) => `<span class="inline-block rounded-full bg-[var(--surface-subtle)] px-3 py-1.5 me-1.5 mb-1 text-xs font-semibold tabular-nums text-[var(--ink-900)]">${escapeHtml(item.ticket_number)}</span>`).join('')
            : '<span class="text-[var(--ink-500)] text-xs">Queue is empty — draw a ticket to be first!</span>';
    };

    /* ---------------- public busyness snapshot ---------------------- */

    /**
     * Live Clinic Status card: anonymized crowd level, stat chips and
     * a Popular-Times-style mini chart from /api/pwa/clinics/{id}/busyness.
     */
    const loadBusyness = async (clinicId) => {
        if (!clinicId) {
            return;
        }

        try {
            const response = await fetch(`/api/pwa/clinics/${clinicId}/busyness`, {
                headers: { Accept: 'application/json' },
            });

            if (response.ok) {
                renderBusyness(await response.json());
            }
        } catch (error) {
            // Silent: the 60 s poll / next event retries.
        }
    };

    const renderBusyness = (data) => {
        const levels = {
            quiet: { label: 'Quiet', cls: 'bg-[#E3F8F2] text-[#0F766E]', dot: 'bg-[#2AB3A6]' },
            moderate: { label: 'Moderate', cls: 'bg-[#FEF3C7] text-[#92400E]', dot: 'bg-[#F7C948]' },
            busy: { label: 'Busy', cls: 'bg-[#FDECEB] text-[#B91C1C]', dot: 'bg-[#F87171]' },
        };
        const meta = levels[data.level] ?? levels.quiet;

        const pill = document.getElementById('bs-level');
        const dot = document.getElementById('bs-dot');
        const label = document.getElementById('bs-label');
        const waiting = document.getElementById('bs-waiting');
        const scheduled = document.getElementById('bs-scheduled');
        const wait = document.getElementById('bs-wait');
        const updated = document.getElementById('bs-updated');
        const chart = document.getElementById('bs-chart');

        if (pill && meta) {
            pill.className = `inline-flex h-7 items-center gap-1.5 rounded-full px-3 text-xs font-bold ${meta.cls}`;
        }

        if (dot && meta) {
            dot.className = `h-2 w-2 rounded-full ${meta.dot}`;
        }

        if (label) {
            label.textContent = meta.label;
        }

        if (waiting) {
            waiting.textContent = data.waiting_count ?? '—';
        }

        if (scheduled) {
            scheduled.textContent = data.scheduled_count ?? '—';
        }

        if (wait) {
            // Warn when approaching/exceeding the MOH wait target.
            const overTarget = (data.estimated_new_wait_mins ?? 0) >= (data.moh_wait_target_mins ?? 60);

            wait.textContent = `~${data.estimated_new_wait_mins ?? '—'} min`;
            wait.className = `text-lg font-bold tabular-nums leading-none ${overTarget ? 'text-[#B91C1C]' : 'text-[var(--ink-900)]'}`;
        }

        if (updated) {
            updated.textContent = data.updated_at
                ? `Updated ${new Date(data.updated_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}`
                : '—';
        }

        if (chart && Array.isArray(data.hourly_arrivals)) {
            const max = Math.max(1, ...data.hourly_arrivals.map((entry) => entry.count));

            chart.innerHTML = data.hourly_arrivals.map((entry) => `
                <span class="flex-1 rounded-t-[4px] ${entry.is_current ? 'bg-[#F49D6E]' : 'bg-[#68C7B8]'}"
                      style="height: ${Math.max(8, Math.round((entry.count / max) * 100))}%;"
                      title="${entry.hour} · ${entry.count} arrivals"></span>
            `).join('');
        }
    };

    // Debounced refresh: queue broadcasts can arrive in bursts.
    let busynessDebounceTimer = null;

    const scheduleBusynessRefresh = (clinicId) => {
        clearTimeout(busynessDebounceTimer);
        busynessDebounceTimer = setTimeout(() => loadBusyness(clinicId), 1500);
    };

    const loadLiveQueue = async (clinicId) => {
        try {
            const response = await fetch(`/api/pwa/queue/${clinicId}`, {
                headers: { Accept: 'application/json' },
            });

            if (response.ok) {
                renderLiveQueue(await response.json());
            }
        } catch (error) {
            // Silent: retried by polling / next event.
        }
    };

    const subscribeClinicBoard = (clinicId) => {
        if (!window.Echo || !clinicId || lqSubscribedClinicId === Number(clinicId)) {
            return;
        }

        if (lqSubscribedClinicId) {
            window.Echo.leave(`clinic.${lqSubscribedClinicId}.queue`);
        }

        lqSubscribedClinicId = Number(clinicId);

        window.Echo.channel(`clinic.${clinicId}.queue`)
            .listen('.QueueStateUpdated', () => {
                setLqStatus(true);
                loadLiveQueue(clinicId);
                scheduleBusynessRefresh(clinicId);
            })
            .listen('.PatientGeofenceChecked', () => {
                setLqStatus(true);
                loadLiveQueue(clinicId);
            })
            .listen('.QueueTicketVoided', () => {
                setLqStatus(true);
                loadLiveQueue(clinicId);
                scheduleBusynessRefresh(clinicId);
            });
    };

    const refreshBoard = () => {
        const clinicId = clinicSelect?.value;

        if (clinicId) {
            loadLiveQueue(clinicId);
            loadBusyness(clinicId);
            subscribeClinicBoard(clinicId);
        }
    };

    clinicSelect?.addEventListener('change', refreshBoard);
    refreshBoard();

    // Polling fallback when no WebSocket connection is available.
    setInterval(() => {
        if (!lqWsConnected) {
            refreshBoard();
        }
    }, 5000);

    // Busyness snapshot poll: gentle 60 s refresh even while connected
    // (kept cheap — one aggregate GET per minute).
    setInterval(() => {
        const clinicId = clinicSelect?.value;

        if (clinicId) {
            loadBusyness(clinicId);
        }
    }, 60000);

    window.Echo?.connector?.pusher?.connection
        ?.bind('connected', () => setLqStatus(true));
    window.Echo?.connector?.pusher?.connection
        ?.bind('disconnected', () => setLqStatus(false));
}

/* ------------------------------------------------------------------ */
/* Live ticket card (step 2-5)                                         */
/* ------------------------------------------------------------------ */

const ticketPage = document.querySelector('[data-ticket-page]');

if (ticketPage) {
    const uuid = ticketPage.dataset.uuid;
    const mohTarget = null;

    let wsConnected = false;

    const badge = document.getElementById('state-badge');
    const dot = document.getElementById('state-dot');
    const metrics = {
        ahead: document.getElementById('waiting-ahead'),
        engaged: document.getElementById('engaged-count'),
        total: document.getElementById('waiting-total'),
    };

    const renderState = (state) => {
        const meta = STATE_META[state];

        if (meta && badge) {
            badge.textContent = meta.label;
            badge.className = `text-sm font-bold rounded-full px-3 py-1 ${meta.pill ?? ''}`;
        }

        if (meta && dot) {
            dot.className = `h-2.5 w-2.5 rounded-full ${meta.dot}`;
        }

        const toggle = (id, visible) => document.getElementById(id)?.classList.toggle('hidden', !visible);

        toggle('checkin-section', state === 'scheduled');
        toggle('your-turn-overlay', state === 'engaged');
        toggle('completed-card', state === 'completed');
        toggle('missed-card', state === 'missed');
        toggle('qr-section', ['scheduled', 'waiting', 'engaged'].includes(state));
    };

    /**
     * Travel info pill for remote scheduled patients: scalar distance +
     * deterministic travel estimate recorded at draw (DESIGN.md §9.1).
     */
    const renderTravelInfo = (data) => {
        const pill = document.getElementById('travel-pill');
        const text = document.getElementById('travel-pill-text');

        if (!pill || !text) {
            return;
        }

        if (data.state === 'scheduled' && data.initial_distance_m) {
            const km = (data.initial_distance_m / 1000).toFixed(1);

            text.textContent = `~${km} km away · Est. ${data.estimated_travel_mins ?? '—'} min drive`;
            pill.classList.remove('hidden');
        } else {
            pill.classList.add('hidden');
        }
    };

    /**
     * "Time to Leave Now" banner — rendered from a live broadcast or
     * restored on load when the alert latch is already set.
     */
    const renderDepartureBanner = (data) => {
        if (data.state === 'scheduled' && data.departure_alert_sent_at) {
            showDepartureBanner(
                `Head to the clinic now — about ${data.estimated_travel_mins ?? '—'} min travel time, `
                + `the queue is catching up with you.`,
            );

            return;
        }

        hideDepartureBanner();
    };

    const showDepartureBanner = (message) => {
        const banner = document.getElementById('departure-banner');
        const text = document.getElementById('departure-banner-text');

        if (text) {
            text.textContent = message;
        }

        if (banner) {
            banner.classList.remove('hidden');
            banner.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }

        // Distinct gentle vibration pattern for the departure nudge.
        navigator.vibrate?.([200, 100, 200]);
        playChime();

        if ('Notification' in window && Notification.permission === 'granted') {
            new Notification('CareQ — Time to leave now', {
                body: message,
                icon: '/icons/careq-icon.svg',
            });
        }
    };

    const hideDepartureBanner = () => {
        document.getElementById('departure-banner')?.classList.add('hidden');
    };

    const renderGeofence = (flags) => {        const outer = document.getElementById('chip-outer');
        const inner = document.getElementById('chip-inner');

        if (outer) {
            outer.className = `rounded-[16px] px-3 py-3 text-center text-xs font-semibold ${
                flags.outer ? 'bg-[#E8F4FD] text-[#1D6FA5]' : 'bg-[#FDECEB] text-[#B91C1C]'
            }`;
            outer.textContent = flags.outer ? '5 km Remote Zone ✓' : '5 km Remote Zone — Out of range';
        }

        if (inner) {
            inner.className = `rounded-[16px] px-3 py-3 text-center text-xs font-semibold ${
                flags.inner ? 'bg-[#E3F8F2] text-[#0F766E]' : 'bg-[#FEF3C7] text-[#92400E]'
            }`;
            inner.textContent = flags.inner ? '100 m Check-In ✓ Verified' : '100 m Check-In — Pending';
        }
    };

    const renderMetrics = (data) => {
        if (metrics.ahead) {
            metrics.ahead.textContent = data.metrics.waiting_ahead;
        }

        if (metrics.engaged) {
            metrics.engaged.textContent = data.metrics.engaged;
        }

        if (metrics.total) {
            metrics.total.textContent = data.metrics.waiting_total;
        }
    };

    const applyStatus = (data) => {
        renderState(data.state);
        renderTravelInfo(data);
        renderDepartureBanner(data);

        // Full-card room-call transformation (DESIGN.md §9.3).
        const roomEl = document.getElementById('your-turn-room');

        if (roomEl) {
            roomEl.textContent = data.room_number ? `PROCEED TO ${data.room_number.toUpperCase()}` : 'IT\u2019S YOUR TURN';
        }

        renderGeofence({
            outer: data.outer_geofence_verified,
            inner: data.inner_geofence_verified,
        });
        renderMetrics(data);
        touchLastUpdated();
    };

    const loadStatus = async () => {
        try {
            const response = await fetch(`/api/pwa/tickets/${uuid}`, {
                headers: { Accept: 'application/json' },
            });

            if (response.status === 404) {
                window.location.href = '/queue';

                return;
            }

            const data = await response.json();

            applyStatus(data);
            subscribeClinic(data.clinic_id);
        } catch (error) {
            // Silent: the next poll retries.
        }
    };

    /* ---------------- step 3: physical check-in --------------------- */

    const checkInButton = document.getElementById('checkin-button');

    /* ---------------- QR: reopen this ticket on any device ---------- */

    const renderQr = () => {
        const qrImage = document.getElementById('qr-image');

        if (!qrImage) {
            return;
        }

        QRCode.toDataURL(window.location.origin + `/queue/ticket/${uuid}`, {
            width: 240,
            margin: 1,
            color: { dark: '#161D6F', light: '#ffffff' },
        })
            .then((dataUrl) => {
                qrImage.src = dataUrl;
                document.getElementById('qr-section')?.classList.remove('hidden');
            })
            .catch(() => {});
    };

    if (checkInButton) {
        checkInButton.addEventListener('click', async () => {
            const originalHTML = checkInButton.innerHTML;
            checkInButton.disabled = true;
            checkInButton.innerHTML = 'Verifying your location…';

            try {
                const coordinates = await getPatientCoordinates();

                const response = await fetch(`/api/pwa/tickets/${uuid}/check-in`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-Session-Token': localStorage.getItem('careq_session_token') ?? '',
                    },
                    body: JSON.stringify({
                        session_token: localStorage.getItem('careq_session_token') ?? '',
                        latitude: coordinates.latitude,
                        longitude: coordinates.longitude,
                    }),
                });

                const payload = await response.json();

                if (!response.ok) {
                    const statusEl = document.getElementById('checkin-status');

                    if (statusEl) {
                        statusEl.className = 'rounded-xl bg-rose-50 ring-1 ring-rose-200 px-4 py-3 text-sm font-medium text-rose-700';
                        statusEl.textContent = payload.message ?? 'Check-in failed.';
                    }

                    return;
                }

                // Anonymous (QR-shared) devices adopt the patient's
                // session so they can manage the ticket from now on.
                if (payload.session_token) {
                    localStorage.setItem('careq_session_token', payload.session_token);
                    localStorage.setItem('careq_ticket_uuid', uuid);
                }

                toast(payload.message ?? 'Checked in!');
                await loadStatus();
            } catch (error) {
                // Geolocation errors surface via the same path.
            } finally {
                checkInButton.disabled = false;
                checkInButton.innerHTML = originalHTML;
            }
        });
    }

    /* ---------------- viva demo: check-in without GPS --------------- */

    const demoCheckInButton = document.getElementById('demo-checkin-button');

    if (demoCheckInButton) {
        demoCheckInButton.addEventListener('click', async () => {
            const originalHTML = demoCheckInButton.innerHTML;
            demoCheckInButton.disabled = true;
            demoCheckInButton.innerHTML = 'Checking in (demo)…';

            try {
                const response = await fetch(`/api/pwa/tickets/${uuid}/demo-check-in`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-Session-Token': localStorage.getItem('careq_session_token') ?? '',
                    },
                    body: JSON.stringify({
                        session_token: localStorage.getItem('careq_session_token') ?? '',
                    }),
                });

                const payload = await response.json();

                if (!response.ok) {
                    const statusEl = document.getElementById('checkin-status');

                    if (statusEl) {
                        statusEl.className = 'rounded-xl bg-rose-50 ring-1 ring-rose-200 px-4 py-3 text-sm font-medium text-rose-700';
                        statusEl.textContent = payload.message ?? 'Demo check-in failed.';
                    }

                    return;
                }

                // Anonymous (QR-shared) devices adopt the patient's
                // session so they can manage the ticket from now on.
                if (payload.session_token) {
                    localStorage.setItem('careq_session_token', payload.session_token);
                    localStorage.setItem('careq_ticket_uuid', uuid);
                }

                toast(payload.message ?? 'Checked in!');
                await loadStatus();
            } catch (error) {
                const statusEl = document.getElementById('checkin-status');

                if (statusEl) {
                    statusEl.className = 'rounded-xl bg-rose-50 ring-1 ring-rose-200 px-4 py-3 text-sm font-medium text-rose-700';
                    statusEl.textContent = 'Demo check-in failed.';
                }
            } finally {
                demoCheckInButton.disabled = false;
                demoCheckInButton.innerHTML = originalHTML;
            }
        });
    }

    /* ---------------- step 4: room-call multi-sensory alert --------- */

    const roomCallAlert = (roomNumber) => {
        const overlay = document.getElementById('your-turn-overlay');

        overlay?.classList.remove('hidden');
        overlay?.scrollIntoView({ behavior: 'smooth' });

        navigator.vibrate?.([300, 150, 300, 150, 400]);

        playChime();

        if ('speechSynthesis' in window) {
            const utterance = new SpeechSynthesisUtterance(
                `Ticket ${document.getElementById('ticket-number')?.textContent ?? ''}, please proceed to ${roomNumber ?? 'your room'}.`,
            );

            utterance.rate = 0.95;
            speechSynthesis.speak(utterance);
        }

        if ('Notification' in window && Notification.permission === 'granted') {
            new Notification("CareQ — It's your turn!", {
                body: `Proceed to ${roomNumber ?? 'your consultation room'} now.`,
                icon: '/icons/careq-icon.svg',
            });
        }
    };

    /**
     * Two-tone chime via the Web Audio API. Must be called from a user
     * gesture at least once (mobile autoplay policies); the Enable
     * Alerts button doubles as that gesture by playing a preview.
     */
    const playChime = () => {
        try {
            const audio = new (window.AudioContext ?? window.webkitAudioContext)();
            const playTone = (frequency, start, duration) => {
                const oscillator = audio.createOscillator();
                const gain = audio.createGain();

                oscillator.frequency.value = frequency;
                oscillator.type = 'sine';
                gain.gain.setValueAtTime(0.001, audio.currentTime + start);
                gain.gain.exponentialRampToValueAtTime(0.4, audio.currentTime + start + 0.03);
                gain.gain.exponentialRampToValueAtTime(0.001, audio.currentTime + start + duration);

                oscillator.connect(gain);
                gain.connect(audio.destination);
                oscillator.start(audio.currentTime + start);
                oscillator.stop(audio.currentTime + start + duration);
            };

            playTone(880, 0, 0.35);
            playTone(1100, 0.45, 0.5);
        } catch (error) {
            // Audio is a bonus — never block the alert.
        }
    };

    const notifyButton = document.getElementById('notify-button');

    if (notifyButton) {
        notifyButton.addEventListener('click', async () => {
            if (!('Notification' in window)) {
                // In-app browsers (webviews) often lack the API — the
                // in-page chime, vibration and voice still work.
                toast('Notifications are not supported here — but the chime, vibration and voice alert will still play on this page.');
                playChime();
                notifyButton.remove();

                return;
            }

            const permission = await Notification.requestPermission();

            if (permission === 'granted') {
                toast('Alerts enabled — hear the preview!');
                playChime();
                notifyButton.remove();
            } else {
                // Blocked (now or previously): keep the button so the
                // user can retry after unblocking in browser settings.
                toast('Notifications are blocked in your browser settings. The in-page chime will still play.');
                playChime();
            }
        });
    }

    /* ---------------- Echo subscriptions + polling ------------------ */

    let clinicSubscribed = false;

    const subscribeClinic = (clinicId) => {
        if (clinicSubscribed || !window.Echo || !clinicId) {
            return;
        }

        clinicSubscribed = true;

        window.Echo.channel(`clinic.${clinicId}.queue`)
            .listen('.QueueStateUpdated', () => {
                setWsStatus(true);
                loadStatus();
            })
            .listen('.PatientGeofenceChecked', (event) => {
                setWsStatus(true);
                toast(
                    `${event.ticket_number}: ${formatDistance(event.distance_m)} away`
                    + `${event.inner_geofence_verified ? ' — 100 m ✓' : (event.outer_geofence_verified ? ' — 5 km ✓' : ' — outside geofence')}`,
                );
                loadStatus();
            });
    };

    if (window.Echo && uuid) {
        window.Echo.channel(`ticket.${uuid}`)
            .listen('.QueueStateUpdated', (event) => {
                setWsStatus(true);

                if (event.ticket?.uuid === uuid) {
                    renderState(event.ticket.state);
                }

                if (event.new_state === 'engaged') {
                    roomCallAlert(event.room_number);
                }

                // Departing the scheduled state retires the banner.
                if (event.new_state && event.new_state !== 'scheduled') {
                    hideDepartureBanner();
                }

                loadStatus();
            })
            .listen('.DepartureAlertTriggered', (event) => {
                setWsStatus(true);
                showDepartureBanner(event.message ?? 'Time to leave for the clinic now.');
            });

        window.Echo.connector.pusher.connection.bind('connected', () => setWsStatus(true));
        window.Echo.connector.pusher.connection.bind('disconnected', () => setWsStatus(false));
    }

    const setWsStatus = (connected) => {
        wsConnected = connected;

        const statusDot = document.getElementById('ws-status');
        const statusText = document.getElementById('ws-status-text');

        statusDot?.classList.toggle('bg-emerald-500', connected);
        statusDot?.classList.toggle('bg-amber-500', !connected);
        statusText.textContent = connected ? 'Live' : 'Auto-refresh (5 s)';
    };

    // Viva demo GPS source toggle.
    const gpsButtons = document.querySelectorAll('#demo-gps-toggle [data-gps]');

    gpsButtons.forEach((button) => {
        button.addEventListener('click', () => {
            window.__careqGpsSource = button.dataset.gps;

            gpsButtons.forEach((b) => {
                const active = b === button;

                b.className = `rounded-full px-3 py-2 text-xs font-semibold transition ${
                    active ? 'bg-careq-900 text-white' : 'bg-careq-100 text-careq-900'
                }`;
                b.setAttribute('aria-pressed', active ? 'true' : 'false');
            });

            // Switching the GPS source invalidates a prior error banner.
            document.getElementById('error-box')?.classList.add('hidden');
        });
    });

    // Graceful degradation: poll when WebSockets are unavailable.
    setInterval(() => {
        if (!wsConnected && uuid) {
            loadStatus();
        }
    }, 5000);

    loadStatus();
    renderQr();
}

const touchLastUpdated = () => {
    const el = document.getElementById('last-updated');

    if (el) {
        el.textContent = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    }
};

/* ------------------------------------------------------------------ */
/* Service worker + install banner (PWA shell)                         */
/* ------------------------------------------------------------------ */

if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js').catch(() => {});
}

window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    window.__installEvent = event;

    document.getElementById('install-banner')?.classList.remove('hidden');
});

document.getElementById('install-button')?.addEventListener('click', async () => {
    window.__installEvent?.prompt();

    await window.__installEvent.userChoice;
    document.getElementById('install-banner')?.classList.add('hidden');
});

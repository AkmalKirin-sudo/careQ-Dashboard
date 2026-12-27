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

/* ------------------------------------------------------------------ */
/* Dr. Bear speech bubble helpers (design (1).md §4.1)                 */
/* ------------------------------------------------------------------ */

const BUBBLE_DEFAULT = {
    title: 'CareQ Virtual Queue',
    text: 'Draw a virtual ticket from within the clinic\'s outer perimeter, then check in when you arrive.',
};

const setBubble = (title, text) => {
    const titleEl = document.getElementById('bubble-title');
    const textEl = document.getElementById('bubble-text');

    if (title && titleEl) {
        titleEl.textContent = title;
    }

    if (text && textEl) {
        textEl.textContent = text;
    }
};

const resetBubble = () => {
    const titleEl = document.getElementById('bubble-title');
    const textEl = document.getElementById('bubble-text');

    if (titleEl) {
        titleEl.textContent = BUBBLE_DEFAULT.title;
    }

    if (textEl) {
        textEl.textContent = BUBBLE_DEFAULT.text;
    }
};

/* ------------------------------------------------------------------ */
/* Bottom sheets (design (1).md §4/§8): backdrop, Escape, focus return */
/* ------------------------------------------------------------------ */

const openSheet = (name) => {
    const sheet = document.getElementById(`sheet-${name}`);
    const trigger = document.querySelector(`[data-sheet-open="${name}"]`);

    if (!sheet || sheet.classList.contains('open')) {
        return;
    }

    sheet.classList.remove('hidden');
    sheet.classList.add('open');
    sheet.dataset.opener = trigger?.id ?? '';
    sheet.querySelector('.sheet-close')?.focus();
};

const closeSheet = (sheet) => {
    if (!sheet) {
        return;
    }

    sheet.classList.add('hidden');
    sheet.classList.remove('open');

    // Return focus to the trigger (accessibility).
    const opener = document.getElementById(sheet.dataset.opener ?? '');
    opener?.focus();
};

const bindSheets = () => {
    document.querySelectorAll('[data-sheet-open]').forEach((trigger) => {
        trigger.addEventListener('click', () => openSheet(trigger.dataset.sheetOpen));
    });

    document.querySelectorAll('[id^="sheet-"]').forEach((sheet) => {
        sheet.querySelectorAll('[data-sheet-close]').forEach((closer) => {
            closer.addEventListener('click', () => closeSheet(sheet));
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            document.querySelectorAll('[id^="sheet-"].open').forEach(closeSheet);
        }
    });
};

/* ------------------------------------------------------------------ */
/* Sticky action bar: release it while the keyboard is open so it      */
/* never covers the inputs (design (1).md §4.5).                       */
/* ------------------------------------------------------------------ */

const bindStickyBarKeyboard = () => {
    const bar = document.querySelector('.sticky-bar');

    if (!bar) {
        return;
    }

    document.addEventListener('focusin', (event) => {
        if (event.target.matches('input, select, textarea')) {
            bar.classList.add('keyboard-open');
        }
    });

    document.addEventListener('focusout', (event) => {
        if (event.target.matches('input, select, textarea')) {
            bar.classList.remove('keyboard-open');
        }
    });
};

// Extended Alpine component: overrides the base patientDraw() declared
// in the page's inline script (must be defined before Alpine starts).
window.patientDraw = (isDemo) => ({
    gpsSource: window.__careqGpsSource ?? 'real',
    ticketDrawn: false,
    gpsLabels: {
        real: 'Real Device GPS',
        hospital: 'Jasin Hospital',
        2800: 'Simulated 2.8 km',
        45: 'Simulated 45 m',
        6500: 'Simulated 6.5 km',
    },
    form: {
        clinic_id: document.getElementById('clinic_id')?.value ?? '',
        full_name: localStorage.getItem('careq_patient_name') ?? '',
        phone_number: localStorage.getItem('careq_patient_phone') ?? '',
    },

    setGpsSource(source) {
        this.gpsSource = source;
        window.__careqGpsSource = source;

        // Switching the GPS source invalidates any prior error message
        // and resets Dr. Bear's bubble to the welcome copy.
        document.getElementById('error-box')?.classList.add('hidden');
        resetBubble();
    },

    showGpsStatus() {
        document.getElementById('gps-status')?.classList.remove('hidden');
        setBubble(null, 'Checking where you are…');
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

        // Dr. Bear explains the problem in his bubble (design (1).md §5).
        setBubble('Hmm…', message);
    },

    hideError() {
        document.getElementById('error-box')?.classList.add('hidden');
        resetBubble();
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
        document.getElementById('lq-count-engaged').textContent = data.counts.engaged;

        // Now serving / next up: inline on tall screens AND in the sheet.
        const servingMarkup = data.serving.length
            ? data.serving.map((item) => `
                <div class="flex items-center justify-between rounded-[14px] bg-[var(--surface-subtle)] px-3 py-2">
                    <span class="font-bold tabular-nums text-[var(--ink-900)]">${escapeHtml(item.ticket_number)}</span>
                    <span class="text-xs text-[#5F6E84]">${escapeHtml(item.room_number ?? '—')}</span>
                </div>`).join('')
            : '<div class="text-[#5F6E84] text-xs py-1">Nobody is in a consultation room right now.</div>';

        const nextUpMarkup = data.next_up.length
            ? data.next_up.map((item) => `<span class="inline-block rounded-full bg-[var(--surface-subtle)] px-3 py-1.5 me-1.5 mb-1 text-xs font-semibold tabular-nums text-[var(--ink-900)]">${escapeHtml(item.ticket_number)}</span>`).join('')
            : '<span class="text-[#5F6E84] text-xs">Queue is empty — draw a ticket to be first!</span>';

        const inlineServing = document.getElementById('lq-serving');
        const inlineNextUp = document.getElementById('lq-next-up');
        const sheetServing = document.getElementById('sheet-serving');
        const sheetNextUp = document.getElementById('sheet-next-up');

        if (inlineServing) {
            inlineServing.innerHTML = servingMarkup;
        }

        if (inlineNextUp) {
            inlineNextUp.innerHTML = nextUpMarkup;
        }

        if (sheetServing) {
            sheetServing.innerHTML = servingMarkup;
        }

        if (sheetNextUp) {
            sheetNextUp.innerHTML = nextUpMarkup;
        }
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

        // Compact row (first screen) + the sheet badge share the level.
        const pill = document.getElementById('bs-level');
        const dot = document.getElementById('bs-dot');
        const label = document.getElementById('bs-label');
        const sheetPill = document.getElementById('sheet-bs-label');
        const sheetDot = document.getElementById('sheet-bs-dot');
        const waiting = document.getElementById('bs-waiting');
        const scheduled = document.getElementById('bs-scheduled');
        const wait = document.getElementById('bs-wait');
        const sheetWaiting = document.getElementById('sheet-waiting');
        const updated = document.getElementById('bs-updated');

        if (pill && meta) {
            pill.className = `inline-flex h-7 items-center gap-1.5 rounded-full px-3 text-xs font-bold ${meta.cls}`;
        }

        if (dot && meta) {
            dot.className = `h-2 w-2 rounded-full ${meta.dot}`;
        }

        if (label) {
            label.textContent = meta.label;
        }

        if (sheetPill) {
            sheetPill.textContent = meta.label;
        }

        if (sheetDot && meta) {
            sheetDot.className = `h-2 w-2 rounded-full ${meta.dot}`;
        }

        if (waiting) {
            waiting.textContent = data.waiting_count ?? '—';
        }

        if (sheetWaiting) {
            sheetWaiting.textContent = data.waiting_count ?? '—';
        }

        if (scheduled) {
            scheduled.textContent = data.scheduled_count ?? '—';
        }

        if (wait) {
            // Warn when approaching/exceeding the MOH wait target.
            const overTarget = (data.estimated_new_wait_mins ?? 0) >= (data.moh_wait_target_mins ?? 60);

            wait.textContent = data.estimated_new_wait_mins != null ? `~${data.estimated_new_wait_mins}` : '—';
            wait.className = `block text-[17px] font-bold tabular-nums leading-5 ${overTarget ? 'text-[#B91C1C]' : 'text-[var(--ink-900)]'}`;
        }

        if (updated) {
            updated.textContent = data.updated_at
                ? `Updated ${new Date(data.updated_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}`
                : '—';
        }

        // Popular-Times chart (sheet): 4 px minimum bar height, hour
        // labels, and the value on tap via the title attribute.
        const chart = document.getElementById('bs-chart');
        const hours = document.getElementById('bs-chart-hours');

        if (chart && Array.isArray(data.hourly_arrivals)) {
            const max = Math.max(1, ...data.hourly_arrivals.map((entry) => entry.count));

            chart.innerHTML = data.hourly_arrivals.map((entry) => `
                <span class="crowd-bar flex-1 rounded-t-[4px] ${entry.is_current ? 'bg-[#F49D6E]' : 'bg-[#68C7B8]'}"
                      style="height: ${Math.max(4, Math.round((entry.count / max) * 56))}px;"
                      title="${entry.hour} · ${entry.count} arrivals"></span>
            `).join('');
        }

        if (hours && Array.isArray(data.hourly_arrivals)) {
            hours.innerHTML = data.hourly_arrivals
                .filter((_, index) => index % 3 === 0 || index === data.hourly_arrivals.length - 1)
                .map((entry) => `<span class="flex-1 text-center">${entry.hour.slice(0, 2)}</span>`)
                .join('');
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

    /* ---------------- clinic announcements banner ------------------- */

    const DISMISSED_KEY = 'careq_dismissed_announcements';
    const ANNOUNCEMENTS_PAGE_SIZE = 3;
    let activeAnnouncements = [];
    let announcementPage = 0;

    const getDismissedAnnouncementIds = () => {
        try {
            const raw = sessionStorage.getItem(DISMISSED_KEY);
            const parsed = raw ? JSON.parse(raw) : [];

            return Array.isArray(parsed) ? parsed.map(Number) : [];
        } catch (error) {
            return [];
        }
    };

    const dismissAnnouncement = (id) => {
        const dismissed = new Set(getDismissedAnnouncementIds());
        dismissed.add(Number(id));

        try {
            sessionStorage.setItem(DISMISSED_KEY, JSON.stringify([...dismissed]));
        } catch (error) {
            // Ignore storage quota errors in restricted browsing modes.
        }

        renderAnnouncements();
    };

    const buildSeverityIcon = (severity) => {
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('class', 'h-4 w-4 shrink-0 mt-0.5');
        svg.setAttribute('fill', 'none');
        svg.setAttribute('stroke', 'currentColor');
        svg.setAttribute('stroke-width', '2');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('aria-hidden', 'true');

        const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        path.setAttribute('stroke-linecap', 'round');
        path.setAttribute('stroke-linejoin', 'round');

        if (severity === 'urgent') {
            path.setAttribute('d', 'M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z');
        } else if (severity === 'warning') {
            path.setAttribute('d', 'M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z');
        } else {
            path.setAttribute('d', 'M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z');
        }

        svg.appendChild(path);

        return svg;
    };

    const renderAnnouncements = () => {
        const container = document.getElementById('clinic-announcements');

        if (!container) {
            return;
        }

        const dismissed = new Set(getDismissedAnnouncementIds());
        const visible = activeAnnouncements.filter((item) => !dismissed.has(Number(item.id)));

        container.replaceChildren();

        if (visible.length === 0) {
            container.classList.add('hidden');

            return;
        }

        container.classList.remove('hidden');

        const totalPages = Math.ceil(visible.length / ANNOUNCEMENTS_PAGE_SIZE);

        if (announcementPage >= totalPages) {
            announcementPage = Math.max(0, totalPages - 1);
        }

        const slice = visible.slice(
            announcementPage * ANNOUNCEMENTS_PAGE_SIZE,
            (announcementPage + 1) * ANNOUNCEMENTS_PAGE_SIZE,
        );

        const styles = {
            urgent: 'bg-[#FDECEB] border-[#F87171]/50 text-[#B91C1C]',
            warning: 'bg-[#FEF3C7] border-[#F7C948]/70 text-[#92400E]',
            info: 'bg-[#E8F4FD] border-[#4A9EE5]/40 text-[#1D6FA5]',
        };

        slice.forEach((item) => {
            const card = document.createElement('div');
            card.className = `rounded-[16px] border px-3.5 py-2.5 flex items-start gap-2.5 ${styles[item.severity] ?? styles.info}`;
            card.setAttribute('role', item.severity === 'urgent' ? 'alert' : 'status');

            card.appendChild(buildSeverityIcon(item.severity));

            const bodyWrap = document.createElement('div');
            bodyWrap.className = 'min-w-0 flex-1';

            const titleEl = document.createElement('p');
            titleEl.className = 'text-xs font-bold leading-snug';
            titleEl.textContent = item.title ?? '';

            const textEl = document.createElement('p');
            textEl.className = 'mt-0.5 text-xs opacity-90 leading-relaxed';
            textEl.textContent = item.body ?? '';

            bodyWrap.appendChild(titleEl);
            bodyWrap.appendChild(textEl);
            card.appendChild(bodyWrap);

            const closeBtn = document.createElement('button');
            closeBtn.type = 'button';
            closeBtn.className = 'shrink-0 -mr-1 -mt-0.5 inline-flex h-7 w-7 items-center justify-center rounded-full hover:bg-black/5 transition text-xs font-bold';
            closeBtn.setAttribute('aria-label', `Dismiss announcement: ${item.title ?? ''}`);
            closeBtn.textContent = '✕';
            closeBtn.addEventListener('click', () => dismissAnnouncement(item.id));

            card.appendChild(closeBtn);
            container.appendChild(card);
        });

        if (totalPages > 1) {
            const pager = document.createElement('div');
            pager.className = 'flex items-center justify-between px-1 text-[11px] font-semibold text-[#5F6E84]';

            const prevBtn = document.createElement('button');
            prevBtn.type = 'button';
            prevBtn.className = 'rounded-full bg-white border border-[var(--border-hairline)] px-3 py-1 disabled:opacity-40';
            prevBtn.textContent = '← Prev';
            prevBtn.disabled = announcementPage === 0;
            prevBtn.addEventListener('click', () => {
                announcementPage = Math.max(0, announcementPage - 1);
                renderAnnouncements();
            });

            const indicator = document.createElement('span');
            indicator.className = 'tabular-nums';
            indicator.textContent = `${announcementPage + 1} / ${totalPages}`;

            const nextBtn = document.createElement('button');
            nextBtn.type = 'button';
            nextBtn.className = 'rounded-full bg-white border border-[var(--border-hairline)] px-3 py-1 disabled:opacity-40';
            nextBtn.textContent = 'Next →';
            nextBtn.disabled = announcementPage >= totalPages - 1;
            nextBtn.addEventListener('click', () => {
                announcementPage = Math.min(totalPages - 1, announcementPage + 1);
                renderAnnouncements();
            });

            pager.appendChild(prevBtn);
            pager.appendChild(indicator);
            pager.appendChild(nextBtn);
            container.appendChild(pager);
        }
    };

    const loadAnnouncements = async (clinicId) => {
        if (!clinicId) {
            activeAnnouncements = [];
            renderAnnouncements();

            return;
        }

        try {
            const response = await fetch(`/api/pwa/clinics/${clinicId}/announcements`, {
                headers: { Accept: 'application/json' },
            });

            if (response.ok) {
                const payload = await response.json();
                activeAnnouncements = Array.isArray(payload.data) ? payload.data : [];
                announcementPage = 0;
                renderAnnouncements();
            }
        } catch (error) {
            // Silent: announcements never block queue draw.
        }
    };

    const refreshBoard = () => {
        const clinicId = clinicSelect?.value;

        if (clinicId) {
            loadLiveQueue(clinicId);
            loadBusyness(clinicId);
            subscribeClinicBoard(clinicId);
        }
    };

    const onClinicChange = () => {
        const clinicId = clinicSelect?.value;
        refreshBoard();
        loadAnnouncements(clinicId);
    };

    clinicSelect?.addEventListener('change', onClinicChange);
    onClinicChange();
    bindSheets();
    bindStickyBarKeyboard();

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
    let lastRenderedState = null;
    let hasSubmittedFeedback = ticketPage.dataset.hasFeedback === '1';

    const renderFeedbackSection = (state) => {
        const card = document.getElementById('feedback-card');
        const formWrap = document.getElementById('feedback-form-wrap');
        const thanksWrap = document.getElementById('feedback-thanks');

        if (!card) {
            return;
        }

        const isCompleted = state === 'completed';
        card.classList.toggle('hidden', !isCompleted);

        if (isCompleted) {
            formWrap?.classList.toggle('hidden', hasSubmittedFeedback);
            thanksWrap?.classList.toggle('hidden', !hasSubmittedFeedback);
        }
    };

    /**
     * Stage swap (design (1).md §6): one template, the top card, bubble,
     * metric layout and action bar change with the FSM stage.
     */
    const renderState = (state) => {
        const meta = STATE_META[state];

        if (meta && badge) {
            badge.textContent = meta.label;
            badge.className = `text-sm font-bold rounded-full px-3 py-1 ${meta.pill ?? ''}`;
        }

        const toggle = (id, visible) => document.getElementById(id)?.classList.toggle('hidden', !visible);

        // Top card per stage.
        toggle('ticket-card', ['scheduled', 'waiting'].includes(state));
        toggle('room-card', state === 'engaged');
        toggle('completed-card', state === 'completed');
        toggle('missed-card', state === 'missed');
        renderFeedbackSection(state);

        // Dr. Bear bubble: only the card-less message stages use it.
        toggle('metrics', state !== 'waiting');
        toggle('waiting-focus', state === 'waiting');
        toggle('extras-row', ['scheduled', 'waiting'].includes(state));
        toggle('more-row', ['engaged', 'completed', 'missed'].includes(state));
        toggle('checkin-section', state === 'scheduled');

        // Bear pose per stage (design (1).md §5).
        const poses = {
            scheduled: '/bear/bear-pin.svg',
            waiting: '/bear/bear-thumbs.svg',
            engaged: '/bear/bear-point.svg',
            completed: '/bear/bear-wave.svg',
            missed: '/bear/bear-pin.svg',
        };

        const pose = document.getElementById('bear-pose');

        if (pose && poses[state]) {
            pose.src = poses[state];
        }

        // Announce the change and bring the new stage into view.
        if (lastRenderedState !== null && lastRenderedState !== state) {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        lastRenderedState = state;
    };

    /**
     * Dr. Bear's message per stage (design (1).md §5) — the bubble is
     * the status channel, so problem states need no extra banner.
     */
    const renderBubble = (data) => {
        const title = document.getElementById('bubble-title');
        const text = document.getElementById('bubble-text');
        const bearRow = document.querySelector('.bear-row');

        if (!title || !text) {
            return;
        }

        // Room call / completed / missed cards carry their own copy.
        if (['engaged', 'completed', 'missed'].includes(data.state)) {
            bearRow?.classList.add('hidden');

            return;
        }

        bearRow?.classList.remove('hidden');

        if (data.state === 'scheduled') {
            title.textContent = 'Almost there';
            text.textContent = 'Get within 100 m of the clinic, then tap check in.';
        }

        if (data.state === 'waiting') {
            title.textContent = 'On-Site Ready';

            if ((data.metrics?.waiting_ahead ?? 0) === 0) {
                text.textContent = 'You\u2019re next! Stay close. Your room number will show here. Feeling worse? Tell the counter staff now.';
            } else {
                text.textContent = 'You\u2019re checked in. Your room number will show here. Feeling worse? Tell the counter staff now.';
            }
        }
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

    const renderGeofence = (flags) => {
        const outer = document.getElementById('chip-outer');
        const inner = document.getElementById('chip-inner');

        if (outer) {
            outer.className = `rounded-[16px] px-3 py-2.5 text-center text-xs font-semibold ${
                flags.outer ? 'bg-[#E8F4FD] text-[#1D6FA5]' : 'bg-[#FDECEB] text-[#B91C1C]'
            }`;
            outer.textContent = flags.outer ? '5 km Remote Zone ✓' : '5 km Remote Zone — Out of range';
        }

        if (inner) {
            inner.className = `rounded-[16px] px-3 py-2.5 text-center text-xs font-semibold ${
                flags.inner ? 'bg-[#E3F8F2] text-[#0F766E]' : 'bg-[#FEF3C7] text-[#92400E]'
            }`;
            inner.textContent = flags.inner ? '100 m Check-In ✓ Verified' : '100 m Check-In — Pending';
        }
    };

    const renderMetrics = (data) => {
        const ahead = document.getElementById('waiting-ahead');
        const engaged = document.getElementById('engaged-count');
        const total = document.getElementById('waiting-total');
        const focusAhead = document.getElementById('focus-ahead');
        const focusEngaged = document.getElementById('focus-engaged');
        const focusWaiting = document.getElementById('focus-waiting');

        if (ahead) {
            ahead.textContent = data.metrics.waiting_ahead;
        }

        if (engaged) {
            engaged.textContent = data.metrics.engaged;
        }

        if (total) {
            total.textContent = data.metrics.waiting_total;
        }

        // Waiting focus layout: "ahead" is the number a waiting patient
        // checks, so it gets the biggest type (design (1).md §6.2).
        if (focusAhead) {
            focusAhead.textContent = data.metrics.waiting_ahead;
        }

        if (focusEngaged) {
            focusEngaged.textContent = data.metrics.engaged;
        }

        if (focusWaiting) {
            focusWaiting.textContent = data.metrics.waiting_total;
        }
    };

    const applyStatus = (data) => {
        if (typeof data.has_feedback === 'boolean') {
            hasSubmittedFeedback = data.has_feedback;
        }

        renderState(data.state);
        renderBubble(data);
        renderTravelInfo(data);
        renderDepartureBanner(data);

        // Room call text (the room card is the alert surface).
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

        // The QR lives inside the "Reopen on another device" sheet —
        // only the image needs rendering; the sheet controls visibility.
        QRCode.toDataURL(window.location.origin + `/queue/ticket/${uuid}`, {
            width: 240,
            margin: 1,
            color: { dark: '#161D6F', light: '#ffffff' },
        })
            .then((dataUrl) => {
                qrImage.src = dataUrl;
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
        // The room card (role=alert) is the visual surface; the sensory
        // layer completes the alert (design (1).md §6.3).
        window.scrollTo({ top: 0, behavior: 'smooth' });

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

    // Enable Alerts appears on the main row (scheduled/waiting) and in
    // the "More" sheet (consultation/completed) — bind both.
    const requestAlerts = async (button) => {
        if (!('Notification' in window)) {
            toast('Notifications are not supported here — but the chime, vibration and voice alert will still play on this page.');
            playChime();
            button.remove();

            return;
        }

        const permission = await Notification.requestPermission();

        if (permission === 'granted') {
            toast('Alerts enabled — hear the preview!');
            playChime();
            button.textContent = 'Alerts On';
            button.disabled = true;
        } else {
            toast('Notifications are blocked in your browser settings. The in-page chime will still play.');
            playChime();
        }
    };

    ['notify-button', 'notify-button-extras'].forEach((id) => {
        const button = document.getElementById(id);

        button?.addEventListener('click', () => requestAlerts(button));
    });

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

    // Viva demo GPS source toggle (sheet): navy active pill, and the
    // collapsed pill mirrors the active mode (design (1).md §4.4).
    const GPS_MODE_LABELS = {
        real: 'Real Device GPS',
        hospital: 'Jasin Hospital',
        2800: 'Simulated 2.8 km',
        45: 'Simulated 45 m',
        6500: 'Simulated 6.5 km',
    };

    const gpsButtons = document.querySelectorAll('#demo-gps-toggle [data-gps]');

    const paintGpsButtons = (activeSource) => {
        gpsButtons.forEach((b) => {
            const active = b.dataset.gps === String(activeSource);
            const danger = b.dataset.gps === '6500';

            b.className = `rounded-full min-h-11 px-3 text-xs font-semibold transition ${
                active
                    ? (danger ? 'bg-[#B91C1C] text-white' : 'bg-[var(--ink-900)] text-white')
                    : (danger ? 'bg-[#FDECEB] text-[#B91C1C]' : 'bg-white text-[#5F6E84] border border-[var(--border-hairline)]')
            }`;
            b.setAttribute('aria-pressed', active ? 'true' : 'false');
        });

        const modeLabel = document.getElementById('ticket-demo-mode');

        if (modeLabel) {
            modeLabel.textContent = GPS_MODE_LABELS[activeSource] ?? GPS_MODE_LABELS.real;
        }
    };

    gpsButtons.forEach((button) => {
        button.addEventListener('click', () => {
            window.__careqGpsSource = button.dataset.gps;
            paintGpsButtons(button.dataset.gps);

            // Switching the GPS source invalidates a prior error banner.
            document.getElementById('error-box')?.classList.add('hidden');
        });
    });

    paintGpsButtons(window.__careqGpsSource ?? 'real');

    // Graceful degradation: poll when WebSockets are unavailable.
    setInterval(() => {
        if (!wsConnected && uuid) {
            loadStatus();
        }
    }, 5000);

    /* ---------------- post-visit anonymous feedback ----------------- */

    const feedbackForm = document.getElementById('feedback-form');

    if (feedbackForm) {
        const RATING_LABELS = {
            1: 'Poor',
            2: 'Fair',
            3: 'Good',
            4: 'Very Good',
            5: 'Excellent',
        };

        let selectedRating = 0;
        const starButtons = document.querySelectorAll('#feedback-stars .feedback-star-btn');
        const ratingLabel = document.getElementById('feedback-rating-label');
        const commentInput = document.getElementById('feedback-comment');
        const charCount = document.getElementById('feedback-char-count');
        const errorEl = document.getElementById('feedback-error');
        const submitBtn = document.getElementById('feedback-submit');

        const paintStars = (rating) => {
            starButtons.forEach((btn) => {
                const value = Number(btn.dataset.rating);
                const active = value <= rating;

                btn.classList.toggle('text-[#F59E0B]', active);
                btn.classList.toggle('bg-[#FEF3C7]', active);
                btn.classList.toggle('text-[#CBD5E1]', !active);
                btn.classList.toggle('bg-[var(--surface-subtle)]', !active);
                btn.setAttribute('aria-pressed', value === rating ? 'true' : 'false');
            });

            if (ratingLabel) {
                ratingLabel.textContent = rating > 0
                    ? `${rating} / 5 — ${RATING_LABELS[rating]}`
                    : 'Tap a star to rate your visit';
                ratingLabel.className = `mt-2 text-center text-xs font-semibold min-h-[16px] ${
                    rating > 0 ? 'text-[var(--teal-700)]' : 'text-[#5F6E84]'
                }`;
            }
        };

        starButtons.forEach((btn) => {
            btn.addEventListener('click', () => {
                selectedRating = Number(btn.dataset.rating);
                paintStars(selectedRating);
                errorEl?.classList.add('hidden');
            });
        });

        commentInput?.addEventListener('input', () => {
            if (charCount) {
                charCount.textContent = `${commentInput.value.length} / 500`;
            }
        });

        feedbackForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            errorEl?.classList.add('hidden');

            if (selectedRating < 1 || selectedRating > 5) {
                if (errorEl) {
                    errorEl.textContent = 'Please select a star rating from 1 to 5 before submitting.';
                    errorEl.classList.remove('hidden');
                }

                return;
            }

            const originalText = submitBtn?.textContent ?? 'Submit Feedback';

            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Submitting…';
            }

            try {
                const token = localStorage.getItem('careq_session_token') ?? '';
                const response = await fetch(`/api/pwa/tickets/${uuid}/feedback`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-Session-Token': token,
                    },
                    body: JSON.stringify({
                        session_token: token,
                        rating: selectedRating,
                        comment: commentInput?.value.trim() || null,
                    }),
                });

                const payload = await response.json().catch(() => ({}));

                if (response.status === 201 || response.status === 409) {
                    hasSubmittedFeedback = true;
                    renderFeedbackSection('completed');

                    return;
                }

                if (errorEl) {
                    errorEl.textContent = payload.message ?? 'Unable to submit feedback right now. Please try again.';
                    errorEl.classList.remove('hidden');
                }
            } catch (error) {
                if (errorEl) {
                    errorEl.textContent = 'Network error. Please check your connection and try again.';
                    errorEl.classList.remove('hidden');
                }
            } finally {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = originalText;
                }
            }
        });
    }

    loadStatus();
    renderQr();
    bindSheets();
    bindStickyBarKeyboard();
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

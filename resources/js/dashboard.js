import Chart from 'chart.js/auto';

const STATE_COLORS = {
    scheduled: '#3b82f6',
    waiting: '#f59e0b',
    engaged: '#8b5cf6',
    completed: '#10b981',
    missed: '#f43f5e',
};

const STATE_LABELS = {
    scheduled: 'Scheduled',
    waiting: 'Waiting',
    engaged: 'Engaged',
    completed: 'Completed',
    missed: 'Missed',
};

const root = document.querySelector('[data-clinic]');
const csrf = document.querySelector('meta[name="csrf-token"]')?.content;

const config = {
    clinicId: Number(root.dataset.clinic),
    clinicLat: Number(root.dataset.clinicLat),
    clinicLon: Number(root.dataset.clinicLon),
    mohTarget: Number(root.dataset.mohTarget),
    dataEndpoint: root.dataset.endpoint,
    userRole: root.dataset.role,
};

let state = {
    summary: JSON.parse(root.dataset.summary),
    analytics: JSON.parse(root.dataset.analytics),
    tickets: JSON.parse(root.dataset.tickets),
    rooms: JSON.parse(root.dataset.rooms),
};

const searchQueries = {};

const escapeHtml = (value) => {
    const div = document.createElement('div');

    div.textContent = value ?? '';

    return div.innerHTML;
};

const initials = (name) => name
    ?.split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase())
    .join('') || '?';

const formatTime = (iso) => {
    if (!iso) {
        return '—';
    }

    return new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
};

const formatDistance = (meters) => (meters >= 1000
    ? `${(meters / 1000).toFixed(1)} km`
    : `${Math.round(meters)} m`);

/* ------------------------------------------------------------------ */
/* Geofence simulator: lat/lon offset due north of the clinic          */
/* ------------------------------------------------------------------ */

const METERS_PER_DEGREE_LATITUDE = 111320;

/**
 * Returns simulated patient coordinates the given distance
 * (meters) north of the clinic, mirroring the backend's
 * GeofenceService::coordinatesOffsetFrom().
 */
/**
 * Returns simulated patient coordinates the given distance
 * (meters) due north of the clinic, mirroring the backend's
 * GeofenceService::coordinatesOffsetFrom().
 */
const coordinatesOffsetFromClinic = (meters) => ({
    latitude: Number((config.clinicLat + meters / METERS_PER_DEGREE_LATITUDE).toFixed(7)),
    longitude: config.clinicLon,
});

const touchLastUpdated = () => {
    const el = document.getElementById('last-updated');

    if (el) {
        el.textContent = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    }
};

/* ------------------------------------------------------------------ */
/* Rendering                                                           */
/* ------------------------------------------------------------------ */

function renderKpis() {
    for (const stateKey of Object.keys(STATE_LABELS)) {
        const el = document.querySelector(`[data-counter="${stateKey}"]`);
        if (el) {
            el.textContent = state.summary[stateKey] ?? 0;
        }

        const tabCount = document.querySelector(`[data-tab-count="${stateKey}"]`);
        if (tabCount) {
            tabCount.textContent = state.summary[stateKey] ?? 0;
        }
    }

    const meanWait = state.analytics.mean_wait_minutes;
    const meanWaitEl = document.querySelector('[data-counter="mean_wait"]');
    if (meanWaitEl) {
        meanWaitEl.textContent = meanWait !== null ? `${meanWait} min` : '—';

        const overTarget = meanWait !== null && meanWait > config.mohTarget;

        meanWaitEl.classList.toggle('text-rose-600', overTarget);
        meanWaitEl.classList.toggle('text-careq-900', !overTarget);
    }

    const noShowEl = document.querySelector('[data-counter="no_show_ratio"]');
    if (noShowEl) {
        noShowEl.textContent = `${Math.round((state.analytics.no_show_ratio ?? 0) * 100)}%`;
    }
}

function renderTickets() {
    for (const stateKey of Object.keys(STATE_LABELS)) {
        const tbody = document.querySelector(`[data-ticket-table="${stateKey}"]`);
        const emptyNote = document.querySelector(`[data-empty-note="${stateKey}"]`);
        if (!tbody) {
            continue;
        }

        const query = (searchQueries[stateKey] ?? '').trim().toLowerCase();
        const tickets = state.tickets.filter((ticket) => ticket.state === stateKey && matchesSearch(ticket, query));

        tbody.innerHTML = tickets.map((ticket) => renderRow(ticket)).join('');

        if (emptyNote) {
            const hasTicketsInState = state.tickets.some((ticket) => ticket.state === stateKey);

            emptyNote.textContent = hasTicketsInState && query
                ? `No tickets match "${searchQueries[stateKey].trim()}".`
                : `No ${stateKey} tickets right now.`;
            emptyNote.classList.toggle('hidden', tickets.length > 0);
        }
    }

    bindActionButtons();
}

function matchesSearch(ticket, query) {
    if (!query) {
        return true;
    }

    return ticket.ticket_number.toLowerCase().includes(query)
        || ticket.patient_name.toLowerCase().includes(query);
}

function bindSearchInputs() {
    document.querySelectorAll('[data-ticket-search]').forEach((input) => {
        input.addEventListener('input', () => {
            searchQueries[input.dataset.ticketSearch] = input.value;
            renderTickets();
        });
    });
}

    const renderRow = (ticket) => {
        const time = formatTime(
            ticket.checked_in_at ?? ticket.scheduled_at ?? ticket.engaged_at ?? ticket.completed_at ?? ticket.missed_at,
        );

        // Walk-in tickets were attested physically at the counter — their
        // GPS verification flags are honestly false, so show the counter
        // badge instead of geofence chips.
        const geofence = ticket.source === 'walk_in'
            ? '<span class="inline-flex items-center rounded-full bg-careq-200 px-2 py-0.5 text-[11px] font-bold text-careq-900">Walk-in (Counter)</span>'
            : [
                ticket.outer_geofence_verified
                    ? '<span class="inline-flex items-center rounded-full bg-careq-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-800">5 km</span>'
                    : '',
                ticket.inner_geofence_verified
                    ? '<span class="inline-flex items-center rounded-full bg-careq-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-800">100 m</span>'
                    : '',
            ].filter(Boolean).join(' ') || '<span class="text-xs text-gray-400">—</span>';

    return `
        <tr data-ticket-row="${ticket.id}" class="text-gray-800 transition hover:bg-gray-50/80">
            <td class="py-3.5 pr-4 pl-1">
                <span class="font-semibold tabular-nums text-careq-900">${escapeHtml(ticket.ticket_number)}</span>
            </td>
            <td class="py-3.5 pr-4">
                <span class="flex items-center gap-3">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-[11px] font-bold text-white"
                          style="background-color: ${STATE_COLORS[ticket.state] ?? '#94a3b8'}">
                        ${escapeHtml(initials(ticket.patient_name))}
                    </span>
                    <span class="truncate max-w-[16ch] font-medium text-gray-700">${escapeHtml(ticket.patient_name)}</span>
                </span>
            </td>
            <td class="py-3.5 pr-4 tabular-nums text-gray-500">${time}</td>
            <td class="py-3.5 pr-4">${geofence}</td>
            <td class="py-3.5 pr-4">
                ${ticket.room_number
                    ? `<span class="inline-flex items-center rounded-full bg-careq-200 px-2.5 py-0.5 text-[11px] font-semibold text-careq-900">${escapeHtml(ticket.room_number)}</span>`
                    : '<span class="text-xs text-gray-400">—</span>'}
            </td>
            <td class="py-3.5 pr-1">
                <div class="flex flex-wrap items-center justify-end gap-2">${renderActions(ticket)}</div>
            </td>
        </tr>
    `;
}

const BUTTON_BASE = 'inline-flex items-center justify-center gap-1.5 rounded-full px-3.5 py-1.5 text-xs font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-1 transition disabled:opacity-50 disabled:cursor-not-allowed';

function renderActions(ticket) {
    const voidButton = config.userRole === 'admin'
        ? `
            <button data-action="void" data-id="${ticket.id}"
                class="${BUTTON_BASE} border border-rose-200 text-rose-600 hover:bg-rose-50 focus-visible:ring-rose-400">
                Void
            </button>
        `
        : '';

    switch (ticket.state) {
        case 'scheduled':
            return `
                <span class="inline-flex items-center gap-1.5">
                    <select data-distance-for="${ticket.id}" aria-label="Simulated distance from clinic"
                        class="rounded-full border-careq-200 bg-careq-100 text-xs font-medium text-careq-900 focus:border-careq-400 focus-visible:ring-2 focus-visible:ring-careq-400/50">
                        <option value="50" class="bg-white">50 m (inside)</option>
                        <option value="300" class="bg-white">300 m (near)</option>
                        <option value="6000" class="bg-white">6 km (far)</option>
                    </select>
                    <button data-action="check-in" data-id="${ticket.id}"
                        class="${BUTTON_BASE} bg-careq-200 text-careq-900 hover:bg-careq-300 focus-visible:ring-careq-400">
                        Check In
                    </button>
                </span>
                <button data-action="timeout" data-id="${ticket.id}"
                    class="${BUTTON_BASE} bg-rose-600 text-white hover:bg-rose-500 focus-visible:ring-rose-400 shadow-sm shadow-rose-600/25">
                    Mark Timeout
                </button>
                ${voidButton}
            `;
        case 'waiting':
            return `
                <span class="inline-flex items-center gap-1.5">
                    <select data-room-for="${ticket.id}" aria-label="Room"
                        class="rounded-full border-careq-200 bg-careq-100 text-xs font-medium text-careq-900 focus:border-careq-400 focus-visible:ring-2 focus-visible:ring-careq-400/50">
                        ${state.rooms.map((room) => `<option value="${room.id}" class="bg-white">${escapeHtml(room.room_number)}</option>`).join('')}
                    </select>
                    <button data-action="call" data-id="${ticket.id}"
                        class="${BUTTON_BASE} bg-careq-900 text-white hover:bg-careq-700 focus-visible:ring-careq-500 shadow-sm shadow-careq-900/25">
                        Call to Room
                    </button>
                </span>
                <button data-action="no-show" data-id="${ticket.id}"
                    class="${BUTTON_BASE} bg-rose-600 text-white hover:bg-rose-500 focus-visible:ring-rose-400 shadow-sm shadow-rose-600/25">
                    Mark No-Show
                </button>
                ${voidButton}
            `;
        case 'engaged':
            return `
                <button data-action="finish" data-id="${ticket.id}"
                    class="${BUTTON_BASE} bg-careq-900 text-white hover:bg-careq-700 focus-visible:ring-careq-500 shadow-sm shadow-careq-900/25">
                    Finish Session
                </button>
                ${voidButton}
            `;
        default:
            return `${voidButton}<span class="text-xs text-gray-400">Immutable</span>`;
    }
}

/* ------------------------------------------------------------------ */
/* Charts                                                              */
/* ------------------------------------------------------------------ */

const isDark = document.documentElement.classList.contains('dark');
Chart.defaults.font.family = 'Figtree, ui-sans-serif, system-ui, sans-serif';
Chart.defaults.font.size = 11;
Chart.defaults.color = isDark ? '#9ca3af' : '#6b7280';

const gridColor = isDark ? 'rgba(75, 85, 99, 0.25)' : 'rgba(107, 114, 128, 0.12)';

const hourlyLabels = Object.keys(state.analytics.hourly ?? {}).map((hour) => `${String(hour).padStart(2, '0')}:00`);

const arrivalsChart = new Chart(document.getElementById('arrivals-chart'), {
    type: 'bar',
    data: {
        labels: hourlyLabels,
        datasets: [{
            label: 'Patient arrivals',
            data: Object.values(state.analytics.hourly ?? {}).map((entry) => entry.arrivals),
            backgroundColor: '#98ded9',
            hoverBackgroundColor: '#5fb3ac',
            borderRadius: 7,
            maxBarThickness: 34,
        }],
    },
    options: chartOptions(),
});

const compositionChart = new Chart(document.getElementById('composition-chart'), {
    type: 'doughnut',
    data: {
        labels: Object.values(STATE_LABELS),
        datasets: [{
            data: Object.keys(STATE_LABELS).map((stateKey) => state.summary[stateKey] ?? 0),
            backgroundColor: Object.values(STATE_COLORS),
            borderWidth: 3,
            borderColor: isDark ? '#111827' : '#ffffff',
            hoverOffset: 6,
        }],
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '64%',
        plugins: {
            legend: {
                position: 'bottom',
                labels: { usePointStyle: true, pointStyle: 'circle', boxHeight: 7, padding: 14 },
            },
        },
    },
});

const waitTimeChart = new Chart(document.getElementById('wait-time-chart'), {
    type: 'line',
    data: {
        labels: hourlyLabels,
        datasets: [
            {
                label: 'Mean waiting time (min)',
                data: Object.values(state.analytics.hourly ?? {}).map((entry) => entry.mean_wait),
                borderColor: STATE_COLORS.waiting,
                backgroundColor: 'rgba(245, 158, 11, 0.12)',
                fill: true,
                tension: 0.35,
                spanGaps: true,
                pointRadius: 3,
                pointBackgroundColor: STATE_COLORS.waiting,
            },
            {
                label: `MOH target (${config.mohTarget} min)`,
                data: hourlyLabels.map(() => config.mohTarget),
                borderColor: STATE_COLORS.missed,
                borderDash: [6, 6],
                pointRadius: 0,
            },
        ],
    },
    options: chartOptions({ legend: true }),
});

function chartOptions({ legend = false } = {}) {
    return {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
            y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: gridColor } },
            x: { grid: { display: false } },
        },
        plugins: { legend: { display: legend, labels: { usePointStyle: true, boxHeight: 7 } } },
    };
}

function updateCharts() {
    arrivalsChart.data.datasets[0].data = Object.values(state.analytics.hourly ?? {}).map((entry) => entry.arrivals);
    arrivalsChart.update();

    compositionChart.data.datasets[0].data = Object.keys(STATE_LABELS).map((stateKey) => state.summary[stateKey] ?? 0);
    compositionChart.update();

    waitTimeChart.data.datasets[0].data = Object.values(state.analytics.hourly ?? {}).map((entry) => entry.mean_wait);
    waitTimeChart.update();
}

/* ------------------------------------------------------------------ */
/* Actions & live refresh                                              */
/* ------------------------------------------------------------------ */

const ACTION_ENDPOINTS = {
    simulate: { method: 'POST', url: () => '/queue/simulate' },
    'walk-in': { method: 'POST', url: () => '/queue/walk-in' },
    timeout: { method: 'POST', url: (id) => `/queue/tickets/${id}/timeout` },
    call: { method: 'POST', url: (id) => `/queue/tickets/${id}/call` },
    'no-show': { method: 'POST', url: (id) => `/queue/tickets/${id}/no-show` },
    finish: { method: 'POST', url: (id) => `/queue/tickets/${id}/finish` },
    void: { method: 'DELETE', url: (id) => `/queue/tickets/${id}` },
};

/**
 * Resulting FSM state of each staff action — used for the optimistic
 * local update so the table re-renders the moment the action succeeds
 * instead of waiting for the WebSocket broadcast round trip.
 */
const ACTION_RESULT_STATE = {
    finish: 'completed',
    timeout: 'missed',
    'no-show': 'missed',
    call: 'engaged',
};

const SPINNER = '<svg class="h-3.5 w-3.5 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"/></svg>';

async function postJson(url, body = {}) {
    return fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrf,
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify(body),
    });
}

async function withSpinner(button, action) {
    const originalHTML = button.innerHTML;
    button.disabled = true;
    button.innerHTML = `${SPINNER}<span>Working…</span>`;

    try {
        await action();
    } catch (error) {
        toast('Network error — is the server running?', 'error');
    } finally {
        button.disabled = false;
        button.innerHTML = originalHTML;
    }
}

function bindActionButtons() {
    document.querySelectorAll('[data-action]').forEach((button) => {
        if (button.dataset.bound) {
            return;
        }

        button.dataset.bound = 'true';
        button.addEventListener('click', () => triggerAction(button));
    });
}

async function triggerAction(button) {
    const action = button.dataset.action;
    const id = button.dataset.id;

    if (action === 'check-in') {
        return checkInAtSimulatedDistance(button, id);
    }

    if (action === 'simulate') {
        return simulateIncomingPatient(button);
    }

    if (action === 'walk-in') {
        return registerWalkIn(button);
    }

    const endpoint = ACTION_ENDPOINTS[action];

    const body = {};

    if (action === 'call') {
        body.room_id = Number(document.querySelector(`[data-room-for="${id}"]`)?.value ?? state.rooms[0]?.id);
    }

    if (action === 'void') {
        const reason = window.prompt('Reason for voiding ticket?');

        if (!reason || reason.trim() === '') {
            return;
        }

        body.reason = reason.trim();
    }

    // Feedback: show a spinner and the original label back afterwards.
    await withSpinner(button, async () => {
        const response = await postJson(endpoint.url(id), body);

        if (!response.ok) {
            const payload = await response.json().catch(() => ({}));
            toast(payload.message ?? `Request failed (${response.status})`, 'error');
        } else {
            const payload = await response.json().catch(() => ({}));
            if (payload.message) {
                toast(payload.message);
            }

            applyLocalTransition(action, id);
            await refresh();
            // Safety net: if this refresh raced the DB commit, the
            // next authoritative snapshot re-syncs the table.
            setTimeout(() => refresh(), 1500);
        }
    });
}

/**
 * Optimistic update: move the ticket to its resulting FSM state in
 * the local store and re-render immediately, so the table never waits
 * for the WebSocket round trip (which can lag 2-3 s on hosts far from
 * the Pusher API). The refresh() that follows reconciles with the
 * authoritative server snapshot.
 */
function applyLocalTransition(action, id) {
    const newState = ACTION_RESULT_STATE[action];

    if (!newState) {
        return;
    }

    const ticket = state.tickets.find((t) => t.id === Number(id));

    if (!ticket) {
        return;
    }

    ticket.state = newState;

    if (action === 'call' && body_room_id_for(id)) {
        ticket.room_id = body_room_id_for(id);
    }

    const counts = {};

    for (const t of state.tickets) {
        counts[t.state] = (counts[t.state] ?? 0) + 1;
    }

    state.summary = { ...state.summary, ...counts };

    renderKpis();
    renderTickets();
}

/**
 * Resolve the room selector value for a ticket row (mirrors the body
 * used by the call action) so the optimistic update shows the room.
 */
function body_room_id_for(id) {
    const roomId = Number(document.querySelector(`[data-room-for="${id}"]`)?.value ?? state.rooms[0]?.id);

    return Number.isFinite(roomId) ? roomId : null;
}

/**
 * Walk-in registration: a patient arrives at the counter without the
 * app. Staff enters their details; the system issues a ticket from the
 * SAME atomic sequence as online draws and checks it in immediately —
 * physical presence is attested by staff (audit-logged), never by
 * faked GPS flags.
 */
async function registerWalkIn(button) {
    const name = window.prompt('Walk-in patient name:');

    if (!name || !name.trim()) {
        return;
    }

    const phone = window.prompt('Phone number (optional — leave empty to skip):') ?? '';

    await withSpinner(button, async () => {
        const response = await postJson(ACTION_ENDPOINTS['walk-in'].url(), {
            patient_name: name.trim(),
            patient_phone: phone.trim() || null,
        });

        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            toast(payload.message ?? `Request failed (${response.status})`, 'error');

            return;
        }

        toast(payload.message ?? 'Walk-in registered');
        await refresh();
    });
}

/* ------------------------------------------------------------------ */
/* Geofence-powered check-in (real verification, simulated GPS)         */
/* ------------------------------------------------------------------ */

/**
 * Check-in flow: send simulated patient coordinates to the geofence
 * API, and only if the inner (100 m) perimeter passes do we ask the
 * FSM to transition the ticket.
 */
async function checkInAtSimulatedDistance(button, id) {
    const ticket = state.tickets.find((t) => t.id === Number(id));
    const distanceM = Number(document.querySelector(`[data-distance-for="${id}"]`)?.value ?? 50);

    await withSpinner(button, async () => {
        const coordinates = coordinatesOffsetFromClinic(distanceM);

        const locationResponse = await fetch(`/api/tickets/${ticket.uuid}/location`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(coordinates),
        });

        if (!locationResponse.ok) {
            const payload = await locationResponse.json().catch(() => ({}));
            toast(payload.message ?? `Location check failed (${locationResponse.status})`, 'error');

            return;
        }

        const location = await locationResponse.json();

        if (!location.inner_geofence_verified) {
            toast(
                `${location.ticket_number} is ${formatDistance(location.distance_m)} from the clinic — outside the 100 m check-in zone`,
                'error',
            );

            await refresh();

            return;
        }

        const checkInResponse = await postJson(`/queue/tickets/${id}/check-in`, {});

        if (!checkInResponse.ok) {
            const payload = await checkInResponse.json().catch(() => ({}));
            toast(payload.message ?? 'Check-in failed', 'error');

            return;
        }

        toast(`${location.ticket_number} checked in (${formatDistance(location.distance_m)} from clinic)`);
        await refresh();
    });
}

/**
 * Phase 1 simulator: draw a ticket as a patient detected just inside
 * the 5 km outer perimeter, then verify them by posting simulated
 * coordinates to the geofence API.
 */
async function simulateIncomingPatient(button) {
    await withSpinner(button, async () => {
        const response = await postJson('/queue/simulate', {});
        const payload = await response.json();

        if (!response.ok) {
            toast(payload.message ?? `Request failed (${response.status})`, 'error');

            return;
        }

        const coordinates = coordinatesOffsetFromClinic(4500);
        const locationResponse = await fetch(`/api/tickets/${payload.ticket.uuid}/location`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(coordinates),
        });
        const location = await locationResponse.json();

        toast(
            `${payload.ticket.ticket_number} drawn — patient detected ${formatDistance(location.distance_m)} away`
            + `${location.outer_geofence_verified ? ' (5 km zone ✓)' : ' (outside 5 km zone!)'}`,
            location.outer_geofence_verified ? 'info' : 'error',
        );

        await refresh();
    });
}

// Monotonic guard: only the most recently REQUESTED snapshot may be
// applied. Concurrent refreshes (staff action + WebSocket broadcast)
// can resolve out of order — without this guard a stale response that
// resolves last overwrites fresh state and "un-renders" the queue.
let refreshGeneration = 0;

async function refresh() {
    const generation = ++refreshGeneration;

    try {
        const response = await fetch(config.dataEndpoint, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const payload = await response.json();

        if (generation !== refreshGeneration) {
            return;
        }

        state.summary = payload.summary;
        state.analytics = payload.analytics;
        state.tickets = payload.tickets;

        renderKpis();
        renderTickets();
        updateCharts();
        touchLastUpdated();
    } catch (error) {
        // Silent: the next WebSocket event will retry the refresh.
    }
}

function toast(message, kind = 'info') {
    const container = document.getElementById('careq-toast');
    const element = document.createElement('div');

    element.className = `flex items-center gap-2.5 rounded-xl px-4 py-3 text-sm font-medium text-white shadow-lg max-w-sm ${
        kind === 'error' ? 'bg-rose-600' : 'bg-careq-900'
    }`;
    element.innerHTML = `${kind === 'error'
        ? '<svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>'
        : '<svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>'
    }<span>${escapeHtml(message)}</span>`;
    container.appendChild(element);

    setTimeout(() => element.remove(), 4000);
}

/* ------------------------------------------------------------------ */
/* Echo live synchronization + polling fallback                        */
/* ------------------------------------------------------------------ */

let wsConnected = false;

// Graceful degradation: if no WebSocket connection is established within
// 6 seconds (e.g. hosts without Reverb), switch the status pill to
// polling mode so the indicator reflects the actual update method.
setTimeout(() => {
    if (!wsConnected) {
        const dot = document.getElementById('ws-status');
        const text = document.getElementById('ws-status-text');

        dot?.classList.remove('bg-red-500');
        dot?.classList.add('bg-amber-500');
        text.textContent = 'Auto-refresh (5 s)';
    }
}, 6000);

if (window.Echo) {
    window.Echo.channel(`clinic.${config.clinicId}.queue`)
        .listen('.QueueStateUpdated', (event) => {
            setWsStatus(true);
            toast(`${event.ticket.ticket_number}: ${event.new_state}${event.room_number ? ` → ${event.room_number}` : ''}`);
            refresh();
        })
        .listen('.QueueTicketVoided', (event) => {
            setWsStatus(true);
            toast(`${event.ticket_number} voided`);
            refresh();
        })
        .listen('.PatientGeofenceChecked', (event) => {
            setWsStatus(true);
            toast(
                `${event.ticket_number}: ${formatDistance(event.distance_m)} away`
                + `${event.inner_geofence_verified ? ' — 100 m ✓' : (event.outer_geofence_verified ? ' — 5 km ✓' : ' — outside geofence')}`,
                event.outer_geofence_verified ? 'info' : 'error',
            );
            refresh();
        });

    window.Echo.connector.pusher.connection.bind('connected', () => setWsStatus(true));
    window.Echo.connector.pusher.connection.bind('disconnected', () => setWsStatus(false));
}

function setWsStatus(connected) {
    wsConnected = connected;

    const dot = document.getElementById('ws-status');
    const text = document.getElementById('ws-status-text');

    dot?.classList.toggle('bg-emerald-500', connected);
    dot?.classList.toggle('bg-red-500', !connected);
    text.textContent = connected ? 'Live' : 'Connecting…';
}

// Graceful degradation: when no WebSocket (e.g. hosts without Reverb),
// poll the dashboard snapshot every 5 seconds instead.
setInterval(() => {
    if (!wsConnected) {
        refresh();
    }
}, 5000);

renderKpis();
renderTickets();
bindSearchInputs();
touchLastUpdated();

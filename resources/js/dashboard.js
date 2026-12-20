import Chart from 'chart.js/auto';

/* FSM state tokens (DESIGN.md §3.3): colour + icon + label, never colour alone */
const STATE_COLORS = {
    scheduled: '#4A9EE5',
    waiting: '#2AB3A6',
    engaged: '#34D399',
    completed: '#94A3B8',
    missed: '#F87171',
};

const STATE_META = {
    scheduled: { label: 'Off-Site', bg: '#E8F4FD', fg: '#1D6FA5', icon: 'M12 21s-7-5.1-7-11a7 7 0 1114 0c0 5.9-7 11-7 11z M12 12.5a2.5 2.5 0 100-5 2.5 2.5 0 000 5z' },
    waiting: { label: 'On-Site Ready', bg: '#E3F8F2', fg: '#0F766E', icon: 'M12 6v6l4 2 M21 12a9 9 0 11-18 0 9 9 0 0118 0z' },
    engaged: { label: 'In Consultation', bg: '#18212D', fg: '#FFFFFF', icon: 'M4.8 2.3A.3.3 0 105 2H4a2 2 0 00-2 2v5a6 6 0 006 6 6 6 0 006-6V4a2 2 0 00-2-2h-1a.2.2 0 10.3.3 M8 15a1 1 0 100 5 1 1 0 000-5 M13 16a1 1 0 100 5 1 1 0 000-5 M22 10h-4 M20 12v-2' },
    completed: { label: 'Completed', bg: '#F1F5F9', fg: '#475569', icon: 'M9 12l2 2 4-4 M12 21a9 9 0 100-18 9 9 0 000 18z' },
    missed: { label: 'Missed', bg: '#FDECEB', fg: '#B91C1C', icon: 'M15 18a6 6 0 00-12 0 M9.5 8.5l-2-2 M15 9a6 6 0 00-6 6 M17 3l4 4 M3 21l2-14 14-2' },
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
    for (const stateKey of Object.keys(STATE_META)) {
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
    document.querySelectorAll('[data-counter="mean_wait"]').forEach((meanWaitEl) => {
        meanWaitEl.textContent = meanWait !== null ? `${meanWait} min` : '—';
    });

    const noShowEl = document.querySelector('[data-counter="no_show_ratio"]');
    if (noShowEl) {
        noShowEl.textContent = `${Math.round((state.analytics.no_show_ratio ?? 0) * 100)}%`;
    }

    renderHero();
    renderTiles();
    renderRoomStatus();
    renderCompositionLegend();
}

/* Hero card: latest engaged ticket + room + minutes in consultation */
function renderHero() {
    const ticketEl = document.getElementById('hero-ticket');
    const subEl = document.getElementById('hero-sub');
    const waitingEl = document.getElementById('hero-waiting');
    const avgEl = document.getElementById('hero-avg');
    const servedEl = document.getElementById('hero-served');

    const serving = [...state.tickets]
        .filter((ticket) => ticket.state === 'engaged' && ticket.engaged_at)
        .sort((a, b) => new Date(b.engaged_at) - new Date(a.engaged_at))[0];

    if (ticketEl) {
        ticketEl.textContent = serving ? serving.ticket_number : '—';
    }

    if (subEl) {
        if (serving) {
            const minutes = Math.max(1, Math.round((Date.now() - new Date(serving.engaged_at).getTime()) / 60000));

            subEl.textContent = `${serving.room_number ?? '—'} · ${minutes} min in consultation · ${serving.patient_name ?? ''}`;
        } else {
            subEl.textContent = 'No patient currently in consultation';
        }
    }

    if (waitingEl) {
        waitingEl.textContent = state.summary.waiting ?? 0;
    }

    if (avgEl) {
        avgEl.textContent = state.analytics.mean_wait_minutes !== null
            ? `${state.analytics.mean_wait_minutes}`
            : '—';
    }

    if (servedEl) {
        servedEl.textContent = (state.summary.completed ?? 0) + (state.summary.engaged ?? 0);
    }
}

/* Insight tiles (DESIGN.md §7.11) */
function renderTiles() {
    const engaged = document.getElementById('tile-engaged');
    const waiting = document.getElementById('tile-waiting');
    const missed = document.getElementById('tile-missed');

    if (engaged) {
        engaged.textContent = state.summary.engaged ?? 0;
    }

    if (waiting) {
        waiting.textContent = state.summary.waiting ?? 0;
    }

    if (missed) {
        missed.textContent = state.summary.missed ?? 0;
    }
}

/* Consultation room status pills (DESIGN.md §7.12) */
function renderRoomStatus() {
    const container = document.getElementById('room-status');

    if (!container) {
        return;
    }

    const engagedByRoom = {};
    for (const ticket of state.tickets) {
        if (ticket.state === 'engaged' && ticket.room_number) {
            engagedByRoom[ticket.room_number] = ticket;
        }
    }

    container.innerHTML = state.rooms.map((room) => {
        const ticket = engagedByRoom[room.room_number];

        if (ticket) {
            const minutes = Math.max(1, Math.round((Date.now() - new Date(ticket.engaged_at).getTime()) / 60000));

            return `
                <div class="flex items-center justify-between rounded-[14px] bg-[var(--surface-obsidian)] px-3.5 py-2.5">
                    <span class="flex items-center gap-2 text-sm font-semibold text-white">
                        <span class="h-2 w-2 rounded-full" style="background:#34D399;"></span>
                        ${escapeHtml(room.room_number)}
                    </span>
                    <span class="text-xs text-white/85 tabular-nums">${escapeHtml(ticket.ticket_number)} · ${minutes} min</span>
                </div>
            `;
        }

        return `
            <div class="flex items-center justify-between rounded-[14px] bg-[var(--teal-50)] px-3.5 py-2.5">
                <span class="flex items-center gap-2 text-sm font-semibold text-[var(--teal-700)]">
                    <span class="h-2 w-2 rounded-full bg-[var(--teal-500)]"></span>
                    ${escapeHtml(room.room_number)}
                </span>
                <span class="text-xs text-[var(--teal-700)]">Free</span>
            </div>
        `;
    }).join('');
}

/* Pill legend with counts for the composition doughnut (DESIGN.md §8) */
function renderCompositionLegend() {
    const legend = document.getElementById('composition-legend');
    const total = document.getElementById('composition-total');

    if (total) {
        total.textContent = Object.keys(STATE_META).reduce(
            (sum, stateKey) => sum + (state.summary[stateKey] ?? 0),
            0,
        );
    }

    if (!legend) {
        return;
    }

    legend.innerHTML = Object.entries(STATE_META).map(([stateKey, meta]) => `
        <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold" style="background:${meta.bg};color:${meta.fg};">
            <span class="h-1.5 w-1.5 rounded-full" style="background:${STATE_COLORS[stateKey]};"></span>
            ${meta.label}
            <span class="tabular-nums opacity-80">${state.summary[stateKey] ?? 0}</span>
        </span>
    `).join('');
}

const knownTicketIds = new Set();

function renderTickets() {
    for (const stateKey of Object.keys(STATE_META)) {
        const tbody = document.querySelector(`[data-ticket-table="${stateKey}"]`);
        const emptyNote = document.querySelector(`[data-empty-note="${stateKey}"]`);
        if (!tbody) {
            continue;
        }

        const query = (searchQueries[stateKey] ?? '').trim().toLowerCase();
        const tickets = state.tickets.filter((ticket) => ticket.state === stateKey && matchesSearch(ticket, query));

        tbody.innerHTML = tickets.map((ticket) => renderRow(ticket)).join('');

        // Gentle enter animation for tickets we have not seen before
        // (DESIGN.md §10): 300ms fade + slide, then a mint pulse.
        tbody.querySelectorAll('[data-ticket-row]').forEach((row) => {
            const id = row.dataset.ticketRow;

            if (!knownTicketIds.has(id)) {
                knownTicketIds.add(id);
                row.classList.add('row-enter');
            }
        });

        if (emptyNote) {
            const hasTicketsInState = state.tickets.some((ticket) => ticket.state === stateKey);
            const friendlyLabel = STATE_META[stateKey]?.label ?? stateKey;

            emptyNote.textContent = hasTicketsInState && query
                ? `No tickets match "${searchQueries[stateKey].trim()}".`
                : `No ${friendlyLabel.toLowerCase()} patients right now.`;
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
        // chip instead of geofence chips (DESIGN.md §3.5).
        const geofence = ticket.source === 'walk_in'
            ? chip('#EEF2FF', '#4338CA', 'M5 20v-9a3 3 0 013-3h8a3 3 0 013 3v9 M3 20h18 M9 7a3 3 0 106 0 3 3 0 10-6 0', 'Walk-in')
            : [
                ticket.outer_geofence_verified
                    ? chip('#E8F4FD', '#1D6FA5', 'M12 21s-7-5.1-7-11a7 7 0 1114 0c0 5.9-7 11-7 11z M12 12.5a2.5 2.5 0 100-5 2.5 2.5 0 000 5z', '5 km ✓')
                    : '',
                ticket.inner_geofence_verified
                    ? chip('#E3F8F2', '#0F766E', 'M3 11l9-8 9 8 M5 9v11h14V9', '100 m ✓')
                    : '',
            ].filter(Boolean).join(' ') || '<span class="text-xs text-[var(--slate-400)]">—</span>';

        const meta = STATE_META[ticket.state];

        // "Leave Alert Sent" badge for remote off-site patients that
        // already received their departure notification (DESIGN.md §3.5
        // amber warning tint).
        const leaveBadge = ticket.state === 'scheduled' && ticket.departure_alert_sent_at
            ? `<span class="inline-flex h-6 items-center gap-1 rounded-full px-2.5 text-xs font-semibold whitespace-nowrap" style="background:#FEF3C7;color:#92400E;">
                   <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                   Leave Alert ${formatTime(ticket.departure_alert_sent_at)}
               </span>`
            : '';
        const statePill = meta
            ? `<span class="inline-flex h-6 shrink-0 items-center gap-1 rounded-full px-2.5 text-[11px] font-semibold whitespace-nowrap" style="background:${meta.bg};color:${meta.fg};">
                   <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="${meta.icon}"/></svg>
                   ${escapeHtml(meta.label)}
               </span>`
            : '';

        return `
            <tr data-ticket-row="${ticket.id}" class="ticket-row align-middle">
                <td class="py-1.5 pr-0 pl-1 w-[100px]">
                    <div class="flex items-center rounded-l-[16px] border border-[var(--border-hairline)] bg-white hover:shadow-card transition px-3.5 h-[72px] whitespace-nowrap" style="border-left: 4px solid ${STATE_COLORS[ticket.state] ?? '#94A3B8'};">
                        <span class="text-xl font-bold tabular-nums text-[var(--ink-900)]">${escapeHtml(ticket.ticket_number)}</span>
                    </div>
                </td>
                <td class="py-1.5 pr-0 w-[250px]">
                    <div class="flex items-center rounded-none border border-[var(--border-hairline)] border-l-0 bg-white hover:shadow-card transition px-3.5 h-[72px]">
                        <span class="flex items-center gap-3 min-w-0">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-[12px] font-bold text-[var(--ink-900)]"
                                  style="background:${meta?.bg ?? '#F4F8F7'};">
                                ${escapeHtml(initials(ticket.patient_name))}
                            </span>
                            <span class="truncate max-w-[14ch] font-medium text-[var(--ink-900)]">${escapeHtml(ticket.patient_name)}</span>
                        </span>
                    </div>
                </td>
                <td class="py-1.5 pr-0 w-[92px]">
                    <div class="flex items-center rounded-none border border-[var(--border-hairline)] border-l-0 bg-white hover:shadow-card transition px-3 h-[72px] tabular-nums text-sm text-[var(--ink-500)] whitespace-nowrap">
                        ${time}
                    </div>
                </td>
                <td class="py-1.5 pr-0">
                    <div class="flex flex-nowrap items-center gap-2 rounded-none border border-[var(--border-hairline)] border-l-0 bg-white hover:shadow-card transition px-3 h-[72px] overflow-hidden">
                        <span class="whitespace-nowrap">${geofence} ${leaveBadge}</span>
                        ${statePill}
                    </div>
                </td>
                <td class="py-1.5 pr-0 w-[96px]">
                    <div class="flex items-center justify-center rounded-none border border-[var(--border-hairline)] border-l-0 bg-white hover:shadow-card transition px-3 h-[72px]">
                        ${ticket.room_number
                            ? `<span class="inline-flex items-center rounded-full bg-[var(--surface-obsidian)] px-2.5 py-0.5 text-[11px] font-semibold text-white whitespace-nowrap">${escapeHtml(ticket.room_number)}</span>`
                            : '<span class="text-xs text-[var(--slate-400)]">—</span>'}
                    </div>
                </td>
                <td class="py-1.5 pr-1">
                    <div class="flex items-center justify-end rounded-r-[16px] border border-[var(--border-hairline)] border-l-0 bg-white hover:shadow-card transition px-3 h-[72px]">
                        <div class="flex flex-nowrap items-center justify-end gap-2">${renderActions(ticket)}</div>
                    </div>
                </td>
            </tr>
        `;
    };

    /**
     * Chip recipe (DESIGN.md §7.8): pastel bg + icon + label.
     */
    const chip = (bg, fg, iconPath, label) => `
        <span class="inline-flex h-6 items-center gap-1 rounded-full px-2.5 text-xs font-semibold whitespace-nowrap" style="background:${bg};color:${fg};">
            <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="${iconPath}"/></svg>
            ${label}
        </span>
    `;

const BUTTON_BASE = 'inline-flex items-center justify-center gap-1.5 rounded-full px-4 py-2 text-xs font-semibold whitespace-nowrap focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-1 transition disabled:opacity-50 disabled:cursor-not-allowed';
const BUTTON_PRIMARY = `${BUTTON_BASE} bg-[var(--ink-900)] text-white hover:bg-[var(--ink-800)]`;
const BUTTON_SOFT = `${BUTTON_BASE} bg-[var(--surface-subtle)] text-[var(--ink-900)] font-medium hover:bg-[#E6F1EE]`;
const BUTTON_ROSE = `${BUTTON_BASE} bg-[#FDECEB] text-[#B91C1C] hover:bg-[#FAD5D3]`;
const SELECT_BASE = 'careq-select rounded-full border border-transparent bg-[var(--surface-subtle)] text-xs font-medium text-[var(--ink-900)] focus:border-[var(--border-strong)] focus:outline-none h-9 px-3.5 cursor-pointer';

function renderActions(ticket) {
    const voidButton = config.userRole === 'admin'
        ? `
            <button data-action="void" data-id="${ticket.id}"
                class="${BUTTON_ROSE} border border-[#F87171]/30">
                Void
            </button>
        `
        : '';

    switch (ticket.state) {
        case 'scheduled':
            return `
                <span class="inline-flex items-center gap-1.5">
                    <select data-distance-for="${ticket.id}" aria-label="Simulated distance from clinic"
                        class="${SELECT_BASE}">
                        <option value="50" class="bg-white">50 m (inside)</option>
                        <option value="300" class="bg-white">300 m (near)</option>
                        <option value="6000" class="bg-white">6 km (far)</option>
                    </select>
                    <button data-action="check-in" data-id="${ticket.id}"
                        class="${BUTTON_SOFT}">
                        Check In
                    </button>
                </span>
                <button data-action="timeout" data-id="${ticket.id}"
                    class="${BUTTON_ROSE}">
                    Mark Timeout
                </button>
                ${voidButton}
            `;
        case 'waiting':
            return `
                <span class="inline-flex items-center gap-1.5">
                    <select data-room-for="${ticket.id}" aria-label="Room"
                        class="${SELECT_BASE}">
                        ${state.rooms.map((room) => {
                            // Rooms already holding a consultation are
                            // disabled until that session finishes
                            // (FSM occupancy guard enforces this too).
                            const occupied = state.tickets.some(
                                (other) => other.id !== ticket.id
                                    && other.state === 'engaged'
                                    && other.room_id === room.id,
                            );

                            return `<option value="${room.id}" class="bg-white" ${occupied ? 'disabled' : ''}>${escapeHtml(room.room_number)}${occupied ? ' — in use' : ''}</option>`;
                        }).join('')}
                    </select>
                    <button data-action="call" data-id="${ticket.id}"
                        class="${BUTTON_PRIMARY}">
                        Call to Room
                    </button>
                </span>
                <button data-action="no-show" data-id="${ticket.id}"
                    class="${BUTTON_ROSE}">
                    Mark No-Show
                </button>
                ${voidButton}
            `;
        case 'engaged':
            return `
                <button data-action="finish" data-id="${ticket.id}"
                    class="${BUTTON_PRIMARY}">
                    Finish Session
                </button>
                ${voidButton}
            `;
        default:
            return `${voidButton}<span class="text-xs text-[var(--slate-400)]">Immutable</span>`;
    }
}

/* ------------------------------------------------------------------ */
/* Charts (DESIGN.md §8 + §15.3)                                       */
/* ------------------------------------------------------------------ */

Chart.defaults.font.family = '"Plus Jakarta Sans", Inter, system-ui, sans-serif';
Chart.defaults.font.size = 12;
Chart.defaults.color = '#475569';
Chart.defaults.borderColor = '#E2ECEB';
Chart.defaults.animation.duration = 300;
Chart.defaults.plugins.legend.display = false;
Chart.defaults.plugins.tooltip.backgroundColor = '#18212D';
Chart.defaults.plugins.tooltip.cornerRadius = 12;
Chart.defaults.plugins.tooltip.padding = 10;

const hourlyLabels = Object.keys(state.analytics.hourly ?? {}).map((hour) => `${String(hour).padStart(2, '0')}:00`);
const hourlyEntries = Object.values(state.analytics.hourly ?? {});
const peakArrivals = Math.max(1, ...hourlyEntries.map((entry) => entry.arrivals ?? 0));

const arrivalsChart = new Chart(document.getElementById('arrivals-chart'), {
    type: 'bar',
    data: {
        labels: hourlyLabels,
        datasets: [{
            label: 'Patient arrivals',
            data: hourlyEntries.map((entry) => entry.arrivals),
            // Normal hours teal, peak hours coral (DESIGN.md §8)
            backgroundColor: hourlyEntries.map((entry) => ((entry.arrivals ?? 0) >= peakArrivals && peakArrivals > 0 ? '#F49D6E' : '#68C7B8')),
            hoverBackgroundColor: hourlyEntries.map((entry) => ((entry.arrivals ?? 0) >= peakArrivals && peakArrivals > 0 ? '#F49D6E' : '#2AB3A6')),
            borderRadius: 12,
            borderSkipped: false,
            maxBarThickness: 34,
        }],
    },
    options: chartOptions(),
});

const compositionChart = new Chart(document.getElementById('composition-chart'), {
    type: 'doughnut',
    data: {
        labels: Object.values(STATE_META).map((meta) => meta.label),
        datasets: [{
            data: Object.keys(STATE_META).map((stateKey) => state.summary[stateKey] ?? 0),
            backgroundColor: Object.values(STATE_COLORS),
            borderWidth: 3,
            borderColor: '#ffffff',
            hoverOffset: 6,
            borderRadius: 8,
            spacing: 2,
        }],
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '74%',
        plugins: { legend: { display: false } },
    },
});

const waitTimeChart = new Chart(document.getElementById('wait-time-chart'), {
    type: 'line',
    data: {
        labels: hourlyLabels,
        datasets: [
            {
                label: 'Mean waiting time (min)',
                data: hourlyEntries.map((entry) => entry.mean_wait),
                borderColor: '#2AB3A6',
                backgroundColor: 'rgba(42, 179, 166, 0.14)',
                fill: true,
                tension: 0.42,
                spanGaps: true,
                pointRadius: 3,
                pointBackgroundColor: '#2AB3A6',
            },
            {
                label: `MOH target (${config.mohTarget} min)`,
                data: hourlyLabels.map(() => config.mohTarget),
                borderColor: '#F49D6E',
                borderDash: [6, 6],
                pointRadius: 0,
            },
        ],
    },
    options: chartOptions({ legend: true }),
});

/* Hero sparkline: white spline on the gradient card (DESIGN.md §7.4) */
const heroSparkline = new Chart(document.getElementById('hero-sparkline'), {
    type: 'line',
    data: {
        labels: hourlyLabels,
        datasets: [{
            data: hourlyEntries.map((entry) => entry.arrivals),
            borderColor: 'rgba(255, 255, 255, 0.95)',
            borderWidth: 2,
            pointRadius: 0,
            tension: 0.42,
            fill: true,
            backgroundColor: 'rgba(255, 255, 255, 0.15)',
        }],
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
            x: { display: false },
            y: { display: false, beginAtZero: true },
        },
        plugins: {
            legend: { display: false },
            tooltip: {
                callbacks: {
                    title: (items) => items[0]?.label ?? '',
                    label: (item) => `${item.raw} arrivals`,
                },
            },
        },
    },
});

/* MOH compliance ring: full doughnut ring, mean wait vs target
   utilisation (DESIGN.md §7.5) — centre text sits exactly in the
   middle of the ring. */
const mohRing = new Chart(document.getElementById('moh-ring'), {
    type: 'doughnut',
    data: {
        labels: ['Mean wait', 'Headroom'],
        datasets: [{
            data: [1, 1],
            backgroundColor: ['#4FD1C5', '#E6F1EE'],
            borderWidth: 0,
            cutout: '74%',
            borderRadius: 8,
        }],
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false }, tooltip: { enabled: false } },
    },
});

function chartOptions({ legend = false } = {}) {
    return {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { intersect: false, mode: 'index' },
        scales: {
            y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#E2ECEB', borderDash: [4, 4] }, border: { display: false } },
            x: { grid: { display: false }, border: { display: false } },
        },
        plugins: {
            legend: { display: legend, labels: { usePointStyle: true, pointStyle: 'circle', boxHeight: 7, padding: 14 } },
            tooltip: { callbacks: { title: (items) => items[0]?.label ?? '' } },
        },
    };
}

function updateCharts() {
    const entries = Object.values(state.analytics.hourly ?? {});

    arrivalsChart.data.datasets[0].data = entries.map((entry) => entry.arrivals);
    arrivalsChart.data.datasets[0].backgroundColor = entries.map((entry) => ((entry.arrivals ?? 0) >= peakArrivals && peakArrivals > 0 ? '#F49D6E' : '#68C7B8'));
    arrivalsChart.update();

    compositionChart.data.datasets[0].data = Object.keys(STATE_META).map((stateKey) => state.summary[stateKey] ?? 0);
    compositionChart.update();

    waitTimeChart.data.datasets[0].data = entries.map((entry) => entry.mean_wait);
    waitTimeChart.update();

    heroSparkline.data.datasets[0].data = entries.map((entry) => entry.arrivals);
    heroSparkline.update();

    updateMohRing();
}

/* MOH ring reflects mean wait as a share of the target (honest with
   existing analytics data — no fabricated compliance metric). */
function updateMohRing() {
    const meanWait = state.analytics.mean_wait_minutes;
    const center = document.getElementById('moh-center');
    const ratio = meanWait !== null ? Math.min(meanWait / config.mohTarget, 1) : 0;

    mohRing.data.datasets[0].data = [ratio, 1 - ratio];
    mohRing.update();

    if (center) {
        center.textContent = meanWait !== null ? meanWait : '—';
    }

    const stateEl = document.getElementById('moh-state');
    const captions = {
        none: ['No data yet', '#F1F5F9', '#475569'],
        good: ['Good', '#E3F8F2', '#0F766E'],
        watch: ['Watch', '#FEF3C7', '#92400E'],
        act: ['Action needed', '#FDECEB', '#B91C1C'],
    };
    const [label, bg, fg] = meanWait === null
        ? captions.none
        : (meanWait <= config.mohTarget * 0.5 ? captions.good : (meanWait <= config.mohTarget ? captions.watch : captions.act));

    if (stateEl) {
        stateEl.textContent = label;
        stateEl.style.background = bg;
        stateEl.style.color = fg;
    }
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
    'check-in': 'waiting',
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
        openWalkInModal();
        return;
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
 * app. Staff opens an accessible modal (never window.prompt — it
 * blocks the UI thread and carries no dialog semantics); the system
 * issues a ticket from the SAME atomic sequence as online draws and
 * checks it in immediately — physical presence is attested by staff
 * (audit-logged), never by faked GPS flags.
 */
const WALKIN_MODAL_IDS = ['walkin-cancel', 'walkin-submit', 'walkin-name', 'walkin-phone'];

function openWalkInModal() {
    const modal = document.getElementById('walkin-modal');

    if (!modal) {
        return;
    }

    document.getElementById('walkin-error')?.classList.add('hidden');
    document.getElementById('walkin-form')?.reset();
    modal.classList.remove('hidden');
    document.getElementById('walkin-name')?.focus();
}

function closeWalkInModal() {
    document.getElementById('walkin-modal')?.classList.add('hidden');
}

async function submitWalkIn() {
    const name = document.getElementById('walkin-name')?.value?.trim() ?? '';
    const phone = document.getElementById('walkin-phone')?.value?.trim() ?? '';
    const errorEl = document.getElementById('walkin-error');
    const submit = document.getElementById('walkin-submit');

    if (name === '') {
        if (errorEl) {
            errorEl.textContent = 'Please enter the patient\u2019s full name before registering.';
            errorEl.classList.remove('hidden');
        }

        document.getElementById('walkin-name')?.focus();

        return;
    }

    if (submit) {
        submit.disabled = true;
    }

    try {
        const response = await postJson(ACTION_ENDPOINTS['walk-in'].url(), {
            patient_name: name,
            patient_phone: phone || null,
        });

        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            if (errorEl) {
                errorEl.textContent = payload.message ?? `Request failed (${response.status})`;
                errorEl.classList.remove('hidden');
            }

            return;
        }

        toast(payload.message ?? 'Walk-in registered');
        closeWalkInModal();
        await refresh();
    } catch (error) {
        if (errorEl) {
            errorEl.textContent = 'Network error — is the server running?';
            errorEl.classList.remove('hidden');
        }
    } finally {
        if (submit) {
            submit.disabled = false;
        }
    }
}

function bindWalkInModal() {
    const modal = document.getElementById('walkin-modal');

    if (!modal || modal.dataset.bound) {
        return;
    }

    modal.dataset.bound = 'true';

    modal.querySelector('#walkin-cancel')?.addEventListener('click', closeWalkInModal);
    document.getElementById('walkin-backdrop')?.addEventListener('click', closeWalkInModal);
    document.getElementById('walkin-form')?.addEventListener('submit', (event) => {
        event.preventDefault();
        submitWalkIn();
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
            closeWalkInModal();
        }

        // Basic focus trap: keep Tab inside the dialog while open.
        if (event.key === 'Tab' && !modal.classList.contains('hidden')) {
            const focusables = WALKIN_MODAL_IDS
                .map((id) => document.getElementById(id))
                .filter((el) => el && !el.disabled);

            if (focusables.length === 0) {
                return;
            }

            const first = focusables[0];
            const last = focusables[focusables.length - 1];

            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }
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

        // Optimistic update: move the row Off-Site → On-Site Ready
        // immediately; the refresh + safety re-sync reconcile after.
        applyLocalTransition('check-in', id);
        await refresh();
        setTimeout(() => refresh(), 1500);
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
bindWalkInModal();
touchLastUpdated();

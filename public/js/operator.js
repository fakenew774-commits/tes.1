const CSRF = document.querySelector('meta[name="csrf-token"]').content;
const ROLE = document.body.dataset.role;
const CAN_CONTROL = ROLE === 'operator' || ROLE === 'supervisor';
const CAN_RESET = ROLE === 'teknisi' || ROLE === 'supervisor';
const SVG_NS = 'http://www.w3.org/2000/svg';

const LEVEL = {
    aman: { title: 'Aman', sub: 'Semua beban berjalan normal.', cls: 'bg-emerald-700' },
    waspada: { title: 'Waspada', sub: 'Beban mulai naik. Pantau penggunaan.', cls: 'bg-amber-600' },
    puncak: { title: 'Beban Puncak', sub: 'Beban P3 akan dimatikan otomatis.', cls: 'bg-orange-700' },
    kritis: { title: 'Kritis', sub: 'Beban P2 ikut dikurangi. Periksa penggunaan.', cls: 'bg-rose-700' },
    stale: { title: 'Data meter terlambat', sub: 'Nilai di bawah adalah pembacaan terakhir, bukan kondisi saat ini.', cls: 'bg-amber-800' },
    unavailable: { title: 'Data belum tersedia', sub: 'Belum ada pembacaan meter yang dapat digunakan.', cls: 'bg-slate-700' },
};

const PRIORITY = {
    1: { label: 'P1 • Wajib menyala', cls: 'bg-sky-100 text-sky-900' },
    2: { label: 'P2 • Penting', cls: 'bg-amber-100 text-amber-900' },
    3: { label: 'P3 • Boleh ditunda', cls: 'bg-slate-200 text-slate-800' },
};

const COMMAND_STATUS = {
    pending: 'Perintah menunggu dikirim ke perangkat.',
    sent: 'Perintah terkirim; menunggu konfirmasi perangkat.',
    confirmed: 'Perangkat mengonfirmasi perintah terakhir.',
    failed: 'Perintah gagal: ',
    timed_out: 'Konfirmasi terlambat. Kondisi fisik belum diketahui; periksa perangkat.',
};

const ICONS = {
    power: '<path stroke-linecap="round" stroke-linejoin="round" d="M12 2v10m6.36-6.36a9 9 0 1 1-12.72 0"/>',
    cancel: '<circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="m9 9 6 6m0-6-6 6"/>',
};

const $ = id => document.getElementById(id);
let apiConnected = false;
let lastStatus = null;
let lastStatusAt = null;
let refreshTimer = null;
let historyTimer = null;
const submittingCommands = new Set();

const esc = value => String(value ?? '').replace(/[&<>"']/g, character => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;',
}[character]));

function icon(name) {
    return `<svg data-icon="${name}" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-4 w-4 shrink-0">${ICONS[name]}</svg>`;
}

function toast(message, success = true) {
    const element = $('toast');
    element.textContent = message;
    element.className = `fixed bottom-4 left-1/2 z-50 -translate-x-1/2 px-4 py-3 rounded-xl text-sm font-semibold shadow-lg text-white ${success ? 'bg-emerald-800' : 'bg-rose-800'}`;
    clearTimeout(toast.timer);
    toast.timer = setTimeout(() => element.classList.add('hidden'), 4000);
}

async function requestJson(url, options = {}) {
    const response = await fetch(url, {
        ...options,
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { Accept: 'application/json', ...(options.headers || {}) },
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        const error = new Error(data.message || `Permintaan gagal (HTTP ${response.status}).`);
        error.status = response.status;
        throw error;
    }

    return data;
}

function formatNumber(value, digits = 0) {
    return value !== null && value !== undefined && value !== '' && Number.isFinite(Number(value))
        ? Number(value).toLocaleString('id-ID', {
            minimumFractionDigits: digits,
            maximumFractionDigits: digits,
        })
        : '--';
}

function formatTime(value) {
    if (!value) return null;
    const date = new Date(value);
    return Number.isNaN(date.getTime())
        ? null
        : date.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
}

function setApiStatus(connected, message) {
    apiConnected = connected;
    $('conn').textContent = message;
    $('conn').className = connected ? 'text-emerald-100' : 'text-rose-100';
}

function renderTelemetry(s) {
    const telemetry = s.telemetry || { status: 'unavailable' };
    const age = Number.isFinite(Number(telemetry.age_seconds))
        ? Math.max(0, Math.floor(Number(telemetry.age_seconds)))
        : null;
    const received = formatTime(telemetry.last_received_at);
    const meterHealth = $('meter-health');

    if (telemetry.status === 'live') {
        meterHealth.textContent = `Meter: data terbaru${age === null ? '' : ` • ${age} dtk lalu`}`;
        meterHealth.className = 'text-emerald-100';
    } else if (telemetry.status === 'stale') {
        meterHealth.textContent = `Meter: terlambat${age === null ? '' : ` • ${age} dtk lalu`}${received ? ` • terakhir ${received}` : ''}`;
        meterHealth.className = 'text-amber-200';
    } else {
        meterHealth.textContent = 'Meter: belum ada data';
        meterHealth.className = 'text-amber-200';
    }
}

function renderHero(s) {
    const telemetryStatus = s.telemetry?.status || 'unavailable';
    const key = telemetryStatus === 'live' && LEVEL[s.level] ? s.level : telemetryStatus;
    const level = LEVEL[key] || LEVEL.unavailable;
    const hero = $('hero');
    hero.className = `rounded-3xl p-5 md:p-6 text-white shadow-lg ${level.cls}`;
    $('hero-title').textContent = level.title;
    $('hero-sub').textContent = level.sub;
    $('hero-percent').textContent = s.percent === null || s.percent === undefined
        ? '--%'
        : `${formatNumber(s.percent)}%`;

    const progress = $('hero-progress');
    const percent = telemetryStatus === 'live' ? Math.min(100, Math.max(0, Number(s.percent) || 0)) : 0;
    progress.setAttribute('aria-valuenow', String(percent));
    progress.setAttribute('aria-valuetext', telemetryStatus === 'live' ? `${percent}% dari batas kontrak` : level.title);
    $('hero-bar').style.width = `${percent}%`;

    const updatedAt = formatTime(s.telemetry?.last_received_at);
    $('hero-updated').textContent = updatedAt
        ? `Pembacaan meter terakhir ${updatedAt}${telemetryStatus === 'stale' ? ' • data tidak realtime' : ''}`
        : 'Menunggu pembacaan meter';

    $('kpi-power').textContent = formatNumber(s.power_w);
    $('kpi-contract').textContent = s.contract_w
        ? `dari batas ${formatNumber(s.contract_w)} W${telemetryStatus === 'stale' ? ' • pembacaan terakhir' : ''}`
        : 'Batas daya belum tersedia';
    $('kpi-voltage').textContent = formatNumber(s.voltage, 1);
    $('kpi-energy').textContent = formatNumber(s.energy_kwh, 2);
    $('kpi-cost').textContent = s.cost === null || s.cost === undefined
        ? '--'
        : `Rp ${formatNumber(s.cost)}`;
    $('updated').textContent = s.updated ? `Status aplikasi diperbarui ${formatTime(s.updated) || s.updated}` : '';
    renderTelemetry(s);
}

function renderProtection(s) {
    const box = $('protection');
    if (s.protection !== 'latched') {
        box.classList.add('hidden');
        return;
    }

    box.classList.remove('hidden');
    $('reset-btn').classList.toggle('hidden', !CAN_RESET);
    const resetEligibility = s.protection_reset || {
        eligible: false,
        reason: 'Status kesiapan reset belum dapat diverifikasi.',
    };
    $('reset-btn').disabled = !apiConnected || !resetEligibility.eligible;
    $('reset-btn').classList.toggle('opacity-50', $('reset-btn').disabled);
    $('protection-note').textContent = !CAN_RESET
        ? 'Hubungi teknisi untuk memeriksa instalasi dan mereset proteksi.'
        : !apiConnected
            ? 'Layanan status tidak tersambung. Kesiapan reset belum dapat diverifikasi.'
            : resetEligibility.reason;
}

function renderTechnicianPanel(s) {
    if (ROLE !== 'teknisi') return;

    const protection = s.protection === 'latched'
        ? 'Proteksi terkunci'
        : s.protection === 'normal'
            ? 'Proteksi tidak terkunci'
            : 'Status proteksi tidak dapat diverifikasi';
    const telemetry = s.telemetry?.status === 'live'
        ? 'Telemetri terbaru'
        : s.telemetry?.status === 'stale'
            ? 'Telemetri terlambat'
            : 'Telemetri belum tersedia';
    const voltage = formatNumber(s.voltage, 1);
    const application = apiConnected
        ? 'Aplikasi tersambung'
        : 'Status aplikasi terputus; nilai proteksi terakhir mungkin sudah usang';
    $('technician-health').textContent = `${application} • ${protection} • ${telemetry} • Tegangan: ${voltage} V`;

    const list = $('technician-events');
    const events = s.protection_events || [];
    if (!events.length) {
        list.innerHTML = '<li class="py-2 text-sky-900">Belum ada riwayat proteksi tercatat.</li>';
        return;
    }

    list.innerHTML = events.map(event => `
        <li class="py-3">
            <p class="font-semibold text-sky-950">${esc(event.event_type)} • ${esc(formatTime(event.created_at) || 'Waktu tidak tersedia')}</p>
            <p class="mt-1 text-sky-900">${esc(event.message)}</p>
            <p class="mt-1 text-xs text-sky-800">${event.reset_at
                ? `Direset ${esc(formatTime(event.reset_at) || 'waktu tidak tersedia')}${event.reset_by ? ` oleh ${esc(event.reset_by)}` : ''}`
                : 'Belum direset'}</p>
        </li>`).join('');
}

function renderCountdowns(s) {
    const box = $('countdowns');
    if (!s.countdowns?.length) {
        box.classList.add('hidden');
        box.replaceChildren();
        return;
    }

    box.classList.remove('hidden');
    box.innerHTML = s.countdowns.map(countdown => `
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-orange-50 border border-orange-300 rounded-2xl p-4">
            <div class="min-w-0">
                <p class="font-bold text-orange-950 text-sm">${esc(countdown.device)} dijadwalkan mati</p>
                <p class="text-sm text-orange-900">Dalam <span class="font-mono font-bold">${formatNumber(countdown.seconds)}</span> detik</p>
            </div>
            ${CAN_CONTROL ? `<button type="button" data-cancel="${esc(countdown.id)}" ${apiConnected ? '' : 'disabled'} class="inline-flex min-h-11 items-center justify-center gap-2 px-4 py-2 rounded-full bg-orange-700 hover:bg-orange-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-orange-700 text-white text-sm font-bold disabled:opacity-50">${icon('cancel')}<span>Batalkan jadwal</span></button>` : ''}
        </div>`).join('');
}

function commandDescription(command) {
    if (!command?.status) return '';
    const message = COMMAND_STATUS[command.status] || `Status perintah: ${command.status}.`;
    return command.status === 'failed' && command.failure_reason
        ? message + esc(command.failure_reason)
        : message;
}

function renderDevices(s) {
    const container = $('devices');
    if (!s.devices?.length) {
        container.innerHTML = '<p class="rounded-xl border border-slate-200 bg-white p-4 text-sm text-slate-600">Belum ada perangkat terdaftar.</p>';
        return;
    }

    container.innerHTML = s.devices.map(device => {
        const priority = PRIORITY[device.priority] || {
            label: `P${esc(device.priority)} • Prioritas khusus`,
            cls: 'bg-slate-200 text-slate-800',
        };
        const typeLabel = device.display_type.replaceAll('_', ' ');
        const command = device.command;
        const waiting = ['pending', 'sent', 'timed_out'].includes(command?.status);
        const stateConfirmed = device.state_confirmed === true && device.is_on !== null;
        const staleBlocked = s.telemetry?.status !== 'live';
        const canSend = action => CAN_CONTROL
            && apiConnected
            && !waiting
            && !staleBlocked
            && !(action === 'on' && s.protection === 'latched')
            && !(action === 'off' && device.priority === 1 && ROLE !== 'supervisor');
        const lastConfirmedAt = formatTime(device.state_confirmed_at);
        const stateLabel = stateConfirmed
            ? `Terakhir terkonfirmasi ${device.is_on ? 'menyala' : 'mati'}${lastConfirmedAt ? ` • ${lastConfirmedAt}` : ''}`
            : 'Status fisik belum diketahui (belum ada ACK valid)';
        const stateTone = stateConfirmed && device.is_on ? 'text-emerald-800' : 'text-slate-700';
        let disabledReason = '';

        if (waiting) disabledReason = command.status === 'timed_out'
            ? 'Periksa kondisi fisik perangkat sebelum mengirim perintah baru.'
            : 'Tunggu konfirmasi perangkat sebelum mengirim perintah baru.';
        else if (staleBlocked) disabledReason = 'Kendali dinonaktifkan sampai data meter terbaru tersedia.';
        else if (!stateConfirmed) {
            const reasons = ['Nilai awal bukan konfirmasi relay. Pilih tindakan yang diinginkan secara eksplisit.'];
            if (s.protection === 'latched') reasons.push('Perintah menyalakan dikunci oleh proteksi.');
            if (device.priority === 1 && ROLE !== 'supervisor') reasons.push('Hanya supervisor yang dapat mematikan beban P1.');
            disabledReason = reasons.join(' ');
        } else if (s.protection === 'latched' && !device.is_on) disabledReason = 'Proteksi terkunci; beban tidak dapat dinyalakan.';
        else if (device.priority === 1 && device.is_on && ROLE !== 'supervisor') disabledReason = 'Hanya supervisor yang dapat mematikan beban P1.';

        const commandInfo = commandDescription(command);
        const commandClass = command?.status === 'failed' || command?.status === 'timed_out'
            ? 'text-rose-800 bg-rose-50 border-rose-200'
            : command?.status === 'pending' || command?.status === 'sent'
                ? 'text-amber-900 bg-amber-50 border-amber-200'
                : 'text-slate-600 bg-slate-50 border-slate-200';
        const actionButton = (action, label, style) => `
            <button type="button" data-toggle="${esc(device.id)}" data-action="${action}" data-name="${esc(device.name)}" data-priority="${esc(device.priority)}" ${canSend(action) ? '' : 'disabled'} aria-label="${label} ${esc(device.name)}, ${priority.label}" class="inline-flex min-h-11 w-full sm:w-auto items-center justify-center gap-2 px-5 py-2.5 rounded-full text-sm font-bold text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 ${style} disabled:opacity-50 disabled:cursor-not-allowed">${icon('power')}<span>${label}</span></button>`;
        const controls = !CAN_CONTROL ? '' : stateConfirmed
            ? actionButton(
                device.is_on ? 'off' : 'on',
                device.is_on ? 'Matikan' : 'Nyalakan',
                device.is_on
                    ? 'bg-rose-700 hover:bg-rose-800 focus-visible:outline-rose-700'
                    : 'bg-emerald-700 hover:bg-emerald-800 focus-visible:outline-emerald-700'
            )
            : `<div class="flex w-full gap-2 sm:w-auto">${actionButton('on', 'Nyalakan', 'bg-emerald-700 hover:bg-emerald-800 focus-visible:outline-emerald-700')}${actionButton('off', 'Matikan', 'bg-rose-700 hover:bg-rose-800 focus-visible:outline-rose-700')}</div>`;

        return `
        <article class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 flex flex-col gap-4">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <h3 class="font-bold text-slate-900 break-words">${esc(device.name)}</h3>
                    <p class="text-sm text-slate-600 capitalize">${esc(typeLabel)}</p>
                </div>
                <span class="text-xs font-bold px-2.5 py-1.5 rounded-full shrink-0 ${priority.cls}">${priority.label}</span>
            </div>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <span class="inline-flex items-center gap-2 text-sm font-semibold ${stateTone}">
                    <span aria-hidden="true" class="w-2.5 h-2.5 rounded-full ${stateConfirmed && device.is_on ? 'bg-emerald-600' : 'bg-slate-500'}"></span>
                    ${stateLabel}
                </span>
                ${controls}
            </div>
            ${commandInfo ? `<p class="rounded-xl border px-3 py-2 text-sm ${commandClass}">${commandInfo}</p>` : ''}
            ${disabledReason ? `<p class="text-xs text-slate-600">${esc(disabledReason)}</p>` : ''}
        </article>`;
    }).join('');
}

function renderAlerts(s) {
    const list = $('alerts');
    if (!s.alerts?.length) {
        const message = s.telemetry?.status === 'live'
            ? 'Belum ada peringatan tercatat.'
            : 'Peringatan belum dapat dipastikan sebelum data meter tersedia.';
        list.innerHTML = `<li class="py-3 text-sm text-slate-600">${message}</li>`;
        return;
    }

    list.innerHTML = s.alerts.map(alert => {
        const severity = {
            danger: { label: 'Bahaya', cls: 'bg-rose-700' },
            warning: { label: 'Waspada', cls: 'bg-amber-700' },
            info: { label: 'Info', cls: 'bg-sky-800' },
        }[alert.level] || { label: 'Info', cls: 'bg-slate-700' };

        return `
            <li class="py-3 flex items-start gap-3">
                <span class="mt-0.5 shrink-0 rounded px-2 py-1 text-[11px] font-bold text-white ${severity.cls}">${severity.label}</span>
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-slate-900">${esc(alert.category)} <time class="text-xs font-normal text-slate-600">${esc(alert.time)}</time></p>
                    <p class="text-sm text-slate-700 break-words">${esc(alert.message)}</p>
                </div>
            </li>`;
    }).join('');
}

function svgElement(name, attributes = {}, text = null) {
    const element = document.createElementNS(SVG_NS, name);
    Object.entries(attributes).forEach(([key, value]) => element.setAttribute(key, value));
    if (text !== null) element.textContent = text;
    return element;
}

function renderChart(history) {
    const points = history.points || [];
    const svg = $('power-chart');
    const empty = $('chart-empty');
    const wrap = $('chart-wrap');
    $('trend-updated').textContent = history.updated
        ? `Diperbarui ${formatTime(history.updated) || history.updated}`
        : '';

    if (!points.length) {
        svg.replaceChildren();
        wrap.classList.add('hidden');
        empty.textContent = 'Belum ada pembacaan dalam 15 menit terakhir.';
        empty.classList.remove('hidden');
        return;
    }

    empty.classList.add('hidden');
    wrap.classList.remove('hidden');
    svg.replaceChildren();
    svg.append(
        svgElement('title', {}, 'Tren daya 15 menit terakhir'),
        svgElement('desc', {}, 'Grafik rata-rata daya per menit beserta ambang waspada, mitigasi P3, dan mitigasi P2.')
    );

    const width = 800;
    const height = 260;
    const left = 64;
    const right = 18;
    const top = 18;
    const bottom = 38;
    const plotWidth = width - left - right;
    const plotHeight = height - top - bottom;
    const thresholds = history.thresholds || {};
    const values = points.map(point => Number(point.power_w) || 0);
    const maxValue = Math.max(1, ...values, ...Object.values(thresholds).map(value => Number(value) || 0));
    const maxY = Math.ceil(maxValue * 1.15 / 100) * 100 || 100;
    const x = index => points.length === 1 ? left + plotWidth / 2 : left + index / (points.length - 1) * plotWidth;
    const y = value => top + plotHeight - Math.max(0, Number(value) || 0) / maxY * plotHeight;

    for (let tick = 0; tick <= 4; tick++) {
        const value = maxY * tick / 4;
        const position = y(value);
        svg.append(
            svgElement('line', { x1: left, y1: position, x2: width - right, y2: position, stroke: '#e2e8f0', 'stroke-width': 1 }),
            svgElement('text', { x: left - 10, y: position + 4, 'text-anchor': 'end', fill: '#475569', 'font-size': 12 }, formatNumber(value))
        );
    }

    [
        ['warn_w', '#b45309'],
        ['shed_p3_w', '#c2410c'],
        ['shed_p2_w', '#be123c'],
    ].forEach(([key, color]) => {
        if (Number.isFinite(Number(thresholds[key]))) {
            const position = y(thresholds[key]);
            svg.append(svgElement('line', {
                x1: left,
                y1: position,
                x2: width - right,
                y2: position,
                stroke: color,
                'stroke-width': 2,
                'stroke-dasharray': '7 6',
            }));
        }
    });

    const path = points.map((point, index) =>
        `${index === 0 ? 'M' : 'L'} ${x(index).toFixed(1)} ${y(point.power_w).toFixed(1)}`
    ).join(' ');
    svg.append(svgElement('path', {
        d: path,
        fill: 'none',
        stroke: '#047857',
        'stroke-width': 3,
        'stroke-linecap': 'round',
        'stroke-linejoin': 'round',
    }));

    const lastIndex = points.length - 1;
    svg.append(svgElement('circle', {
        cx: x(lastIndex),
        cy: y(points[lastIndex].power_w),
        r: 5,
        fill: '#047857',
        stroke: '#ffffff',
        'stroke-width': 2,
    }));

    [0, Math.floor(lastIndex / 2), lastIndex].filter((value, index, list) => list.indexOf(value) === index).forEach(index => {
        svg.append(svgElement('text', {
            x: x(index),
            y: height - 10,
            'text-anchor': index === 0 ? 'start' : index === lastIndex ? 'end' : 'middle',
            fill: '#475569',
            'font-size': 12,
        }, formatTime(points[index].at) || ''));
    });

    svg.setAttribute('aria-label', `Tren daya 15 menit terakhir. Pembacaan terakhir ${formatNumber(points[lastIndex].power_w)} watt.`);
}

function renderStatus(s) {
    renderHero(s);
    renderProtection(s);
    renderTechnicianPanel(s);
    renderCountdowns(s);
    renderDevices(s);
    renderAlerts(s);
}

function renderApiFailure(error) {
    setApiStatus(false, error.status
        ? `API gagal (HTTP ${error.status}); mencoba kembali...`
        : 'API tidak terjangkau; mencoba kembali...');

    if (!lastStatus) {
        const unavailable = {
            level: 'unavailable',
            telemetry: { status: 'unavailable' },
            contract_w: null,
            devices: [],
            countdowns: [],
            alerts: [],
        };
        renderStatus(unavailable);
        $('hero-title').textContent = 'Status belum dapat dimuat';
        $('hero-sub').textContent = 'Layanan status tidak merespons. Jangan menganggap kondisi aman.';
        $('meter-health').textContent = 'Meter: status tidak dapat diverifikasi';
        $('updated').textContent = 'Status aplikasi belum berhasil dimuat.';
        $('devices').innerHTML = '<p class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900">Data perangkat tidak dapat dimuat karena layanan status sedang bermasalah.</p>';
        $('alerts').innerHTML = '<li class="py-3 text-sm text-rose-900">Peringatan tidak dapat dimuat. Jangan menganggap kondisi aman.</li>';
        return;
    }

    const lastReceivedAt = Date.parse(lastStatus.telemetry?.last_received_at || '');
    const lastSuccessAge = Number.isFinite(lastReceivedAt)
        ? Math.max(0, Math.floor((Date.now() - lastReceivedAt) / 1000))
        : lastStatusAt
            ? Math.floor((Date.now() - lastStatusAt) / 1000)
            : null;
    const stale = {
        ...lastStatus,
        level: 'stale',
        telemetry: {
            ...lastStatus.telemetry,
            status: 'stale',
            age_seconds: lastSuccessAge,
        },
    };
    renderStatus(stale);
    $('hero-title').textContent = 'Data tidak diperbarui';
    $('hero-sub').textContent = 'API status gagal merespons; nilai yang tampil hanya pembacaan terakhir.';
    $('meter-health').textContent = 'Meter: kondisi saat ini belum dapat diverifikasi';
    $('meter-health').className = 'text-amber-200';
    $('updated').textContent = lastStatusAt
        ? `Pembaruan aplikasi terputus • data terakhir diterima ${lastSuccessAge} detik lalu`
        : 'Pembaruan aplikasi terputus.';
}

async function refresh() {
    try {
        const status = await requestJson('/operator/status');
        setApiStatus(true, 'Aplikasi tersambung');
        lastStatusAt = Date.now();
        lastStatus = status;
        renderStatus(status);
    } catch (error) {
        renderApiFailure(error);
    } finally {
        clearTimeout(refreshTimer);
        refreshTimer = setTimeout(refresh, 2000);
    }
}

async function loadHistory() {
    try {
        const history = await requestJson('/operator/history');
        renderChart(history);
    } catch {
        $('chart-wrap').classList.add('hidden');
        $('chart-empty').textContent = 'Tren daya belum dapat dimuat.';
        $('chart-empty').classList.remove('hidden');
        $('trend-updated').textContent = '';
    } finally {
        clearTimeout(historyTimer);
        historyTimer = setTimeout(loadHistory, 30000);
    }
}

async function sendAction(button, action) {
    const deviceId = button.dataset.toggle;
    if (submittingCommands.has(deviceId)) return;

    submittingCommands.add(deviceId);
    button.disabled = true;
    button.textContent = 'Mengirim...';

    try {
        const response = await requestJson(`/operator/devices/${deviceId}/command`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': CSRF,
            },
            body: JSON.stringify({ action }),
        });
        toast(response.message);
        await refresh();
    } catch (error) {
        toast(error.message, false);
        await refresh();
    } finally {
        submittingCommands.delete(deviceId);
    }
}

function openProtectionResetDialog() {
    const dialog = $('reset-dialog');
    if (!dialog || dialog.open) return;

    $('inspection-confirmed').checked = false;
    $('reset-dialog-error').textContent = '';
    dialog.showModal();
    $('inspection-confirmed').focus();
}

async function confirmProtectionReset() {
    const checkbox = $('inspection-confirmed');
    const dialog = $('reset-dialog');
    const confirmButton = $('confirm-reset');
    if (!checkbox.checked) {
        $('reset-dialog-error').textContent = 'Centang konfirmasi setelah pemeriksaan fisik selesai.';
        checkbox.focus();
        return;
    }

    confirmButton.disabled = true;
    try {
        const response = await requestJson('/operator/protection/reset', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': CSRF,
            },
            body: JSON.stringify({ inspection_confirmed: true }),
        });
        dialog.close();
        toast(response.message);
        await refresh();
    } catch (error) {
        dialog.close();
        toast(error.message, false);
        await refresh();
    } finally {
        confirmButton.disabled = false;
    }
}

document.addEventListener('click', async event => {
    if (!(event.target instanceof Element)) return;

    const toggle = event.target.closest('[data-toggle]');
    const cancel = event.target.closest('[data-cancel]');
    const reset = event.target.closest('#reset-btn');
    const confirmReset = event.target.closest('#confirm-reset');
    const cancelReset = event.target.closest('#cancel-reset');

    try {
        if (toggle && !toggle.disabled) {
            const action = toggle.dataset.action;
            if (action === 'off' && Number(toggle.dataset.priority) === 1
                && !confirm(`Beban wajib ${toggle.dataset.name} (P1) akan dimatikan. Lanjutkan?`)) return;
            await sendAction(toggle, action);
        } else if (cancel && !cancel.disabled) {
            const response = await requestJson(`/operator/mitigation/${cancel.dataset.cancel}/cancel`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF },
            });
            toast(response.message);
            await refresh();
        } else if (reset && !reset.disabled) {
            openProtectionResetDialog();
        } else if (confirmReset && !confirmReset.disabled) {
            await confirmProtectionReset();
        } else if (cancelReset) {
            $('reset-dialog').close();
        }
    } catch (error) {
        toast(error.message, false);
    }
});

refresh();
loadHistory();

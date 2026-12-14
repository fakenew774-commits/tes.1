const CSRF = document.querySelector('meta[name="csrf-token"]').content;
const ROLE = document.body.dataset.role;
const CAN_CONTROL = ROLE === 'operator' || ROLE === 'supervisor';
const CAN_RESET = ROLE === 'teknisi' || ROLE === 'supervisor';

const LEVEL = {
    aman:    { title: 'Aman',         sub: 'Semua beban berjalan normal.',                                  cls: 'bg-emerald-600' },
    waspada: { title: 'Waspada',      sub: 'Beban mulai naik. Pantau penggunaan.',                          cls: 'bg-amber-500' },
    puncak:  { title: 'Beban Puncak', sub: 'Beban P3 akan dimatikan otomatis untuk menjaga instalasi.',     cls: 'bg-orange-600' },
    kritis:  { title: 'Kritis',       sub: 'Beban P2 ikut dikurangi. Periksa penggunaan segera.',           cls: 'bg-rose-600' },
};

const PRIORITY = {
    1: { label: 'P1 • Wajib menyala', cls: 'bg-sky-100 text-sky-800' },
    2: { label: 'P2 • Penting',       cls: 'bg-amber-100 text-amber-800' },
    3: { label: 'P3 • Boleh ditunda', cls: 'bg-slate-200 text-slate-700' },
};

const $ = id => document.getElementById(id);
let hasSuccessfulRefresh = false;
const esc = s => String(s ?? '').replace(/[&<>"']/g, c =>
    ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

function toast(msg, ok = true) {
    const t = $('toast');
    t.textContent = msg;
    t.className = `fixed bottom-4 left-1/2 -translate-x-1/2 px-4 py-2.5 rounded-full text-sm font-semibold shadow-lg text-white ${ok ? 'bg-emerald-700' : 'bg-rose-700'}`;
    clearTimeout(toast.timer);
    toast.timer = setTimeout(() => t.classList.add('hidden'), 3500);
}

async function post(url, body = {}) {
    const res = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': CSRF,
        },
        body: JSON.stringify(body),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.message || 'Permintaan gagal.');
    return data;
}

function renderHero(s) {
    const telemetry = s.telemetry || { status: 'unavailable' };
    const L = telemetry.status === 'stale'
        ? { title: 'Data Kedaluwarsa', sub: `Tidak ada pembaruan meter selama ${telemetry.age_seconds} detik. Kondisi saat ini tidak dapat dipastikan.`, cls: 'bg-slate-600' }
        : telemetry.status === 'unavailable'
            ? { title: 'Data Belum Tersedia', sub: 'Menunggu pembacaan meter. Kondisi beban belum dapat dipastikan.', cls: 'bg-slate-600' }
            : LEVEL[s.level] || LEVEL.aman;
    $('hero').className = `rounded-3xl p-5 md:p-6 text-white shadow-lg ${L.cls}`;
    $('hero-title').textContent = L.title;
    $('hero-sub').textContent = L.sub;
    $('hero-percent').textContent = s.percent === null ? '--' : `${s.percent}%`;
    $('hero-bar').style.width = `${Math.min(s.percent || 0, 100)}%`;
    $('hero-bar').setAttribute('aria-valuenow', s.percent === null ? '0' : String(Math.max(0, Math.min(s.percent, 100))));
    $('hero-bar').setAttribute('aria-valuetext', s.percent === null ? 'Data belum tersedia' : `${s.percent}% dari batas daya kontrak`);
    $('kpi-power').textContent = s.power_w ?? '--';
    $('kpi-contract').textContent = `dari batas ${s.contract_w} W`;
    $('kpi-voltage').textContent = s.voltage === null ? '--' : Number(s.voltage).toFixed(1);
    $('kpi-energy').textContent = s.energy_kwh === null ? '--' : Number(s.energy_kwh).toFixed(2);
    $('kpi-cost').textContent = s.cost === null ? '--' : 'Rp ' + Number(s.cost).toLocaleString('id-ID');
    $('updated').textContent = telemetry.recorded_at
        ? `Pembacaan meter ${telemetry.age_seconds} detik lalu`
        : 'Belum ada pembacaan meter';
}

function updateHTMLPreservingFocus(element, html) {
    if (element.innerHTML === html) return;

    const activeElement = element.contains(document.activeElement) ? document.activeElement : null;
    const focusAttribute = activeElement?.hasAttribute('data-toggle')
        ? 'data-toggle'
        : activeElement?.hasAttribute('data-cancel')
            ? 'data-cancel'
            : null;
    const focusValue = focusAttribute ? activeElement.getAttribute(focusAttribute) : null;

    element.innerHTML = html;

    if (focusValue === null) return;
    const replacement = Array.from(element.querySelectorAll(`[${focusAttribute}]`))
        .find(item => item.getAttribute(focusAttribute) === focusValue);

    if (!replacement) return;
    const focusTarget = replacement.disabled
        ? replacement.closest('[data-focus-card]') || replacement
        : replacement;
    focusTarget.focus({ preventScroll: true });
}

function renderProtection(s) {
    const box = $('protection');
    if (s.protection !== 'latched') {
        box.classList.add('hidden');
        return;
    }
    box.classList.remove('hidden');
    $('reset-btn').classList.toggle('hidden', !CAN_RESET);
    $('protection-note').textContent = CAN_RESET
        ? 'Periksa instalasi, pastikan tegangan sudah normal, lalu tekan Reset.'
        : 'Hubungi teknisi untuk memeriksa instalasi dan mereset proteksi.';
}

function renderCountdowns(s) {
    const box = $('countdowns');
    box.setAttribute('aria-busy', 'false');
    if (!s.countdowns.length) {
        box.classList.add('hidden');
        updateHTMLPreservingFocus(box, '');
        return;
    }
    box.classList.remove('hidden');
    updateHTMLPreservingFocus(box, s.countdowns.map(c => `
        <div data-focus-card tabindex="-1" class="flex items-center justify-between gap-3 bg-orange-50 border border-orange-300 rounded-2xl p-3">
            <div class="min-w-0">
                <p class="font-bold text-orange-900 text-sm truncate">${esc(c.device)} akan dimatikan</p>
                <p class="text-xs text-orange-700">dalam <span class="font-mono font-bold">${c.seconds}</span> detik</p>
            </div>
            ${CAN_CONTROL ? `<button type="button" data-cancel="${c.id}" aria-label="Batalkan pemutusan ${esc(c.device)}" class="shrink-0 px-3 py-2 rounded-full bg-orange-600 hover:bg-orange-700 text-white text-xs font-bold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-orange-800">Batalkan</button>` : ''}
        </div>`).join(''));
}

function renderDevices(s) {
    const container = $('devices');
    container.setAttribute('aria-busy', 'false');
    updateHTMLPreservingFocus(container, s.devices.map(d => {
        const p = PRIORITY[d.priority] || PRIORITY[3];
        const blocked = s.protection === 'latched' && !d.is_on;
        const commandPending = d.command && ['pending', 'sent', 'timed_out'].includes(d.command.status);
        const disabled = !CAN_CONTROL || blocked || commandPending;
        const commandStatusLabels = {
            pending: 'Perintah menunggu dikirim',
            sent: 'Perintah terkirim, menunggu konfirmasi perangkat',
            confirmed: 'Perangkat mengonfirmasi perintah',
            failed: 'Perangkat menolak perintah; status perangkat tidak berubah',
            timed_out: 'ACK terlambat; kondisi fisik belum diketahui. Periksa perangkat sebelum mengirim ulang',
        };
        const commandStatusLabel = commandStatusLabels[d.command?.status] || '';
        const commandStatus = commandStatusLabel
            ? `${commandStatusLabel}${d.command?.failure_reason ? `: ${d.command.failure_reason}` : ''}`
            : '';
        const commandStatusClass = ['failed', 'timed_out'].includes(d.command?.status)
            ? 'text-rose-700'
            : d.command?.status === 'confirmed'
                ? 'text-emerald-700'
                : 'text-amber-700';
        return `
        <div data-focus-card tabindex="-1" role="listitem" class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-col gap-3">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <p class="font-bold text-slate-800 truncate">${esc(d.name)}</p>
                    <p class="text-xs text-slate-500 capitalize">${esc(d.type.replace('_', ' '))}</p>
                </div>
                <span class="text-[11px] font-bold px-2 py-1 rounded-full shrink-0 ${p.cls}">${p.label}</span>
            </div>
            <div class="flex items-center justify-between gap-2">
                <span class="inline-flex items-center gap-2 text-sm font-semibold text-amber-800">
                    <span class="w-2.5 h-2.5 rounded-full ${d.is_on ? 'bg-emerald-500' : 'bg-slate-300'}"></span>
                    Tercatat ${d.is_on ? 'menyala' : 'mati'}
                </span>
                <button type="button" data-toggle="${d.id}" data-on="${d.is_on}" data-priority="${d.priority}" ${disabled ? 'disabled' : ''}
                    aria-label="${d.is_on ? 'Matikan' : 'Nyalakan'} ${esc(d.name)}" ${commandStatus ? `aria-describedby="command-status-${d.id}"` : ''}
                    class="px-4 py-2 rounded-full text-sm font-bold text-white ${d.is_on ? 'bg-rose-600 hover:bg-rose-700' : 'bg-emerald-600 hover:bg-emerald-700'} disabled:opacity-40 disabled:cursor-not-allowed focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-800">
                    ${d.is_on ? 'Matikan' : 'Nyalakan'}
                </button>
            </div>
            ${commandStatus ? `<p id="command-status-${d.id}" role="status" class="text-xs ${commandStatusClass}">${esc(commandStatus)}</p>` : ''}
        </div>`;
    }).join(''));
}

function renderAlerts(s) {
    const container = $('alerts');
    container.setAttribute('aria-busy', 'false');
    updateHTMLPreservingFocus(container, s.alerts.length
        ? s.alerts.map(a => `
            <li class="py-2.5 flex gap-3">
                <span class="w-2 h-2 mt-1.5 rounded-full shrink-0 ${a.level === 'danger' ? 'bg-rose-500' : a.level === 'warning' ? 'bg-amber-500' : 'bg-sky-500'}"></span>
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-slate-800">${esc(a.category)} <span class="text-xs font-normal text-slate-400 ml-1">${esc(a.time)}</span></p>
                    <p class="text-sm text-slate-600">${esc(a.message)}</p>
                </div>
            </li>`).join('')
        : '<li class="py-3 text-sm text-slate-400">Belum ada peringatan tercatat.</li>');
}

async function refresh() {
    try {
        const res = await fetch('/operator/status', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error('status ' + res.status);
        const s = await res.json();
        renderHero(s);
        renderProtection(s);
        renderCountdowns(s);
        renderDevices(s);
        renderAlerts(s);
        hasSuccessfulRefresh = true;
        const telemetryStatus = s.telemetry?.status;
        $('conn').textContent = telemetryStatus === 'live'
            ? 'Server terhubung • data meter terbaru'
            : telemetryStatus === 'stale'
                ? 'Server terhubung • data meter kedaluwarsa'
                : 'Server terhubung • menunggu data meter';
        $('conn').className = telemetryStatus === 'live'
            ? 'text-emerald-200 text-xs'
            : 'text-amber-200 text-xs';
    } catch (e) {
        ['devices', 'alerts', 'countdowns'].forEach(id => $(id).setAttribute('aria-busy', 'false'));
        if (!hasSuccessfulRefresh) {
            $('hero').className = 'rounded-3xl p-5 md:p-6 text-white shadow-lg bg-slate-600';
            $('hero-title').textContent = 'Server Tidak Terjangkau';
            $('hero-sub').textContent = 'Tidak dapat memuat status meter. Coba lagi sebentar.';
            $('devices').textContent = 'Status perangkat tidak dapat dimuat.';
            $('alerts').textContent = 'Peringatan tidak dapat dimuat.';
            $('updated').textContent = 'Belum berhasil menerima data dari server';
        } else {
            $('hero').className = 'rounded-3xl p-5 md:p-6 text-white shadow-lg bg-slate-600';
            $('hero-title').textContent = 'Koneksi Terputus';
            $('hero-sub').textContent = 'Data yang tampil adalah pembacaan terakhir, bukan kondisi saat ini.';
            $('updated').textContent = 'Data belum diperbarui karena koneksi server terputus';
        }
        $('conn').textContent = 'Koneksi terputus, mencoba lagi...';
        $('conn').className = 'text-rose-200 text-xs';
    }
}

document.addEventListener('click', async e => {
    const toggle = e.target.closest('[data-toggle]');
    const cancel = e.target.closest('[data-cancel]');
    const reset = e.target.closest('#reset-btn');
    try {
        if (toggle) {
            const isOn = toggle.dataset.on === 'true';
            if (isOn && Number(toggle.dataset.priority) === 1
                && !confirm('Beban wajib (P1) ini akan dimatikan. Lanjutkan?')) return;
            const data = await post(`/operator/devices/${toggle.dataset.toggle}/command`, { action: isOn ? 'off' : 'on' });
            toast(data.message);
            refresh();
        }
        if (cancel) {
            const data = await post(`/operator/mitigation/${cancel.dataset.cancel}/cancel`);
            toast(data.message);
            refresh();
        }
        if (reset) {
            const data = await post('/operator/protection/reset');
            toast(data.message);
            refresh();
        }
    } catch (err) {
        toast(err.message, false);
    }
});

refresh();
setInterval(refresh, 2000);

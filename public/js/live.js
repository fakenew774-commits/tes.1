const DEVICE = 'meter01';
const POLL_MS = 2500;

// Nonaktifkan simulasi acak bawaan dashboard.js
function updateTelemetry() { /* data sekarang berasal dari MySQL */ }

function modeFromVoltage(v) {
    if (v > 235) return 'overvoltage';
    if (v < 190) return 'anomaly';
    return 'normal';
}

function renderLive(d) {
    state.voltage = Number(d.voltage);
    state.current = Number(d.current);
    state.powerW = Math.round(Number(d.power));
    state.energyKwh = Number(d.energy_kwh);
    state.pf = state.current > 0
        ? +(state.powerW / (state.voltage * state.current)).toFixed(2)
        : 0;

    document.getElementById('last-updated').textContent = d.recorded_at.substring(11, 19);

    // Satu fasa (PZEM-004T): kartu R/S/T tidak punya data nyata
    ['r', 's', 't'].forEach(p => {
        document.getElementById(`phase-${p}-voltage`).textContent = '—';
        document.getElementById(`phase-${p}-current`).textContent = '—';
        document.getElementById(`phase-${p}-power`).textContent = '—';
        document.getElementById(`phase-${p}-status`).textContent = 'TUNGGAL';
    });

    document.getElementById('val-voltage').innerHTML =
        `${state.voltage.toFixed(1)} <span class="text-sm font-sans font-semibold text-slate-500">V</span>`;
    document.getElementById('val-current').innerHTML =
        `${state.current.toFixed(2)} <span class="text-sm font-sans font-semibold text-slate-500">A</span>`;
    document.getElementById('val-power').innerHTML =
        `${state.powerW} <span class="text-sm font-sans font-semibold text-slate-500">W</span>`;
    document.getElementById('val-power-kw').textContent = `${(state.powerW / 1000).toFixed(2)} kW`;
    document.getElementById('val-energy').innerHTML =
        `${state.energyKwh.toFixed(2)} <span class="text-sm font-sans font-semibold text-slate-500">kWh</span>`;
    document.getElementById('val-pf').textContent = state.pf.toFixed(2);
    document.getElementById('val-freq').textContent = '—';

    const cost = state.energyKwh * TARIFF_PER_KWH;
    document.getElementById('val-cost').textContent = formatRupiah(cost);
    document.getElementById('val-cost-formula').textContent =
        `${state.energyKwh.toFixed(2)} kWh × Rp 1.444,70 = ${formatRupiah(cost)}`;

    // setMode hanya dipanggil saat mode berubah, agar log & alarm tidak berulang
    const newMode = modeFromVoltage(state.voltage);
    if (newMode !== state.mode) setMode(newMode);
}

function setStatus(online, msg = '') {
    const label = document.getElementById('data-source-label');
    label.innerHTML = online
        ? `<span class="w-2 h-2 rounded-full bg-emerald-400"></span> LIVE • Data dari MySQL`
        : `<span class="w-2 h-2 rounded-full bg-red-500"></span> ${msg}`;
}

async function pollLatest() {
    try {
        const res = await fetch(`/api/readings/latest?device=${DEVICE}`, { cache: 'no-store' });
        const d = await res.json();
        if (!d) return setStatus(false, 'Belum ada data di MySQL');
        renderLive(d);
        setStatus(true);
    } catch (e) {
        setStatus(false, 'Server tidak dapat dihubungi');
    }
}

async function pollHistory() {
    try {
        const res = await fetch(`/api/readings/history?device=${DEVICE}&limit=${MAX_HISTORY}`, { cache: 'no-store' });
        const rows = await res.json();
        state.history = rows.map(r => ({
            time: r.recorded_at.substring(11, 19),
            powerW: Math.round(Number(r.power)),
            voltage: Number(r.voltage),
        }));
        drawRealtimeChart();
    } catch (e) {
        console.warn('Gagal mengambil riwayat:', e);
    }
}

window.addEventListener('load', () => {
    pollLatest();
    pollHistory();
    setInterval(pollLatest, POLL_MS);
    setInterval(pollHistory, POLL_MS);
});

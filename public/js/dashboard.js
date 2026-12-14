        // ==========================================
        // 1. KONFIGURASI & STATE SISTEM
        // ==========================================
        const TARIFF_PER_KWH = 1444.70;
        const MAX_HISTORY = 18;

        const state = {
            mode: 'normal',       // 'normal' | 'warning' | 'overvoltage' | 'anomaly'
            streaming: true,
            soundOn: true,
            alarmLooping: false,
            alarmMutedByUser: false,
            phases: {
                R: { voltage: 220.5, current: 2.35, powerW: 508, frequency: 50.0, pf: 0.98 },
                S: { voltage: 219.8, current: 2.30, powerW: 490, frequency: 50.0, pf: 0.97 },
                T: { voltage: 221.0, current: 2.40, powerW: 520, frequency: 50.0, pf: 0.98 }
            },
            voltage: 220.4,
            current: 7.05,
            powerW: 1518,
            energyKwh: 12.50,
            frequency: 50.0,
            pf: 0.98,
            logs: [],
            history: [],           // { time, powerW, voltage }
            lastEnergyUpdateAt: Date.now()
        };

        let alarmLoopInterval = null;

        // Inisialisasi data awal grafik (10 titik terakhir)
        (function seedInitialHistory() {
            const now = Date.now();
            for (let i = 9; i >= 0; i--) {
                const t = new Date(now - i * 2500);
                const v = +(state.voltage + (Math.random() - 0.5) * 1.4).toFixed(1);
                const p = Math.round(state.powerW + (Math.random() - 0.5) * 60);
                state.history.push({
                    time: formatTime(t),
                    powerW: p,
                    voltage: v
                });
            }
        })();

        // ==========================================
        // 2. WEB AUDIO API (BEEP SYNTHESIZER)
        // ==========================================
        let audioCtx = null;

        function playWebBeep(type = 'info') {
            if (!state.soundOn) return;
            try {
                if (!audioCtx) {
                    const AudioContext = window.AudioContext || window.webkitAudioContext;
                    audioCtx = new AudioContext();
                }
                if (audioCtx.state === 'suspended') {
                    audioCtx.resume();
                }

                const now = audioCtx.currentTime;
                const osc = audioCtx.createOscillator();
                const gain = audioCtx.createGain();
                osc.connect(gain);
                gain.connect(audioCtx.destination);

                if (type === 'anomaly') {
                    // Dua nada sirine tegas untuk Anomali / Trip (<190V)
                    osc.type = 'sawtooth';
                    osc.frequency.setValueAtTime(880, now);
                    osc.frequency.setValueAtTime(600, now + 0.16);
                    osc.frequency.setValueAtTime(880, now + 0.32);
                    gain.gain.setValueAtTime(0.13, now);
                    gain.gain.exponentialRampToValueAtTime(0.001, now + 0.5);
                    osc.start(now);
                    osc.stop(now + 0.5);
                } else if (type === 'warning' || type === 'overvoltage') {
                    // Beep ganda peringatan
                    osc.type = 'triangle';
                    osc.frequency.setValueAtTime(660, now);
                    osc.frequency.setValueAtTime(780, now + 0.14);
                    gain.gain.setValueAtTime(0.11, now);
                    gain.gain.exponentialRampToValueAtTime(0.001, now + 0.32);
                    osc.start(now);
                    osc.stop(now + 0.32);
                } else {
                    // Nada chime lembut untuk uji peringatan
                    osc.type = 'sine';
                    osc.frequency.setValueAtTime(587.33, now);
                    osc.frequency.setValueAtTime(880, now + 0.1);
                    gain.gain.setValueAtTime(0.08, now);
                    gain.gain.exponentialRampToValueAtTime(0.001, now + 0.26);
                    osc.start(now);
                    osc.stop(now + 0.26);
                }
            } catch (err) {
                console.warn('Audio belum diizinkan browser:', err);
            }
        }

        function toggleSound() {
            state.soundOn = !state.soundOn;
            const iconWrap = document.getElementById('sound-icon-wrap');
            const label = document.getElementById('label-sound');

            if (state.soundOn) {
                iconWrap.className = 'text-emerald-600';
                iconWrap.innerHTML = `<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5L6 9H2v6h4l5 4V5zM15.54 8.46a5 5 0 010 7.07M19.07 4.93a10 10 0 010 14.14"/></svg>`;
                label.textContent = 'Alarm Web: ON';
                if (state.alarmLooping && !state.alarmMutedByUser) {
                    startLoopingAlarm(state.mode);
                } else {
                    playWebBeep('info');
                }
                showToast('Alarm Suara Aktif', 'Bunyi peringatan otomatis di browser telah diaktifkan.', 'success');
            } else {
                iconWrap.className = 'text-slate-400';
                iconWrap.innerHTML = `<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5L6 9H2v6h4l5 4V5zM23 9l-6 6M17 9l6 6"/></svg>`;
                label.textContent = 'Alarm Web: OFF';
                stopAudioLoopOnly();
                showToast('Alarm Suara Dimatikan', 'Bunyi alarm dihentikan; peringatan visual & getaran tetap mengikuti aturan.', 'info');
            }
        }

        function stopAudioLoopOnly() {
            if (alarmLoopInterval) {
                clearInterval(alarmLoopInterval);
                alarmLoopInterval = null;
            }
            if (typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function') {
                try { navigator.vibrate(0); } catch (_) {}
            }
        }

        function triggerDeviceVibration(pattern = [250, 120, 250]) {
            if (typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function') {
                try {
                    navigator.vibrate(pattern);
                } catch (_) {
                    // Diabaikan jika browser/perangkat tidak mengizinkan getar otomatis
                }
            }
        }

        function startLoopingAlarm(modeType = 'anomaly') {
            stopAudioLoopOnly();
            state.alarmLooping = true;
            state.alarmMutedByUser = false;

            const stopBtn = document.getElementById('btn-stop-loop');
            if (stopBtn) {
                stopBtn.classList.remove('hidden');
                stopBtn.classList.add('inline-flex');
            }

            const pulseAlert = () => {
                if (!state.alarmLooping || state.alarmMutedByUser) return;
                if (state.soundOn) {
                    playWebBeep(modeType);
                }
                triggerDeviceVibration(modeType === 'anomaly' ? [300, 120, 300, 120, 300] : [220, 140, 220]);
            };

            pulseAlert();
            const intervalMs = modeType === 'anomaly' ? 1400 : 1800;
            alarmLoopInterval = setInterval(pulseAlert, intervalMs);
        }

        function stopLoopingAlarm(closeModal = false) {
            state.alarmLooping = false;
            state.alarmMutedByUser = true;
            stopAudioLoopOnly();

            const stopBtn = document.getElementById('btn-stop-loop');
            if (stopBtn) {
                stopBtn.classList.add('hidden');
                stopBtn.classList.remove('inline-flex');
            }

            if (closeModal) {
                hideVoltageCenterModal();
            }

            showToast('Alarm Looping Dihentikan', 'Bunyi alarm berulang dan getaran perangkat telah dimatikan.', 'info');
        }

        function openVoltageCenterModal(modeType) {
            const modal = document.getElementById('voltage-center-modal');
            const card = document.getElementById('center-modal-card');
            const header = document.getElementById('center-modal-header');
            const badge = document.getElementById('center-modal-badge');
            const title = document.getElementById('center-modal-title');
            const desc = document.getElementById('center-modal-desc');
            const valV = document.getElementById('modal-val-voltage');

            if (!modal || !card || !header) return;

            if (modeType === 'overvoltage') {
                card.className = 'modal-pop w-full max-w-md rounded-2xl bg-white border-2 border-orange-500 shadow-2xl overflow-hidden';
                header.className = 'px-5 py-4 bg-orange-600 text-white flex items-center justify-between gap-3';
                badge.className = 'text-[10px] font-mono font-bold uppercase tracking-widest text-orange-100';
                badge.textContent = 'SIMULASI OVERVOLTAGE (>235V) • ALARM LOOPING';
                title.textContent = 'Simulasi Peringatan Overvoltage';
                desc.textContent = `Nilai simulasi ${state.voltage.toFixed(1)} V melewati batas demo 235 V. Ini bukan pembacaan perangkat atau peringatan keselamatan aktual.`;
                valV.className = 'text-base font-bold font-mono text-orange-600 mt-0.5';
            } else {
                card.className = 'modal-pop w-full max-w-md rounded-2xl bg-white border-2 border-rose-600 shadow-2xl overflow-hidden';
                header.className = 'px-5 py-4 bg-rose-600 text-white flex items-center justify-between gap-3';
                badge.className = 'text-[10px] font-mono font-bold uppercase tracking-widest text-rose-100';
                badge.textContent = 'SIMULASI ANOMALI (<190V) • ALARM LOOPING';
                title.textContent = 'Simulasi Anomali Tegangan / Trip';
                desc.textContent = `Nilai simulasi ${state.voltage.toFixed(1)} V berada di bawah batas demo 190 V. Ini bukan pembacaan perangkat atau peringatan keselamatan aktual.`;
                valV.className = 'text-base font-bold font-mono text-rose-600 mt-0.5';
            }

            syncModalReadings();
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function hideVoltageCenterModal() {
            const modal = document.getElementById('voltage-center-modal');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        function syncModalReadings() {
            const valV = document.getElementById('modal-val-voltage');
            const valI = document.getElementById('modal-val-current');
            const valP = document.getElementById('modal-val-power');
            if (valV) valV.textContent = `${state.voltage.toFixed(1)} V`;
            if (valI) valI.textContent = `${state.current.toFixed(2)} A`;
            if (valP) valP.textContent = `${state.powerW} W`;
        }

        function recoverToNormal() {
            stopLoopingAlarm(true);
            setMode('normal');
        }

        // ==========================================
        // 3. GRAFIK HTML5 <CANVAS> 2D NATIVE
        // ==========================================
        function drawRealtimeChart() {
            const canvas = document.getElementById('realtimeCanvas');
            const wrapper = document.getElementById('chart-wrapper');
            if (!canvas || !wrapper) return;

            const dpr = window.devicePixelRatio || 1;
            const rect = wrapper.getBoundingClientRect();
            const width = Math.max(300, rect.width);
            const height = Math.max(220, rect.height);

            if (canvas.width !== Math.round(width * dpr) || canvas.height !== Math.round(height * dpr)) {
                canvas.width = Math.round(width * dpr);
                canvas.height = Math.round(height * dpr);
            }

            const ctx = canvas.getContext('2d');
            ctx.save();
            ctx.scale(dpr, dpr);
            ctx.clearRect(0, 0, width, height);

            // Padding & tipografi canvas adaptif sesuai lebar layar (HP vs Desktop)
            const isCompact = width < 480;
            const isWide = width >= 960;
            const pad = {
                top: isCompact ? 16 : 20,
                right: isCompact ? 40 : (isWide ? 56 : 48),
                bottom: isCompact ? 28 : 32,
                left: isCompact ? 44 : (isWide ? 60 : 52)
            };
            const plotW = Math.max(60, width - pad.left - pad.right);
            const plotH = Math.max(80, height - pad.top - pad.bottom);

            const data = state.history;
            if (data.length === 0) {
                ctx.restore();
                return;
            }

            // Skala dinamis Daya (W) & skala tetap Tegangan (V: 170V - 255V)
            const maxPowerData = Math.max(...data.map(d => d.powerW), 800);
            const maxPower = Math.ceil(maxPowerData / 200) * 200 + 200;
            const minPower = 0;

            const minVolt = 170;
            const maxVolt = 255;

            // Warna garis Daya menyesuaikan status
            let powerColor = '#059669';
            let powerFillTop = 'rgba(5, 150, 105, 0.24)';
            if (state.mode === 'warning') {
                powerColor = '#d97706';
                powerFillTop = 'rgba(217, 119, 6, 0.22)';
            } else if (state.mode === 'overvoltage') {
                powerColor = '#ea580c';
                powerFillTop = 'rgba(234, 88, 12, 0.22)';
            } else if (state.mode === 'anomaly') {
                powerColor = '#e11d48';
                powerFillTop = 'rgba(225, 29, 72, 0.22)';
            }

            // 1. Grid Horizontal & Label Sumbu Y Kiri (Watt) + Kanan (Volt)
            const gridRows = 4;
            const axisFontSize = isCompact ? 9.5 : (isWide ? 11.5 : 11);
            ctx.font = `${axisFontSize}px "JetBrains Mono", monospace`;
            ctx.textBaseline = 'middle';

            for (let i = 0; i <= gridRows; i++) {
                const ratio = i / gridRows;
                const y = pad.top + plotH - ratio * plotH;

                // Garis grid horizontal
                ctx.beginPath();
                ctx.strokeStyle = i === 0 ? '#475569' : '#1e293b';
                ctx.lineWidth = 1;
                ctx.moveTo(pad.left, y);
                ctx.lineTo(pad.left + plotW, y);
                ctx.stroke();

                // Label Kiri: Daya (W)
                const wattVal = Math.round(minPower + ratio * (maxPower - minPower));
                ctx.fillStyle = powerColor;
                ctx.textAlign = 'right';
                ctx.fillText(isCompact ? `${wattVal}` : `${wattVal}W`, pad.left - 6, y);

                // Label Kanan: Tegangan (V)
                const voltVal = Math.round(minVolt + ratio * (maxVolt - minVolt));
                ctx.fillStyle = '#e2e8f0';
                ctx.textAlign = 'left';
                ctx.fillText(isCompact ? `${voltVal}` : `${voltVal}V`, pad.left + plotW + 6, y);
            }

            // Hitung koordinat X dan Y tiap titik
            const stepX = data.length > 1 ? plotW / (data.length - 1) : plotW;
            const powerPoints = data.map((d, idx) => {
                const x = pad.left + idx * stepX;
                const normP = (d.powerW - minPower) / (maxPower - minPower);
                const y = pad.top + plotH - normP * plotH;
                return { x, y, val: d.powerW, time: d.time };
            });

            const voltPoints = data.map((d, idx) => {
                const x = pad.left + idx * stepX;
                const clampedV = Math.max(minVolt, Math.min(maxVolt, d.voltage));
                const normV = (clampedV - minVolt) / (maxVolt - minVolt);
                const y = pad.top + plotH - normV * plotH;
                return { x, y, val: d.voltage };
            });

            // 2. Label Sumbu X (Waktu)
            ctx.fillStyle = '#64748b';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'top';
            const labelStep = Math.max(1, Math.floor(data.length / (isCompact ? 3 : 5)));
            powerPoints.forEach((pt, idx) => {
                if (idx % labelStep === 0 || idx === powerPoints.length - 1) {
                    ctx.fillText(pt.time, pt.x, pad.top + plotH + 9);
                }
            });

            // 3. Area Gradasi Bawah Kurva Daya Aktif
            if (powerPoints.length > 1) {
                const grad = ctx.createLinearGradient(0, pad.top, 0, pad.top + plotH);
                grad.addColorStop(0, powerFillTop);
                grad.addColorStop(1, 'rgba(255, 255, 255, 0.0)');

                ctx.beginPath();
                ctx.moveTo(powerPoints[0].x, pad.top + plotH);
                powerPoints.forEach(pt => ctx.lineTo(pt.x, pt.y));
                ctx.lineTo(powerPoints[powerPoints.length - 1].x, pad.top + plotH);
                ctx.closePath();
                ctx.fillStyle = grad;
                ctx.fill();
            }

            // 4. Garis Tren Daya Aktif (W)
            ctx.beginPath();
            ctx.strokeStyle = powerColor;
            ctx.lineWidth = 2.5;
            ctx.lineJoin = 'round';
            powerPoints.forEach((pt, idx) => {
                if (idx === 0) ctx.moveTo(pt.x, pt.y);
                else ctx.lineTo(pt.x, pt.y);
            });
            ctx.stroke();

            // 5. Garis Tren Tegangan (V) - Navy Putus-putus
            ctx.save();
            ctx.beginPath();
            ctx.setLineDash([5, 4]);
            ctx.strokeStyle = '#e2e8f0';
            ctx.lineWidth = 2;
            voltPoints.forEach((pt, idx) => {
                if (idx === 0) ctx.moveTo(pt.x, pt.y);
                else ctx.lineTo(pt.x, pt.y);
            });
            ctx.stroke();
            ctx.restore();

            // 6. Titik Marker & Nilai Terakhir
            powerPoints.forEach((pt, idx) => {
                ctx.beginPath();
                ctx.arc(pt.x, pt.y, idx === powerPoints.length - 1 ? 4.5 : 2.8, 0, Math.PI * 2);
                ctx.fillStyle = powerColor;
                ctx.fill();
                if (idx === powerPoints.length - 1) {
                    ctx.strokeStyle = '#ffffff';
                    ctx.lineWidth = 1.5;
                    ctx.stroke();
                }
            });

            voltPoints.forEach((pt, idx) => {
                ctx.beginPath();
                ctx.arc(pt.x, pt.y, idx === voltPoints.length - 1 ? 4 : 2.3, 0, Math.PI * 2);
                ctx.fillStyle = '#e2e8f0';
                ctx.fill();
            });

            ctx.restore();
        }

        // ==========================================
        // 4. UTILITAS FORMAT, TOAST & LOG KEJADIAN
        // ==========================================
        function formatTime(date) {
            return date.toTimeString().split(' ')[0];
        }

        function formatRupiah(num) {
            return 'Rp ' + Math.round(num).toLocaleString('id-ID');
        }

        function showToast(title, message, type = 'info') {
            const container = document.getElementById('toast-container');
            const toast = document.createElement('div');

            let cardStyle = 'border-slate-200 bg-white text-slate-800';
            let dotColor = 'bg-sky-500';

            if (type === 'success') {
                cardStyle = 'border-emerald-200 bg-white text-slate-800';
                dotColor = 'bg-emerald-500';
            } else if (type === 'warning') {
                cardStyle = 'border-amber-300 bg-amber-50 text-amber-950';
                dotColor = 'bg-amber-500';
            } else if (type === 'danger') {
                cardStyle = 'border-rose-300 bg-rose-50 text-rose-950';
                dotColor = 'bg-rose-600';
            }

            toast.className = `pointer-events-auto flex items-start gap-3 p-3.5 rounded-xl border shadow-lg transition-all duration-300 transform translate-y-2 opacity-0 ${cardStyle}`;
            toast.innerHTML = `
                <span class="w-2.5 h-2.5 rounded-full ${dotColor} mt-1.5 shrink-0"></span>
                <div class="flex-1 text-xs">
                    <p class="font-bold text-sm">${title}</p>
                    <p class="mt-0.5 opacity-90 leading-relaxed">${message}</p>
                </div>
            `;

            container.appendChild(toast);
            requestAnimationFrame(() => toast.classList.remove('translate-y-2', 'opacity-0'));

            setTimeout(() => {
                toast.classList.add('opacity-0', 'translate-y-2');
                setTimeout(() => toast.remove(), 300);
            }, 4000);
        }

        function addLog(level, message, params) {
            state.logs.unshift({
                time: formatTime(new Date()),
                level,
                message,
                params
            });
            renderLogs();
        }

        function renderLogs() {
            const list = document.getElementById('log-list');
            const countEl = document.getElementById('log-count');
            countEl.textContent = `${state.logs.length} catatan`;

            if (state.logs.length === 0) {
                list.innerHTML = `<div class="p-4 text-center text-xs text-slate-400">Belum ada catatan kejadian.</div>`;
                return;
            }

            list.innerHTML = state.logs.map(item => {
                let badgeClass = 'bg-emerald-50 text-emerald-700 border-emerald-200';
                if (item.level === 'BEBAN TINGGI') badgeClass = 'bg-amber-50 text-amber-800 border-amber-200';
                if (item.level === 'OVERVOLTAGE') badgeClass = 'bg-orange-50 text-orange-800 border-orange-200';
                if (item.level === 'ANOMALI') badgeClass = 'bg-rose-50 text-rose-800 border-rose-200';
                if (item.level === 'UJI ALERT') badgeClass = 'bg-sky-50 text-sky-800 border-sky-200';

                return `
                    <div class="px-4 py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-1.5 hover:bg-slate-800/60 text-xs">
                        <div class="flex items-center gap-2.5 flex-wrap">
                            <span class="font-mono text-slate-400">${item.time}</span>
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold border ${badgeClass}">${item.level}</span>
                            <span class="font-medium text-slate-700">${item.message}</span>
                        </div>
                        <span class="font-mono text-[11px] text-slate-500 shrink-0">${item.params}</span>
                    </div>
                `;
            }).join('');
        }

        function clearLogs() {
            state.logs = [];
            addLog('NORMAL', 'Riwayat log dibersihkan operator; dashboard simulasi tetap aktif.', `${state.voltage.toFixed(1)}V rata-rata • ${state.powerW}W total`);
        }

        function testWebAlert() {
            const params = `${state.voltage.toFixed(1)}V • ${state.current.toFixed(2)}A • ${state.powerW}W`;
            playWebBeep('info');
            addLog('UJI ALERT', 'Pengujian peringatan visual & alarm audio web berhasil dijalankan.', params);
            showToast('Uji Peringatan Web Berhasil', `Notifikasi dashboard & alarm audio aktif (${params}).`, 'info');
        }

        // ==========================================
        // 5. KONTROL MODE SIMULASI & RESET ENERGI
        // ==========================================
        function resetEnergySession() {
            state.energyKwh = 0.00;
            state.lastEnergyUpdateAt = Date.now();
            updateTelemetry(true, false);
            addLog('NORMAL', 'Akumulasi energi sesi Aula Pascasarjana di-reset ke 0.00 kWh.', '0.00 kWh • Rp 0');
            showToast('Sesi Energi Direset', 'Energi dimulai kembali dari 0.00 kWh dengan tarif tetap Rp 1.444,70/kWh.', 'success');
        }

        function applyPanelTone(mode) {
            ['card-voltage', 'card-current', 'card-power', 'card-energy', 'phase-card-r', 'phase-card-s', 'phase-card-t', 'chart-panel', 'status-panel'].forEach(id => {
                const el = document.getElementById(id);
                if (el) el.dataset.tone = mode;
            });
        }

        function setMode(mode) {
            state.mode = mode;
            applyPanelTone(mode);

            if (mode !== 'overvoltage' && mode !== 'anomaly') {
                state.alarmLooping = false;
                state.alarmMutedByUser = false;
                stopAudioLoopOnly();
                hideVoltageCenterModal();
                const stopBtn = document.getElementById('btn-stop-loop');
                if (stopBtn) {
                    stopBtn.classList.add('hidden');
                    stopBtn.classList.remove('inline-flex');
                }
            }

            const buttons = {
                normal: document.getElementById('btn-normal'),
                warning: document.getElementById('btn-warning'),
                overvoltage: document.getElementById('btn-overvoltage'),
                anomaly: document.getElementById('btn-anomaly')
            };

            buttons.normal.className = 'px-3.5 py-1.5 rounded-full text-xs font-semibold text-slate-300 hover:bg-white/10 hover:text-white transition-colors';
            buttons.warning.className = 'px-3.5 py-1.5 rounded-full text-xs font-semibold text-slate-300 hover:bg-white/10 hover:text-white transition-colors';
            buttons.overvoltage.className = 'px-3.5 py-1.5 rounded-full text-xs font-semibold text-slate-300 hover:bg-white/10 hover:text-white transition-colors';
            buttons.anomaly.className = 'px-3.5 py-1.5 rounded-full text-xs font-semibold text-slate-300 hover:bg-white/10 hover:text-white transition-colors';

            const box = document.getElementById('status-alert-box');
            const iconWrap = document.getElementById('status-alert-icon');
            const title = document.getElementById('status-alert-title');
            const desc = document.getElementById('status-alert-desc');
            const tag = document.getElementById('status-alert-tag');

            updateTelemetry(true);
            const params = `${state.voltage.toFixed(1)}V • ${state.current.toFixed(2)}A • ${state.powerW}W`;

            if (mode === 'normal') {
                buttons.normal.className = 'px-3.5 py-1.5 rounded-full text-xs font-semibold bg-emerald-600 text-white shadow-2xs transition-colors';
                box.className = 'p-4 rounded-xl border border-emerald-200 bg-emerald-50/80 text-emerald-900 flex items-start sm:items-center justify-between gap-3 transition-all';
                iconWrap.className = 'w-9 h-9 rounded-lg bg-emerald-600 text-white flex items-center justify-center shrink-0';
                iconWrap.innerHTML = `<svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>`;
                title.className = 'text-sm font-bold text-emerald-900';
                title.textContent = 'Simulasi Normal — Belum terhubung ke perangkat IoT';
                desc.className = 'text-xs text-emerald-700 mt-0.5';
                desc.textContent = 'Nilai R/S/T pada dashboard berasal dari simulasi lokal untuk demonstrasi.';
                tag.className = 'text-[11px] font-mono font-bold px-2.5 py-1 rounded-md bg-emerald-600 text-white shrink-0';
                tag.textContent = 'NORMAL';

                addLog('NORMAL', 'Skenario simulasi normal dipilih.', params);
                showToast('Simulasi Normal', 'Data demo kembali ke skenario normal.', 'success');

            } else if (mode === 'warning') {
                buttons.warning.className = 'px-3.5 py-1.5 rounded-full text-xs font-semibold bg-amber-500 text-white shadow-2xs transition-colors';
                box.className = 'p-4 rounded-xl border border-amber-300 bg-amber-50 text-amber-950 flex items-start sm:items-center justify-between gap-3 transition-all';
                iconWrap.className = 'w-9 h-9 rounded-lg bg-amber-500 text-white flex items-center justify-center shrink-0';
                iconWrap.innerHTML = `<svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>`;
                title.className = 'text-sm font-bold text-amber-950';
                title.textContent = 'Simulasi Beban Tinggi — Contoh konsumsi daya total';
                desc.className = 'text-xs text-amber-800 mt-0.5';
                desc.textContent = `Nilai simulasi total ${state.powerW} W (${state.current.toFixed(2)} A); bukan pembacaan panel aktual.`;
                tag.className = 'text-[11px] font-mono font-bold px-2.5 py-1 rounded-md bg-amber-500 text-white shrink-0';
                tag.textContent = 'BEBAN TINGGI';

                playWebBeep('warning');
                addLog('BEBAN TINGGI', 'Skenario simulasi beban tinggi dipilih.', params);
                showToast('Simulasi Beban Tinggi', `Daya total simulasi ${state.powerW} W.`, 'warning');

            } else if (mode === 'overvoltage') {
                buttons.overvoltage.className = 'px-3.5 py-1.5 rounded-full text-xs font-semibold bg-orange-600 text-white shadow-2xs transition-colors';
                box.className = 'p-4 rounded-xl border border-orange-300 bg-orange-50 text-orange-950 flex items-start sm:items-center justify-between gap-3 transition-all';
                iconWrap.className = 'w-9 h-9 rounded-lg bg-orange-600 text-white flex items-center justify-center shrink-0';
                iconWrap.innerHTML = `<svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>`;
                title.className = 'text-sm font-bold text-orange-950';
                title.textContent = 'Simulasi Overvoltage (>235V) — batas demo sementara';
                desc.className = 'text-xs text-orange-800 mt-0.5';
                desc.textContent = `Tegangan simulasi rata-rata ${state.voltage.toFixed(1)} V; nilai ambang ini hanya untuk demo dan belum dikonfirmasi.`;
                tag.className = 'text-[11px] font-mono font-bold px-2.5 py-1 rounded-md bg-orange-600 text-white shrink-0';
                tag.textContent = 'OVERVOLTAGE';

                state.alarmMutedByUser = false;
                startLoopingAlarm('overvoltage');
                openVoltageCenterModal('overvoltage');
                addLog('OVERVOLTAGE', `Skenario overvoltage simulasi (${state.voltage.toFixed(1)} V > 235V); alarm demo aktif.`, params);
                showToast('Simulasi Overvoltage', `Tegangan simulasi ${state.voltage.toFixed(1)} V. Alarm demo aktif.`, 'warning');

            } else if (mode === 'anomaly') {
                buttons.anomaly.className = 'px-3.5 py-1.5 rounded-full text-xs font-semibold bg-rose-600 text-white shadow-2xs transition-colors';
                box.className = 'p-4 rounded-xl border border-rose-300 bg-rose-50 text-rose-950 flex items-start sm:items-center justify-between gap-3 transition-all';
                iconWrap.className = 'w-9 h-9 rounded-lg bg-rose-600 text-white flex items-center justify-center shrink-0';
                iconWrap.innerHTML = `<svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path stroke-linecap="round" d="M12 8v4m0 4h.01"/></svg>`;
                title.className = 'text-sm font-bold text-rose-950';
                title.textContent = 'Simulasi Anomali / Trip (<190V) — batas demo sementara';
                desc.className = 'text-xs text-rose-800 mt-0.5';
                desc.textContent = `Tegangan simulasi rata-rata ${state.voltage.toFixed(1)} V dengan PF ${state.pf}; bukan peringatan panel aktual.`;
                tag.className = 'text-[11px] font-mono font-bold px-2.5 py-1 rounded-md bg-rose-600 text-white shrink-0';
                tag.textContent = 'ANOMALI / TRIP';

                state.alarmMutedByUser = false;
                startLoopingAlarm('anomaly');
                openVoltageCenterModal('anomaly');
                addLog('ANOMALI', `Skenario anomali simulasi (${state.voltage.toFixed(1)} V); alarm demo aktif.`, params);
                showToast('Simulasi Anomali / Trip', `Tegangan simulasi ${state.voltage.toFixed(1)} V. Alarm demo aktif.`, 'danger');
            }
        }

        // ==========================================
        // 6. PEMBARUAN DATA REAL-TIME & RENDER DOM
        // ==========================================
        function getSimulatedPhaseReadings(mode) {
            const scenarios = {
                normal: {
                    voltage: [220.5, 219.8, 221.0],
                    powerW: [508, 490, 520],
                    pf: [0.98, 0.97, 0.98],
                    frequency: [50.0, 50.0, 50.0]
                },
                warning: {
                    voltage: [212.5, 213.0, 211.8],
                    powerW: [1450, 1390, 1480],
                    pf: [0.92, 0.91, 0.92],
                    frequency: [49.8, 49.8, 49.8]
                },
                overvoltage: {
                    voltage: [241.8, 242.2, 241.4],
                    powerW: [555, 540, 570],
                    pf: [0.97, 0.96, 0.97],
                    frequency: [50.2, 50.2, 50.2]
                },
                anomaly: {
                    voltage: [181.5, 182.0, 180.8],
                    powerW: [980, 950, 1010],
                    pf: [0.80, 0.79, 0.80],
                    frequency: [49.0, 49.0, 49.0]
                }
            };
            const scenario = scenarios[mode] || scenarios.normal;
            const phaseNames = ['R', 'S', 'T'];
            const readings = {};

            phaseNames.forEach((phase, index) => {
                const voltage = +(scenario.voltage[index] + (Math.random() - 0.5) * 1.2).toFixed(1);
                const powerW = Math.round(scenario.powerW[index] + (Math.random() - 0.5) * 30);
                const pf = +(scenario.pf[index] + (Math.random() - 0.5) * 0.02).toFixed(2);
                const frequency = +(scenario.frequency[index] + (Math.random() - 0.5) * 0.1).toFixed(1);
                readings[phase] = {
                    voltage,
                    powerW,
                    pf,
                    frequency,
                    current: +(powerW / (voltage * pf)).toFixed(2)
                };
            });

            return readings;
        }

        function renderPhaseReadings() {
            Object.entries(state.phases).forEach(([phase, reading]) => {
                const key = phase.toLowerCase();
                document.getElementById(`phase-${key}-voltage`).textContent = `${reading.voltage.toFixed(1)} V`;
                document.getElementById(`phase-${key}-current`).textContent = `${reading.current.toFixed(2)} A`;
                document.getElementById(`phase-${key}-power`).textContent = `${reading.powerW} W`;
            });
        }

        function updateTelemetry(force = false, accrueEnergy = true) {
            if (!state.streaming && !force) return;

            const now = new Date();
            document.getElementById('last-updated').textContent = formatTime(now);
            const updateTime = now.getTime();

            if (state.streaming && accrueEnergy) {
                const elapsedSeconds = Math.max(0, (updateTime - state.lastEnergyUpdateAt) / 1000);
                state.energyKwh = +(state.energyKwh + (state.powerW / 1000) * (elapsedSeconds / 3600)).toFixed(4);
            }
            state.lastEnergyUpdateAt = updateTime;

            state.phases = getSimulatedPhaseReadings(state.mode);
            const phaseReadings = Object.values(state.phases);
            state.voltage = +(phaseReadings.reduce((sum, item) => sum + item.voltage, 0) / phaseReadings.length).toFixed(1);
            state.current = +phaseReadings.reduce((sum, item) => sum + item.current, 0).toFixed(2);
            state.powerW = phaseReadings.reduce((sum, item) => sum + item.powerW, 0);
            state.pf = +(phaseReadings.reduce((sum, item) => sum + item.pf, 0) / phaseReadings.length).toFixed(2);
            state.frequency = +(phaseReadings.reduce((sum, item) => sum + item.frequency, 0) / phaseReadings.length).toFixed(1);
            renderPhaseReadings();

            // Energi simulasi memakai daya total tiga fasa dan waktu berlalu antar pembaruan.
            const cost = state.energyKwh * TARIFF_PER_KWH;

            // Update tampilan KPI Cards
            document.getElementById('val-voltage').innerHTML = `${state.voltage.toFixed(1)} <span class="text-sm font-sans font-semibold text-slate-500">V</span>`;
            document.getElementById('val-current').innerHTML = `${state.current.toFixed(2)} <span class="text-sm font-sans font-semibold text-slate-500">A</span>`;
            document.getElementById('val-power').innerHTML = `${state.powerW} <span class="text-sm font-sans font-semibold text-slate-500">W</span>`;
            document.getElementById('val-power-kw').textContent = `${(state.powerW / 1000).toFixed(2)} kW`;
            document.getElementById('val-energy').innerHTML = `${state.energyKwh.toFixed(2)} <span class="text-sm font-sans font-semibold text-slate-500">kWh</span>`;
            document.getElementById('val-freq').textContent = `${state.frequency.toFixed(1)} Hz`;
            document.getElementById('val-pf').textContent = state.pf.toFixed(2);

            document.getElementById('val-cost').textContent = formatRupiah(cost);
            document.getElementById('val-cost-formula').textContent = `${state.energyKwh.toFixed(2)} kWh × Rp 1.444,70 = ${formatRupiah(cost)}`;

            if (state.mode === 'overvoltage' || state.mode === 'anomaly') {
                syncModalReadings();
            }

            // Highlight kartu berdasarkan status
            const cardV = document.getElementById('card-voltage');
            const badgeV = document.getElementById('badge-voltage');
            const cardP = document.getElementById('card-power');

            cardV.classList.remove('ring-2', 'ring-orange-400', 'ring-rose-500');
            cardP.classList.remove('ring-2', 'ring-amber-400');

            if (state.mode === 'overvoltage') {
                badgeV.className = 'text-[11px] font-bold px-2.5 py-1 rounded-full shadow-[0_3px_0_rgba(0,0,0,0.5),inset_0_1px_0_rgba(255,255,255,0.55)] ring-1 ring-inset ring-white/30 bg-orange-100 text-orange-800';
                badgeV.textContent = 'Overvoltage';
                cardV.classList.add('ring-2', 'ring-orange-400');
            } else if (state.mode === 'anomaly') {
                badgeV.className = 'text-[11px] font-bold px-2.5 py-1 rounded-full shadow-[0_3px_0_rgba(0,0,0,0.5),inset_0_1px_0_rgba(255,255,255,0.55)] ring-1 ring-inset ring-white/30 bg-rose-100 text-rose-800';
                badgeV.textContent = 'Voltage Drop';
                cardV.classList.add('ring-2', 'ring-rose-500');
            } else {
                badgeV.className = 'text-[11px] font-bold px-2.5 py-1 rounded-full shadow-[0_3px_0_rgba(0,0,0,0.5),inset_0_1px_0_rgba(255,255,255,0.55)] ring-1 ring-inset ring-white/30 bg-emerald-50 text-emerald-700';
                badgeV.textContent = 'Stabil';
            }

            if (state.mode === 'warning') {
                cardP.classList.add('ring-2', 'ring-amber-400');
            }

            // Simpan ke riwayat grafik & gambar ulang Canvas
            state.history.push({
                time: formatTime(now),
                powerW: state.powerW,
                voltage: state.voltage
            });
            if (state.history.length > MAX_HISTORY) {
                state.history.shift();
            }

            drawRealtimeChart();
        }

        function toggleStream() {
            state.streaming = !state.streaming;
            const label = document.getElementById('stream-label');
            const icon = document.getElementById('stream-icon');
            const badge = document.getElementById('stream-badge');

            if (state.streaming) {
                label.textContent = 'Pause';
                icon.innerHTML = `<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><rect x="6" y="4" width="4" height="16" rx="1"/><rect x="14" y="4" width="4" height="16" rx="1"/></svg>`;
                badge.className = 'inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-red-500/15 text-red-300 border border-red-500/60';
                badge.innerHTML = `<span class="w-1.5 h-1.5 rounded-full bg-red-500 animate-ping"></span> LIVE`;
                updateTelemetry(true);
            } else {
                label.textContent = 'Resume';
                icon.innerHTML = `<svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><polygon points="5 3 19 12 5 21 5 3"/></svg>`;
                badge.className = 'inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-600 border border-slate-200';
                badge.innerHTML = `<span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span> PAUSED`;
            }
        }

        // ==========================================
        // 7. INISIALISASI HALAMAN
        // ==========================================
        window.addEventListener('resize', drawRealtimeChart);

        if (typeof ResizeObserver !== 'undefined') {
            const chartResizeObserver = new ResizeObserver(() => {
                drawRealtimeChart();
            });
            const chartWrapperEl = document.getElementById('chart-wrapper');
            if (chartWrapperEl) {
                chartResizeObserver.observe(chartWrapperEl);
            }
        }

        // ==========================================
        // 8. NAVBAR RINGKAS DI HP SAAT SCROLL
        // ==========================================
        // Di HP: navbar selalu ringkas (judul + tombol hamburger); menu dibuka dari hamburger.
        // Saat alarm looping aktif, menu terbuka otomatis supaya tombol Stop tetap terlihat.
        function updateHeaderCompact() {
            const header = document.getElementById('site-header');
            if (!header) return;
            const mobile = window.innerWidth < 640;
            header.classList.toggle('is-compact', mobile);
            if (!mobile) header.classList.remove('menu-open');
            if (mobile && state.alarmLooping) header.classList.add('menu-open');
        }

        function toggleHeaderMenu() {
            const header = document.getElementById('site-header');
            if (header) header.classList.toggle('menu-open');
        }

        window.addEventListener('resize', updateHeaderCompact);
        setInterval(updateHeaderCompact, 400);
        updateHeaderCompact();

        window.onload = function() {
            document.getElementById('last-updated').textContent = formatTime(new Date());
            updateTelemetry(true, false);
            const initCost = state.energyKwh * TARIFF_PER_KWH;
            document.getElementById('val-cost').textContent = formatRupiah(initCost);
            document.getElementById('val-cost-formula').textContent = `${state.energyKwh.toFixed(2)} kWh × Rp 1.444,70 = ${formatRupiah(initCost)}`;

            addLog('SIMULASI', 'Dashboard tiga fasa berjalan dengan data simulasi; perangkat IoT belum terhubung.', `${state.voltage.toFixed(1)}V rata-rata • ${state.current.toFixed(2)}A total • ${state.powerW}W total`);
            drawRealtimeChart();

            setInterval(() => updateTelemetry(false), 2500);
        };

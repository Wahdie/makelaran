import jsQR from 'jsqr';

/**
 * Scanner Persetujuan HO (Paket 4):
 * - Input 1: Kamera laptop/HP via getUserMedia + jsQR (lokal via npm/Vite, tanpa CDN; butuh HTTPS)
 * - Input 2: Kolom fokus otomatis untuk alat scan USB 2D/QR (keyboard wedge, akhiran Enter)
 * - Input 3: Input manual cadangan (payload penuh atau ID + token)
 * - Dilengkapi debounce kamera, notifikasi besar berwarna, bunyi bip Web Audio API, dan daftar riwayat sesi ini.
 */
function playBeep(type) {
    if (window.__scannerMuted) return;
    try {
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!AudioCtx) return;
        const ctx = new AudioCtx();
        const now = ctx.currentTime;

        const playTone = (freq, startOffset, duration, gainVal, wave = 'sine') => {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = wave;
            osc.frequency.setValueAtTime(freq, now + startOffset);
            gain.gain.setValueAtTime(gainVal, now + startOffset);
            gain.gain.exponentialRampToValueAtTime(0.001, now + startOffset + duration);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start(now + startOffset);
            osc.stop(now + startOffset + duration);
        };

        if (type === 'success') {
            playTone(880, 0, 0.12, 0.25, 'sine');
            playTone(1320, 0.13, 0.18, 0.25, 'sine');
        } else if (type === 'already_approved') {
            playTone(660, 0, 0.15, 0.18, 'triangle');
        } else {
            playTone(240, 0, 0.28, 0.28, 'sawtooth');
        }

        setTimeout(() => {
            ctx.close().catch(() => {});
        }, 600);
    } catch (_e) {
        // Audio API tidak tersedia — abaikan
    }
}

window.initHoQrScanner = function initHoQrScanner(config) {
    const endpoint = config.approveUrl;
    const csrfToken = config.csrfToken;

    const usbInput = document.getElementById('usbScannerInput');
    const usbForm = document.getElementById('usbScannerForm');
    const manualPayloadInput = document.getElementById('manualPayloadInput');
    const manualIdInput = document.getElementById('manualLaporanIdInput');
    const manualTokenInput = document.getElementById('manualTokenInput');
    const manualForm = document.getElementById('manualScannerForm');

    const btnStartCamera = document.getElementById('btnStartCamera');
    const btnStopCamera = document.getElementById('btnStopCamera');
    const cameraVideo = document.getElementById('scannerCameraVideo');
    const cameraCanvas = document.getElementById('scannerCameraCanvas');
    const cameraPlaceholder = document.getElementById('scannerCameraPlaceholder');
    const cameraStatusText = document.getElementById('scannerCameraStatus');

    const resultBanner = document.getElementById('scannerResultBanner');
    const resultTitle = document.getElementById('scannerResultTitle');
    const resultMessage = document.getElementById('scannerResultMessage');
    const resultMeta = document.getElementById('scannerResultMeta');
    const historyBody = document.getElementById('scannerSessionHistoryBody');
    const historyCount = document.getElementById('scannerSessionCount');
    const btnToggleMute = document.getElementById('btnToggleScannerMute');

    let inFlight = false;
    let lastDecodedPayload = '';
    let lastDecodedAt = 0;
    const CAMERA_DEBOUNCE_MS = 4000;

    let mediaStream = null;
    let rafId = null;
    let sessionCount = 0;
    window.__scannerMuted = false;

    if (btnToggleMute) {
        btnToggleMute.addEventListener('click', () => {
            window.__scannerMuted = !window.__scannerMuted;
            btnToggleMute.textContent = window.__scannerMuted ? 'Suara: Mati' : 'Suara: Aktif';
        });
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatRp(val) {
        const n = Number(val || 0);
        return (n < 0 ? '-Rp ' : 'Rp ') + Math.abs(Math.round(n)).toLocaleString('id-ID');
    }

    function showBanner(status, title, message, report) {
        if (!resultBanner) return;
        resultBanner.classList.remove(
            'hidden',
            'border-emerald-500', 'bg-emerald-600', 'text-white',
            'border-sky-500', 'bg-sky-600',
            'border-amber-500', 'bg-amber-500',
            'border-rose-500', 'bg-rose-600'
        );

        if (status === 'success') {
            resultBanner.classList.add('border-emerald-500', 'bg-emerald-600', 'text-white');
        } else if (status === 'already_approved') {
            resultBanner.classList.add('border-sky-500', 'bg-sky-600', 'text-white');
        } else if (status === 'not_closed' || status === 'setoran_belum_disetujui') {
            resultBanner.classList.add('border-amber-500', 'bg-amber-500', 'text-white');
        } else {
            resultBanner.classList.add('border-rose-500', 'bg-rose-600', 'text-white');
        }

        if (resultTitle) resultTitle.textContent = title;
        if (resultMessage) resultMessage.textContent = message;

        if (resultMeta) {
            if (report) {
                resultMeta.textContent = `${report.store_call} (${report.kode_toko}) · ${report.tanggal_formatted} · Saldo Akhir: ${formatRp(report.saldo_akhir)}`;
                resultMeta.classList.remove('hidden');
            } else {
                resultMeta.textContent = '';
                resultMeta.classList.add('hidden');
            }
        }
    }

    function appendSessionHistory(status, message, report, source) {
        if (!historyBody) return;
        const emptyRow = document.getElementById('scannerHistoryEmptyRow');
        if (emptyRow) emptyRow.remove();

        sessionCount += 1;
        if (historyCount) historyCount.textContent = `${sessionCount} scan`;

        const nowTime = new Date().toLocaleTimeString('id-ID', { hour12: false });
        const badgeMap = {
            success: '<span class="inline-flex rounded-md bg-emerald-600 px-2 py-0.5 text-[11px] font-semibold text-white">Disetujui</span>',
            already_approved: '<span class="inline-flex rounded-md bg-sky-600 px-2 py-0.5 text-[11px] font-semibold text-white">Sudah Disetujui</span>',
            not_closed: '<span class="inline-flex rounded-md bg-amber-500 px-2 py-0.5 text-[11px] font-semibold text-white">Belum Tutup Laporan</span>',
            setoran_belum_disetujui: '<span class="inline-flex rounded-md bg-amber-600 px-2 py-0.5 text-[11px] font-semibold text-white">Setoran Belum Disetujui</span>',
            invalid: '<span class="inline-flex rounded-md bg-rose-600 px-2 py-0.5 text-[11px] font-semibold text-white">Tidak Valid</span>',
        };

        const tr = document.createElement('tr');
        tr.className = 'hover:bg-zinc-50 dark:hover:bg-white/[0.03]';
        tr.innerHTML = `
            <td class="whitespace-nowrap px-4 py-2.5 font-mono text-zinc-500 dark:text-zinc-400">${escapeHtml(nowTime)}</td>
            <td class="px-4 py-2.5">
                ${report
                    ? `<div class="font-semibold text-zinc-900 dark:text-zinc-100">${escapeHtml(report.store_call)}</div><div class="font-mono text-[11px] text-zinc-500">${escapeHtml(report.kode_toko)}</div>`
                    : `<span class="text-zinc-400">—</span>`}
            </td>
            <td class="whitespace-nowrap px-4 py-2.5 font-mono text-zinc-700 dark:text-zinc-300">${report ? escapeHtml(report.tanggal_formatted) : '—'}</td>
            <td class="whitespace-nowrap px-4 py-2.5 text-right font-medium tabular-nums text-zinc-900 dark:text-zinc-100">${report ? escapeHtml(formatRp(report.saldo_akhir)) : '—'}</td>
            <td class="whitespace-nowrap px-4 py-2.5 text-center">${badgeMap[status] || badgeMap.invalid}</td>
            <td class="px-4 py-2.5 text-zinc-600 dark:text-zinc-300">
                <div>${escapeHtml(message)}</div>
                <div class="text-[10px] text-zinc-400">Via: ${escapeHtml(source)}</div>
            </td>
        `;
        historyBody.prepend(tr);
    }

    function showScanPopup(status, title, message, report, source) {
        if (typeof window.Swal === 'undefined') return;

        const iconMap = {
            success: 'success',
            already_approved: 'info',
            not_closed: 'warning',
            setoran_belum_disetujui: 'warning',
            invalid: 'error',
        };

        const reportHtml = report
            ? `<div style="margin-top:8px;font-size:12px;color:#52525b;"><strong>${escapeHtml(report.store_call)}</strong> (${escapeHtml(report.kode_toko)}) &middot; ${escapeHtml(report.tanggal_formatted)}<br>Saldo Akhir: <strong>${escapeHtml(formatRp(report.saldo_akhir))}</strong></div>`
            : '';

        window.Swal.fire({
            icon: iconMap[status] || 'error',
            title: title,
            html: `<div style="font-size:13px;">${escapeHtml(message)}</div>${reportHtml}`,
            confirmButtonColor: '#0F6E56',
            confirmButtonText: 'OK',
            timer: status === 'success' ? 2500 : (status === 'already_approved' ? 3000 : undefined),
            timerProgressBar: status === 'success' || status === 'already_approved',
            didClose: () => {
                if (source === 'usb' && usbInput) {
                    usbInput.focus();
                }
            },
        });
    }

    async function submitPayload(rawPayload, source) {
        const cleaned = String(rawPayload || '').trim();
        if (!cleaned || inFlight) return;

        inFlight = true;
        try {
            const resp = await fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ payload: cleaned, source }),
            });

            let data = {};
            try {
                data = await resp.json();
            } catch (_err) {
                data = { status: 'invalid', message: 'Terjadi kesalahan saat memproses respon server.' };
            }

            if (resp.status === 429) {
                playBeep('invalid');
                const rateMsg = data.message || 'Batas kecepatan scan tercapai. Tunggu sebentar.';
                showBanner('invalid', 'TERLALU BANYAK PERMINTAAN', rateMsg, null);
                showScanPopup('invalid', 'Terlalu Banyak Permintaan', rateMsg, null, source);
                return;
            }

            const status = data.status || 'invalid';
            const titleMap = {
                success: 'SCAN BERHASIL — LAPORAN SELESAI',
                already_approved: 'SUDAH DISETUJUI / SUDAH DISCAN',
                not_closed: 'DITOLAK — BELUM TUTUP LAPORAN',
                setoran_belum_disetujui: 'DITOLAK — SETORAN LABA BELUM DISETUJUI AREA MANAGER',
                invalid: 'QR TIDAK VALID / TIDAK DITEMUKAN',
            };
            const popupTitleMap = {
                success: 'Scan Berhasil!',
                already_approved: 'Sudah Disetujui / Sudah Discan',
                not_closed: 'Belum Tutup Laporan',
                setoran_belum_disetujui: 'Setoran Laba Belum Disetujui',
                invalid: 'QR Tidak Valid',
            };

            const msgText = data.message || 'QR tidak valid.';
            playBeep(status);
            showBanner(status, titleMap[status] || titleMap.invalid, msgText, data.report || null);
            showScanPopup(status, popupTitleMap[status] || popupTitleMap.invalid, msgText, data.report || null, source);

            // Bila barcode sudah pernah disetujui/discan sebelumnya (`already_approved`),
            // cukup tampilkan notifikasi tanpa menambah baris log scan baru.
            if (status !== 'already_approved') {
                appendSessionHistory(status, msgText, data.report || null, source);
            }
        } catch (_networkErr) {
            playBeep('invalid');
            const netMsg = 'Gagal menghubungi server. Periksa koneksi lalu coba pindai ulang.';
            showBanner('invalid', 'GANGGUAN JARINGAN', netMsg, null);
            showScanPopup('invalid', 'Gangguan Jaringan', netMsg, null, source);
        } finally {
            inFlight = false;
            if (source === 'usb' && usbInput) {
                usbInput.value = '';
                usbInput.focus();
            }
        }
    }

    // 1. USB Scanner (Keyboard Wedge) — selalu fokus otomatis saat tidak berada di input lain
    if (usbForm && usbInput) {
        usbInput.focus();
        usbForm.addEventListener('submit', (e) => {
            e.preventDefault();
            const val = usbInput.value.trim();
            usbInput.value = '';
            if (val) {
                submitPayload(val, 'usb');
            }
            usbInput.focus();
        });

        // Jaga fokus input USB bila user klik area kosong di halaman scanner
        document.addEventListener('click', (e) => {
            const tag = (e.target && e.target.tagName) ? e.target.tagName.toUpperCase() : '';
            if (['INPUT', 'TEXTAREA', 'SELECT', 'BUTTON', 'A', 'LABEL'].includes(tag)) {
                return;
            }
            if (document.getElementById('tabPanelUsb') && !document.getElementById('tabPanelUsb').classList.contains('hidden')) {
                usbInput.focus();
            }
        });
    }

    // 2. Manual Fallback Form
    if (manualForm) {
        manualForm.addEventListener('submit', (e) => {
            e.preventDefault();
            let payload = manualPayloadInput ? manualPayloadInput.value.trim() : '';
            if (!payload && manualIdInput && manualTokenInput) {
                const idVal = manualIdInput.value.trim();
                const tokVal = manualTokenInput.value.trim();
                if (idVal && tokVal) {
                    payload = `MKLR1|${idVal}|${tokVal}`;
                }
            }
            if (!payload) return;
            submitPayload(payload, 'manual');
            if (manualPayloadInput) manualPayloadInput.value = '';
            if (manualIdInput) manualIdInput.value = '';
            if (manualTokenInput) manualTokenInput.value = '';
        });
    }

    // 3. Camera Scanner (getUserMedia + jsQR dengan debounce)
    function stopCamera() {
        if (rafId) {
            cancelAnimationFrame(rafId);
            rafId = null;
        }
        if (mediaStream) {
            mediaStream.getTracks().forEach((t) => t.stop());
            mediaStream = null;
        }
        if (cameraVideo) {
            cameraVideo.srcObject = null;
            cameraVideo.classList.add('hidden');
        }
        if (cameraPlaceholder) cameraPlaceholder.classList.remove('hidden');
        if (btnStartCamera) btnStartCamera.classList.remove('hidden');
        if (btnStopCamera) btnStopCamera.classList.add('hidden');
        if (cameraStatusText) cameraStatusText.textContent = 'Kamera tidak aktif.';
    }

    function scanFrame() {
        if (!mediaStream || !cameraVideo || !cameraCanvas) return;

        if (cameraVideo.readyState === cameraVideo.HAVE_ENOUGH_DATA) {
            const w = cameraVideo.videoWidth;
            const h = cameraVideo.videoHeight;
            if (w > 0 && h > 0) {
                cameraCanvas.width = w;
                cameraCanvas.height = h;
                const ctx = cameraCanvas.getContext('2d', { willReadFrequently: true });
                ctx.drawImage(cameraVideo, 0, 0, w, h);
                const imgData = ctx.getImageData(0, 0, w, h);
                const code = jsQR(imgData.data, imgData.width, imgData.height, {
                    inversionAttempts: 'dontInvert',
                });

                if (code && code.data) {
                    const now = Date.now();
                    const decoded = code.data.trim();
                    const isDebounced = (decoded === lastDecodedPayload) && ((now - lastDecodedAt) < CAMERA_DEBOUNCE_MS);
                    if (!isDebounced && !inFlight) {
                        lastDecodedPayload = decoded;
                        lastDecodedAt = now;
                        submitPayload(decoded, 'camera');
                    }
                }
            }
        }

        rafId = requestAnimationFrame(scanFrame);
    }

    async function startCamera() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            if (cameraStatusText) {
                cameraStatusText.textContent = 'Browser tidak mendukung kamera atau halaman belum diakses lewat HTTPS.';
            }
            return;
        }

        try {
            if (cameraStatusText) cameraStatusText.textContent = 'Meminta izin kamera...';
            mediaStream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: 'environment' } },
                audio: false,
            });
            cameraVideo.srcObject = mediaStream;
            cameraVideo.setAttribute('playsinline', 'true');
            await cameraVideo.play();

            cameraVideo.classList.remove('hidden');
            if (cameraPlaceholder) cameraPlaceholder.classList.add('hidden');
            if (btnStartCamera) btnStartCamera.classList.add('hidden');
            if (btnStopCamera) btnStopCamera.classList.remove('hidden');
            if (cameraStatusText) cameraStatusText.textContent = 'Kamera aktif — arahkan QR struk ke kotak pemindai.';

            rafId = requestAnimationFrame(scanFrame);
        } catch (_err) {
            stopCamera();
            if (cameraStatusText) {
                cameraStatusText.textContent = 'Izin kamera ditolak atau perangkat kamera tidak ditemukan (pastikan memakai HTTPS).';
            }
        }
    }

    if (btnStartCamera) btnStartCamera.addEventListener('click', startCamera);
    if (btnStopCamera) btnStopCamera.addEventListener('click', stopCamera);
    window.addEventListener('beforeunload', stopCamera);

    // Expose stopCamera when switching tabs
    window.__stopHoScannerCamera = stopCamera;
};

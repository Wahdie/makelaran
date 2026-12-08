<script>
    (function () {
        let currentZoom = 1;
        let currentPanX = 0;
        let currentPanY = 0;
        let currentRotation = 0;
        let isDragging = false;
        let startDragX = 0;
        let startDragY = 0;
        let initialPanX = 0;
        let initialPanY = 0;

        function updateTransform(animate = false) {
            const img = document.getElementById('attachmentImage');
            const percentEl = document.getElementById('attachmentZoomPercentage');
            if (img) {
                img.style.transition = animate ? 'transform 0.18s cubic-bezier(0.22, 1, 0.36, 1)' : 'none';
                img.style.transform = `translate(${currentPanX}px, ${currentPanY}px) scale(${currentZoom}) rotate(${currentRotation}deg)`;
            }
            if (percentEl) {
                percentEl.textContent = `${Math.round(currentZoom * 100)}%`;
            }
        }

        window.openAttachmentModal = function (url, ext, titleText, prefix = 'Bukti Setoran') {
            const modal = document.getElementById('modalAttachment');
            const img = document.getElementById('attachmentImage');
            const pdf = document.getElementById('attachmentPdf');
            const fallback = document.getElementById('attachmentFallback');
            const zoomControls = document.getElementById('attachmentZoomControls');
            const openNewTab = document.getElementById('attachmentOpenNewTab');
            const titleEl = document.getElementById('attachmentModalTitle');
            const subtitleEl = document.getElementById('attachmentModalSubtitle');
            if (!modal || !img || !pdf) return;

            titleEl.textContent = `${prefix}: ${titleText || 'Dokumen'}`;
            const cleanExt = String(ext || '').toLowerCase().replace('.', '');
            subtitleEl.textContent = `Ekstensi berkas: ${cleanExt ? cleanExt.toUpperCase() : 'Gambar/Dokumen'}`;
            if (openNewTab) openNewTab.href = url;

            currentZoom = 1;
            currentPanX = 0;
            currentPanY = 0;
            currentRotation = 0;
            updateTransform(false);

            img.classList.add('hidden');
            pdf.classList.add('hidden');
            if (fallback) fallback.classList.add('hidden');

            if (['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'svg'].includes(cleanExt)) {
                img.src = url;
                img.classList.remove('hidden');
                if (zoomControls) zoomControls.classList.remove('hidden');
            } else if (cleanExt === 'pdf') {
                pdf.src = url;
                pdf.classList.remove('hidden');
                if (zoomControls) zoomControls.classList.add('hidden');
            } else {
                const dlBtn = document.getElementById('attachmentDownloadBtn');
                if (dlBtn) dlBtn.href = url;
                if (fallback) fallback.classList.remove('hidden');
                if (zoomControls) zoomControls.classList.add('hidden');
            }

            modal.classList.remove('hidden');
        };

        window.closeAttachmentModal = function () {
            const modal = document.getElementById('modalAttachment');
            if (modal) modal.classList.add('hidden');
            const img = document.getElementById('attachmentImage');
            const pdf = document.getElementById('attachmentPdf');
            if (img) img.src = '';
            if (pdf) pdf.src = '';
            currentZoom = 1;
            currentPanX = 0;
            currentPanY = 0;
            currentRotation = 0;
        };

        window.zoomAttachment = function (delta) {
            currentZoom = Math.max(0.4, Math.min(4.0, +(currentZoom + delta).toFixed(2)));
            if (currentZoom <= 1) {
                currentPanX = 0;
                currentPanY = 0;
            }
            updateTransform(true);
        };

        window.rotateAttachment = function (deltaDeg = 90) {
            currentRotation = (currentRotation + deltaDeg) % 360;
            updateTransform(true);
        };

        window.resetZoomAttachment = function () {
            currentZoom = 1;
            currentPanX = 0;
            currentPanY = 0;
            currentRotation = 0;
            updateTransform(true);
        };

        document.addEventListener('DOMContentLoaded', function () {
            const modal = document.getElementById('modalAttachment');
            const container = document.getElementById('attachmentContainer');
            const img = document.getElementById('attachmentImage');
            if (!container || !img) return;

            const startDrag = (x, y) => {
                if (img.classList.contains('hidden')) return;
                isDragging = true;
                startDragX = x;
                startDragY = y;
                initialPanX = currentPanX;
                initialPanY = currentPanY;
                container.classList.add('cursor-grabbing');
                container.classList.remove('cursor-grab');
            };
            const moveDrag = (x, y) => {
                if (!isDragging) return;
                currentPanX = initialPanX + (x - startDragX);
                currentPanY = initialPanY + (y - startDragY);
                updateTransform(false);
            };
            const endDrag = () => {
                if (!isDragging) return;
                isDragging = false;
                container.classList.remove('cursor-grabbing');
                container.classList.add('cursor-grab');
            };

            container.addEventListener('mousedown', (e) => {
                if (e.button === 0) {
                    e.preventDefault();
                    startDrag(e.clientX, e.clientY);
                }
            });
            window.addEventListener('mousemove', (e) => {
                if (isDragging) {
                    e.preventDefault();
                    moveDrag(e.clientX, e.clientY);
                }
            });
            window.addEventListener('mouseup', endDrag);

            // Dukungan sentuhan (mobile / tablet) untuk geser gambar
            container.addEventListener('touchstart', (e) => {
                if (e.touches.length === 1 && !img.classList.contains('hidden')) {
                    startDrag(e.touches[0].clientX, e.touches[0].clientY);
                }
            }, { passive: true });
            container.addEventListener('touchmove', (e) => {
                if (isDragging && e.touches.length === 1) {
                    e.preventDefault();
                    moveDrag(e.touches[0].clientX, e.touches[0].clientY);
                }
            }, { passive: false });
            container.addEventListener('touchend', endDrag);

            container.addEventListener('wheel', (e) => {
                if (!img.classList.contains('hidden')) {
                    e.preventDefault();
                    window.zoomAttachment(e.deltaY < 0 ? 0.2 : -0.2);
                }
            }, { passive: false });

            container.addEventListener('dblclick', (e) => {
                if (!img.classList.contains('hidden')) {
                    e.preventDefault();
                    if (currentZoom > 1.05) {
                        window.resetZoomAttachment();
                    } else {
                        currentZoom = 2.0;
                        currentPanX = 0;
                        currentPanY = 0;
                        updateTransform(true);
                    }
                }
            });

            if (modal) {
                modal.addEventListener('click', (e) => {
                    if (e.target === modal) window.closeAttachmentModal();
                });
            }
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && modal && !modal.classList.contains('hidden')) {
                    window.closeAttachmentModal();
                }
            });
        });
    })();
</script>

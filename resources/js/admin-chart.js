import {
    Chart,
    LineController,
    LineElement,
    PointElement,
    LinearScale,
    CategoryScale,
    Tooltip,
    Legend,
    Filler,
} from 'chart.js';

Chart.register(
    LineController,
    LineElement,
    PointElement,
    LinearScale,
    CategoryScale,
    Tooltip,
    Legend,
    Filler
);

const formatRupiah = (value) => {
    const num = Number(value) || 0;
    const sign = num < 0 ? '-' : '';
    return `${sign}Rp ${Math.round(Math.abs(num)).toLocaleString('id-ID')}`;
};

const formatCompactAxis = (value) => {
    const num = Number(value) || 0;
    const abs = Math.abs(num);
    if (abs >= 1_000_000_000) {
        return (num / 1_000_000_000).toFixed(1).replace(/\.0$/, '') + ' M';
    }
    if (abs >= 1_000_000) {
        return (num / 1_000_000).toFixed(1).replace(/\.0$/, '') + ' Jt';
    }
    if (abs >= 1_000) {
        return (num / 1_000).toFixed(0) + ' Rb';
    }
    return String(num);
};

let activeChartInstance = null;

function buildChartColors() {
    const isDark = document.documentElement.classList.contains('dark');
    return {
        textColor: isDark ? '#94a3b8' : '#64748b',
        legendColor: isDark ? '#cbd5e1' : '#334155',
        gridColor: isDark ? 'rgba(148, 163, 184, 0.10)' : 'rgba(15, 23, 42, 0.06)',
        // Satu aksen utama (Warna Abadi Teal) untuk Penjualan, garis netral tenang untuk Pembelian
        penjualanStroke: isDark ? '#34d399' : '#0F6E56',
        penjualanFill: isDark ? 'rgba(52, 211, 153, 0.10)' : 'rgba(15, 110, 86, 0.08)',
        pembelianStroke: isDark ? '#94a3b8' : '#64748b',
        pembelianFill: 'transparent',
    };
}

window.renderAdminTrendChart = function renderAdminTrendChart(canvasId, trendData) {
    const canvas = document.getElementById(canvasId);
    if (!canvas || !Array.isArray(trendData)) {
        return;
    }

    if (activeChartInstance) {
        activeChartInstance.destroy();
        activeChartInstance = null;
    }

    const labels = trendData.map((row) => row.label);
    const penjualan = trendData.map((row) => Number(row.total_penjualan) || 0);
    const pembelian = trendData.map((row) => Number(row.total_pembelian) || 0);
    const colors = buildChartColors();
    const monoFont = 'ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace';

    activeChartInstance = new Chart(canvas.getContext('2d'), {
        type: 'line',
        data: {
            labels,
            datasets: [
                {
                    label: 'Penjualan',
                    data: penjualan,
                    borderColor: colors.penjualanStroke,
                    backgroundColor: colors.penjualanFill,
                    borderWidth: 2,
                    pointRadius: trendData.length > 35 ? 0 : 2.5,
                    pointHoverRadius: 4.5,
                    fill: true,
                    tension: 0.25,
                },
                {
                    label: 'Pembelian',
                    data: pembelian,
                    borderColor: colors.pembelianStroke,
                    backgroundColor: colors.pembelianFill,
                    borderWidth: 1.75,
                    borderDash: [4, 4],
                    pointRadius: trendData.length > 35 ? 0 : 2,
                    pointHoverRadius: 4,
                    fill: false,
                    tension: 0.25,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: {
                mode: 'index',
                intersect: false,
            },
            plugins: {
                legend: {
                    position: 'top',
                    align: 'end',
                    labels: {
                        color: colors.legendColor,
                        usePointStyle: true,
                        pointStyle: 'circle',
                        boxWidth: 6,
                        boxHeight: 6,
                        padding: 16,
                        font: { size: 12, weight: '500' },
                    },
                },
                tooltip: {
                    padding: 10,
                    cornerRadius: 8,
                    callbacks: {
                        title: (items) => {
                            const idx = items[0]?.dataIndex ?? 0;
                            const row = trendData[idx];
                            return row ? `Tanggal ${row.tanggal}` : '';
                        },
                        label: (ctx) => `${ctx.dataset.label}: ${formatRupiah(ctx.parsed.y)}`,
                        afterBody: (items) => {
                            const idx = items[0]?.dataIndex ?? 0;
                            const row = trendData[idx];
                            if (!row) return '';
                            return `Laba/Rugi: ${formatRupiah(row.laba_rugi)}`;
                        },
                    },
                },
            },
            scales: {
                x: {
                    border: { display: false },
                    ticks: {
                        color: colors.textColor,
                        maxRotation: 0,
                        autoSkip: true,
                        maxTicksLimit: 12,
                        font: { size: 11, family: monoFont },
                    },
                    grid: {
                        display: false,
                    },
                },
                y: {
                    beginAtZero: true,
                    border: { display: false },
                    ticks: {
                        color: colors.textColor,
                        font: { size: 11, family: monoFont },
                        callback: (value) => formatCompactAxis(value),
                    },
                    grid: {
                        color: colors.gridColor,
                    },
                },
            },
        },
    });

    const observer = new MutationObserver(() => {
        if (!activeChartInstance) return;
        const c = buildChartColors();
        activeChartInstance.data.datasets[0].borderColor = c.penjualanStroke;
        activeChartInstance.data.datasets[0].backgroundColor = c.penjualanFill;
        activeChartInstance.data.datasets[1].borderColor = c.pembelianStroke;
        activeChartInstance.options.plugins.legend.labels.color = c.legendColor;
        activeChartInstance.options.scales.x.ticks.color = c.textColor;
        activeChartInstance.options.scales.y.ticks.color = c.textColor;
        activeChartInstance.options.scales.y.grid.color = c.gridColor;
        activeChartInstance.update('none');
    });
    observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
};

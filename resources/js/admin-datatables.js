import DataTable from 'datatables.net-dt';
import 'datatables.net-dt/css/dataTables.dataTables.min.css';

window.DataTable = DataTable;

window.ADMIN_DT_LANG = {
    search: '',
    searchPlaceholder: 'Cari data',
    lengthMenu: 'Tampilkan _MENU_ baris',
    info: 'Menampilkan _START_–_END_ dari _TOTAL_ data',
    infoEmpty: 'Menampilkan 0 data',
    infoFiltered: '(disaring dari _MAX_ total data)',
    zeroRecords: 'Tidak ada data yang cocok',
    emptyTable: 'Belum ada data untuk filter terpilih',
    loadingRecords: 'Memuat data...',
    processing: 'Memproses...',
    paginate: {
        first: 'Awal',
        last: 'Akhir',
        next: 'Berikutnya',
        previous: 'Sebelumnya',
    },
};

window.formatRp = function formatRp(val, withPrefix = false) {
    if (val === null || val === undefined || val === '') {
        return '';
    }
    const num = Number(val) || 0;
    const absStr = Math.round(Math.abs(num)).toLocaleString('id-ID');
    const sign = num < 0 ? '-' : '';
    return withPrefix ? `${sign}Rp ${absStr}` : `${sign}${absStr}`;
};

window.escapeHtml = function escapeHtml(str) {
    if (str === null || str === undefined) {
        return '';
    }
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
};

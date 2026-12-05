<?php
/**
 * logs.php — Log Sistem KONTIVA (Developer Only)
 * Menampilkan log_sistem dengan filter, pagination, auto-refresh
 */
define('KONTIVA_APP', true);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_role('developer');

$pageTitle = 'Log Sistem';
include __DIR__ . '/includes/header.php';
?>

<div class="space-y-3">
    <div class="k-page-header" style="margin-bottom:0">
        <div>
            <div class="k-page-header__eyebrow">Riwayat aktivitas semua komponen</div>
            <h1 class="k-page-header__title">Log Sistem</h1>
        </div>
        <div class="k-page-header__actions">
            <label class="k-label" style="margin:0;font-weight:400;color:var(--k-text-muted);display:flex;align-items:center;gap:6px;cursor:pointer">
                <input type="checkbox" id="autoRefreshToggle">
                Segarkan tiap 15 detik
            </label>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="k-panel"><div class="k-panel__body" id="filterBar">
        <div class="flex flex-wrap gap-3 items-end">
            <div>
                <label class="k-label">Level</label>
                <select id="filterLevel" class="k-input" style="width:130px">
                    <option value="">Semua Level</option>
                    <option value="INFO">INFO</option>
                    <option value="WARNING">WARNING</option>
                    <option value="ERROR">ERROR</option>
                </select>
            </div>
            <div>
                <label class="k-label">Sumber</label>
                <select id="filterSumber" class="k-input" style="width:130px">
                    <option value="">Semua Sumber</option>
                    <option value="cv">CV (Python)</option>
                    <option value="api">API (PHP)</option>
                    <option value="db">Database</option>
                    <option value="auth">Autentikasi</option>
                    <option value="system">Sistem</option>
                </select>
            </div>
            <div>
                <label class="k-label">Dari Tanggal</label>
                <input type="date" id="filterFrom" class="k-input" style="width:150px">
            </div>
            <div>
                <label class="k-label">Sampai Tanggal</label>
                <input type="date" id="filterTo" class="k-input" style="width:150px">
            </div>
            <div class="flex-1 min-w-[180px]">
                <label class="k-label">Cari Pesan</label>
                <input type="text" id="filterSearch" class="k-input" placeholder="Cari teks log...">
            </div>
            <button onclick="loadLogs(1)" class="k-btn k-btn--primary k-btn--sm">Cari</button>
            <button onclick="resetFilter()" class="k-btn k-btn--secondary k-btn--sm">
                Reset
            </button>
        </div>
    </div></div>

    <!-- Log Table -->
    <div class="k-panel">
        <!-- Stats summary -->
        <div class="k-panel__head">
            <span id="statTotal" class="k-panel__title">Memuat…</span>
            <span id="statInfo"    class="k-badge k-badge--info hidden">0 INFO</span>
            <span id="statWarn"    class="k-badge k-badge--warn hidden">0 WARNING</span>
            <span id="statError"   class="k-badge k-badge--danger hidden">0 ERROR</span>
        </div>

        <!-- Table -->
        <div class="overflow-x-auto">
            <table class="k-table" id="logsTable">
                <thead>
                    <tr>
                        <th style="width:160px">Waktu</th>
                        <th style="width:90px">Level</th>
                        <th style="width:90px">Sumber</th>
                        <th>Pesan</th>
                    </tr>
                </thead>
                <tbody id="logsBody">
                    <tr><td colspan="4" class="py-8 text-center" style="color:var(--k-text-muted)">
                        <div class="k-skeleton mx-auto" style="width:200px;height:16px;border-radius:8px;"></div>
                    </td></tr>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <div class="k-panel__head" style="border-top:1px solid var(--k-border);border-bottom:0">
            <div id="pageInfo" class="k-stat-strip__meta"></div>
            <div class="flex gap-2" id="paginationBtns"></div>
        </div>
    </div>
</div>

<script>
let currentPage = 1;
let autoRefreshTimer = null;

const levelBadges = {
    INFO:    '<span class="k-badge k-badge--info">INFO</span>',
    WARNING: '<span class="k-badge k-badge--warn">WARNING</span>',
    ERROR:   '<span class="k-badge k-badge--danger">ERROR</span>',
};
const sumberLabels = {
    cv: 'CV',
    api: 'API',
    db: 'DB',
    auth: 'Auth',
    system: 'System',
};

async function loadLogs(page = 1) {
    currentPage = page;
    const params = new URLSearchParams({
        page,
        page_size: 20,
        level:    document.getElementById('filterLevel').value,
        sumber:   document.getElementById('filterSumber').value,
        date_from:document.getElementById('filterFrom').value,
        date_to:  document.getElementById('filterTo').value,
        search:   document.getElementById('filterSearch').value,
    });

    const tbody = document.getElementById('logsBody');
    tbody.innerHTML = `<tr><td colspan="4" class="py-8 text-center" style="color:var(--k-text-muted)">Memuat data...</td></tr>`;

    try {
        const res  = await fetch('/api/dev_logs.php?' + params);
        const json = await res.json();
        if (!json.ok) throw new Error(json.error);

        const { items, total, page: pg, page_size, total_pages } = json.data;

        document.getElementById('statTotal').textContent = `${total} entri log`;

        // Render rows
        if (!items.length) {
            tbody.innerHTML = `<tr><td colspan="4"><div class="k-empty"><div class="k-empty__title">Tidak ada log</div><div class="k-empty__sub">Coba ubah rentang tanggal atau kata kunci.</div></div></td></tr>`;
        } else {
            tbody.innerHTML = items.map(log => `
                <tr>
                    <td class="font-mono text-xs" style="color:var(--k-text-muted)">${log.timestamp ?? '-'}</td>
                    <td>${levelBadges[log.level] ?? log.level}</td>
                    <td class="text-xs font-medium">${sumberLabels[log.sumber] ?? log.sumber}</td>
                    <td class="text-sm">${escHtml(log.pesan)}</td>
                </tr>
            `).join('');
        }

        // Pagination
        const pageInfo = document.getElementById('pageInfo');
        const start = (pg - 1) * page_size + 1;
        const end   = Math.min(pg * page_size, total);
        pageInfo.textContent = total ? `Menampilkan ${start}–${end} dari ${total}` : 'Tidak ada data';

        const paginationBtns = document.getElementById('paginationBtns');
        const maxPage = total_pages;
        let btns = '';
        if (pg > 1) btns += `<button onclick="loadLogs(${pg-1})" class="k-btn k-btn--ghost k-btn--sm">Sebelumnya</button>`;
        for (let i = Math.max(1, pg - 2); i <= Math.min(maxPage, pg + 2); i++) {
            btns += `<button onclick="loadLogs(${i})" class="k-btn k-btn--sm ${i === pg ? 'k-btn--primary' : 'k-btn--secondary'}">${i}</button>`;
        }
        if (pg < maxPage) btns += `<button onclick="loadLogs(${pg+1})" class="k-btn k-btn--ghost k-btn--sm">Berikutnya</button>`;
        paginationBtns.innerHTML = btns;

        if (typeof lucide !== 'undefined') lucide.createIcons();
    } catch (err) {
        tbody.innerHTML = `<tr><td colspan="4" class="py-8 text-center text-red-600">Gagal memuat log: ${err.message}</td></tr>`;
    }
}

function resetFilter() {
    ['filterLevel','filterSumber','filterFrom','filterTo','filterSearch'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.value = '';
    });
    loadLogs(1);
}

function escHtml(str) {
    return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// Auto-refresh toggle
document.getElementById('autoRefreshToggle').addEventListener('change', function() {
    clearInterval(autoRefreshTimer);
    if (this.checked) {
        autoRefreshTimer = setInterval(() => { if (window._pageVisible) loadLogs(currentPage); }, 15000);
    }
});

// Set today's date as default
document.getElementById('filterFrom').value = new Date().toISOString().split('T')[0];
document.getElementById('filterTo').value   = new Date().toISOString().split('T')[0];

// Allow Enter key in search
document.getElementById('filterSearch').addEventListener('keydown', e => {
    if (e.key === 'Enter') loadLogs(1);
});

loadLogs(1);
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>

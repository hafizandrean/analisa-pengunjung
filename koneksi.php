<?php
/**
 * koneksi.php — Koneksi Kamera Restoran (khusus Tim IT)
 * Status sambungan server ↔ kamera restoran, alamat IP restoran, uji port, dan panduan pemasangan.
 */
define('KONTIVA_APP', true);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_role('developer');

$pageTitle = 'Koneksi Kamera';
include __DIR__ . '/includes/header.php';
?>

<div class="space-y-4">
    <div class="k-page-header" style="margin-bottom:0">
        <div>
            <div class="k-page-header__eyebrow">Server ↔ kamera CCTV di restoran</div>
            <h1 class="k-page-header__title">Koneksi Kamera</h1>
        </div>
        <div class="k-page-header__actions">
            <button type="button" class="k-btn k-btn--secondary k-btn--sm" id="btnRefresh">
                <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i><span>Periksa sekarang</span>
            </button>
        </div>
    </div>

    <div id="flash" class="hidden text-xs font-semibold px-3 py-2 rounded-xl border"></div>

    <!-- Status utama -->
    <div class="k-panel"><div class="k-panel__body space-y-3">
        <div class="flex flex-wrap items-center gap-3">
            <span id="stBadge" class="k-badge k-badge--muted">Memuat…</span>
            <span class="text-sm font-semibold" id="stHost">-</span>
            <span class="k-badge k-badge--info" id="stMode">-</span>
        </div>
        <div class="text-xs" style="color:var(--k-text-muted)" id="stMsg">-</div>
        <div class="text-[11px]" style="color:var(--k-text-muted)" id="stChecked"></div>
        <div class="flex flex-wrap gap-2 pt-1">
            <button type="button" class="k-btn k-btn--secondary k-btn--sm" id="btnMyIp">Pakai IP perangkat saya (saya sedang di Wi-Fi restoran)</button>
            <button type="button" class="k-btn k-btn--secondary k-btn--sm hidden" id="btnAuto">Kembali ke mode otomatis</button>
        </div>
        <form id="formHost" class="flex flex-wrap items-end gap-2 pt-1">
            <div>
                <label class="k-label">Kunci alamat manual (IP tetap / nama DDNS)</label>
                <input type="text" id="inpHost" class="k-input" style="width:260px" placeholder="mis. 36.12.34.56 atau resto.tplinkdns.com" maxlength="253" autocomplete="off">
            </div>
            <button type="submit" class="k-btn k-btn--primary k-btn--sm">Kunci alamat</button>
        </form>
    </div></div>

    <!-- Kamera -->
    <div class="k-panel"><div class="k-panel__body">
        <h3 class="k-panel__title mb-3">Kamera</h3>
        <div class="overflow-x-auto">
            <table class="k-table">
                <thead><tr><th>Kamera</th><th>Alamat</th><th>Worker AI</th><th></th></tr></thead>
                <tbody id="camRows"><tr><td colspan="4">Memuat…</td></tr></tbody>
            </table>
        </div>
        <p class="text-[11px] mt-2" style="color:var(--k-text-muted)">
            Pakai host <code>resto</code> agar alamat mengikuti IP restoran otomatis, mis.
            <code>rtsp://user:sandi@resto:35554/stream2</code>.
        </p>
    </div></div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <!-- Kandidat IP -->
        <div class="k-panel"><div class="k-panel__body">
            <h3 class="k-panel__title mb-1">IP publik yang terdeteksi</h3>
            <p class="text-[11px] mb-3" style="color:var(--k-text-muted)">Dicatat saat kasir/owner membuka web. Server otomatis memakai IP yang benar-benar menjawab sebagai kamera.</p>
            <table class="k-table">
                <thead><tr><th>IP</th><th>Terakhir terlihat</th><th></th></tr></thead>
                <tbody id="candRows"><tr><td colspan="3">-</td></tr></tbody>
            </table>
        </div></div>

        <!-- Uji port -->
        <div class="k-panel"><div class="k-panel__body space-y-3">
            <h3 class="k-panel__title">Uji port kamera dari server</h3>
            <form id="formTest" class="flex flex-wrap items-end gap-2">
                <div>
                    <label class="k-label">IP / domain</label>
                    <input type="text" id="tHost" class="k-input" style="width:200px" placeholder="resto atau IP publik" maxlength="253" autocomplete="off">
                </div>
                <div>
                    <label class="k-label">Port</label>
                    <input type="number" id="tPort" class="k-input" style="width:100px" min="1" max="65535" value="35554">
                </div>
                <button type="submit" class="k-btn k-btn--primary k-btn--sm">Uji</button>
            </form>
            <div id="tResult" class="hidden text-xs px-3 py-2 rounded-xl border"></div>
        </div></div>
    </div>

    <!-- Panduan -->
    <details class="k-panel"><summary class="k-panel__body cursor-pointer text-sm font-semibold">Panduan pemasangan kamera baru (sekali saja oleh Tim IT)</summary>
        <div class="k-panel__body pt-0 text-xs space-y-2" style="color:var(--k-text)">
            <ol class="list-decimal pl-5 space-y-1.5">
                <li><strong>Kamera:</strong> sambungkan ke Wi-Fi restoran. Di aplikasi kamera (mis. Tapo → Pengaturan Lanjutan → Akun Kamera) buat <em>username &amp; sandi kamera yang kuat</em> (min. 12 karakter).</li>
                <li><strong>Router restoran → DHCP / Address Reservation:</strong> kunci IP lokal kamera (mis. 192.168.1.50) agar tidak berubah.</li>
                <li><strong>Router → NAT / Port Forwarding / Virtual Server:</strong> port luar <code>35554</code> (TCP) → IP kamera port <code>554</code>. Kamera kedua: <code>35555</code> → kamera kedua port 554, dst. Jangan memakai port luar 554.</li>
                <li><strong>Cek IP publik:</strong> buka web ini dari HP/iPad di Wi-Fi restoran, lalu klik “Pakai IP perangkat saya”. Uji port <code>35554</code> di kotak “Uji port”. Bila <em>Tidak ada jawaban</em> padahal forwarding sudah benar, internet restoran memakai CGNAT: minta IP publik ke ISP (IndiHome/Biznet/dll).</li>
                <li><strong>Tambah kamera</strong> di menu Kamera &amp; Garis → pilih merek → isi IP <code>resto</code> dan port <code>35554</code>. Untuk Tapo ganti akhir alamat menjadi <code>/stream2</code> (hemat kuota ±0,5 Mbps).</li>
                <li>Dalam ±1 menit worker AI di server otomatis menyala. Atur garis pintu di menu Kamera &amp; Garis. Selesai — kasir/owner tinggal membuka web.</li>
            </ol>
            <p style="color:var(--k-text-muted)">Bila IP restoran berganti (IP dinamis), server otomatis mengikuti IP baru setelah kasir membuka web dari Wi-Fi restoran. Untuk IP tetap / DDNS router, pakai “Kunci alamat manual”.</p>
        </div>
    </details>
</div>

<script>
(function () {
    const $ = (id) => document.getElementById(id);
    const fmtTime = (ts) => ts ? new Date(ts * 1000).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) : '-';
    const ago = (ts, now) => {
        if (!ts) return '-';
        const s = Math.max(0, now - ts);
        if (s < 90) return s + ' detik lalu';
        if (s < 5400) return Math.round(s / 60) + ' menit lalu';
        if (s < 172800) return Math.round(s / 3600) + ' jam lalu';
        return Math.round(s / 86400) + ' hari lalu';
    };
    function el(tag, text, cls) {
        const e = document.createElement(tag);
        if (text !== undefined && text !== null) e.textContent = String(text);
        if (cls) e.className = cls;
        return e;
    }
    function flash(msg, ok) {
        const f = $('flash');
        f.textContent = msg;
        f.className = 'text-xs font-semibold px-3 py-2 rounded-xl border ' + (ok ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-rose-50 text-rose-800 border-rose-200');
        clearTimeout(flash._t);
        flash._t = setTimeout(() => f.classList.add('hidden'), 7000);
    }
    async function api(method, body) {
        const opt = { method, cache: 'no-store', headers: {} };
        if (body) { opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(body); }
        const res = await fetch('api/resto_link.php', opt);
        let data = {};
        try { data = await res.json(); } catch (e) {}
        if (!res.ok || data.success === false) throw new Error(data.message || ('HTTP ' + res.status));
        return data;
    }

    function render(d) {
        const st = d.status || {};
        const badge = $('stBadge');
        const map = {
            ok:      ['Terhubung', 'k-badge k-badge--success'],
            down:    ['Terputus', 'k-badge k-badge--danger'],
            unknown: ['Belum diatur', 'k-badge k-badge--warn'],
            unused:  ['Tidak ada kamera "resto"', 'k-badge k-badge--muted'],
        };
        const [label, cls] = map[st.state] || ['Belum diperiksa', 'k-badge k-badge--muted'];
        badge.textContent = label; badge.className = cls;
        $('stHost').textContent = d.host ? (d.host + (st.port ? ':' + st.port : '')) : 'IP restoran belum diketahui';
        $('stMode').textContent = d.mode === 'manual' ? 'Manual (dikunci)' : 'Otomatis';
        $('stMsg').textContent = st.message || '';
        let checked = st.checked_at ? 'Diperiksa ' + ago(st.checked_at, d.now) : '';
        if (st.state === 'ok' && st.ok_since) checked += ' · terhubung sejak ' + fmtTime(st.ok_since);
        if (st.state === 'down' && st.down_since) checked += ' · terputus sejak ' + fmtTime(st.down_since);
        $('stChecked').textContent = checked;
        $('btnAuto').classList.toggle('hidden', d.mode !== 'manual');
        $('btnMyIp').disabled = !d.my_ip;
        $('btnMyIp').textContent = d.my_ip ? `Pakai IP perangkat saya (${d.my_ip}) — saya sedang di Wi-Fi restoran` : 'IP perangkat Anda tidak terdeteksi';

        const camBody = $('camRows'); camBody.replaceChildren();
        if (!d.cameras.length) {
            const tr = el('tr'); const td = el('td', 'Belum ada kamera.'); td.colSpan = 4; tr.append(td); camBody.append(tr);
        }
        d.cameras.forEach((c) => {
            const tr = el('tr');
            const tdName = el('td'); tdName.append(el('div', c.name, 'font-semibold'));
            if (!c.is_active) tdName.append(el('span', 'nonaktif', 'k-badge k-badge--muted'));
            const tdUri = el('td'); tdUri.append(el('code', c.uri, 'text-[11px]'));
            if (c.uses_resto) tdUri.append(el('div', '→ ' + c.resolved_uri, 'text-[11px]'));
            const w = c.worker;
            const tdW = el('td');
            if (w.running) tdW.append(el('span', `Online · ${Number(w.fps).toFixed(1)} fps`, 'k-badge k-badge--success'));
            else if (w.reachable) tdW.append(el('span', w.connecting ? 'Menyambung ke kamera…' : 'Standby', 'k-badge k-badge--warn'));
            else tdW.append(el('span', 'Mati', 'k-badge k-badge--danger'));
            if (w.last_error && !w.running) tdW.append(el('div', w.last_error, 'text-[11px] mt-1'));
            const tdAct = el('td');
            const b = el('button', 'Ubah alamat', 'k-btn k-btn--secondary k-btn--sm');
            b.type = 'button';
            b.onclick = () => editUri(c);
            tdAct.append(b);
            tr.append(tdName, tdUri, tdW, tdAct);
            camBody.append(tr);
        });

        const cb = $('candRows'); cb.replaceChildren();
        if (!d.candidates.length) {
            const tr = el('tr'); const td = el('td', 'Belum ada. Minta kasir membuka web dari iPad di Wi-Fi restoran.'); td.colSpan = 3; tr.append(td); cb.append(tr);
        }
        d.candidates.forEach((c) => {
            const tr = el('tr');
            const tdIp = el('td'); tdIp.append(el('code', c.ip));
            if (c.ip === d.host) tdIp.append(el('span', ' dipakai', 'k-badge k-badge--success'));
            const tdBtn = el('td');
            const b = el('button', 'Uji', 'k-btn k-btn--secondary k-btn--sm'); b.type = 'button';
            b.onclick = () => { $('tHost').value = c.ip; if (st.port) $('tPort').value = st.port; $('formTest').requestSubmit(); };
            tdBtn.append(b);
            tr.append(tdIp, el('td', ago(c.seen, d.now)), tdBtn);
            cb.append(tr);
        });
        if (window.lucide) lucide.createIcons();
    }

    async function load() {
        try { render(await api('GET')); } catch (e) { flash('Gagal memuat: ' + e.message, false); }
    }
    async function act(body, btn) {
        if (btn) btn.disabled = true;
        try { const d = await api('POST', body); render(d); if (d.message) flash(d.message, true); }
        catch (e) { flash(e.message, false); }
        finally { if (btn) btn.disabled = false; }
    }
    async function editUri(c) {
        const v = prompt(`Alamat baru untuk "${c.name}".\nBiarkan *** untuk tetap memakai sandi lama.`, c.uri);
        if (v === null) return;
        try {
            const res = await fetch('api/cameras.php', {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'update_source', camera_id: c.id, source_uri: v.trim() }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(data.error || ('HTTP ' + res.status));
            flash(data.message, true);
            load();
        } catch (e) { flash(e.message, false); }
    }

    $('btnRefresh').onclick = function () { act({ action: 'refresh' }, this); };
    $('btnMyIp').onclick = function () { act({ action: 'use_my_ip' }, this); };
    $('btnAuto').onclick = function () { act({ action: 'set_auto' }, this); };
    $('formHost').onsubmit = function (e) {
        e.preventDefault();
        const h = $('inpHost').value.trim();
        if (h) act({ action: 'set_host', host: h }, this.querySelector('button'));
    };
    $('formTest').onsubmit = async function (e) {
        e.preventDefault();
        const box = $('tResult'), btn = this.querySelector('button');
        btn.disabled = true;
        box.className = 'text-xs px-3 py-2 rounded-xl border bg-slate-50 border-slate-200';
        box.textContent = 'Menguji dari server…';
        try {
            const d = await api('POST', { action: 'test', host: $('tHost').value.trim(), port: parseInt($('tPort').value, 10) || 0 });
            box.className = 'text-xs px-3 py-2 rounded-xl border ' + (d.ok ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-rose-50 text-rose-800 border-rose-200');
            box.textContent = `${d.host}:${d.port} — ${d.message} (${d.ms} ms)`;
        } catch (err) {
            box.className = 'text-xs px-3 py-2 rounded-xl border bg-rose-50 text-rose-800 border-rose-200';
            box.textContent = err.message;
        } finally { btn.disabled = false; }
    };

    load();
    setInterval(load, 15000);
})();
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>

<?php
/**
 * users.php — Kelola Akun Pengguna (Developer Only)
 */
define('KONTIVA_APP', true);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
$currentDev = require_role('developer');

$pageTitle = 'Kelola Akun';
include __DIR__ . '/includes/header.php';
?>

<div class="space-y-3">
    <div class="k-page-header" style="margin-bottom:0">
        <div>
            <div class="k-page-header__eyebrow">Pengguna sistem KONTIVA</div>
            <h1 class="k-page-header__title">Kelola akun</h1>
        </div>
        <div class="k-page-header__actions">
            <a href="register.php" class="k-btn k-btn--primary k-btn--sm">Daftar akun baru</a>
        </div>
    </div>

    <!-- Password Reset Modal -->
    <div id="tempPassModal" class="fixed inset-0 flex items-center justify-center z-50 hidden" style="background:rgba(0,0,0,.4)">
        <div class="k-modal max-w-sm w-full mx-4" style="padding:20px">
            <div style="margin-bottom:14px">
                <div class="k-panel__title">Password sementara</div>
                <div class="k-stat-strip__meta">Tampilkan sekali kepada pengguna</div>
            </div>
            <div id="tempPassDisplay" class="k-mono" style="font-size:17px;text-align:center;padding:12px;margin-bottom:14px;background:var(--k-bg);border:1px dashed var(--k-border);border-radius:var(--k-radius-sm);color:var(--k-primary-ink);letter-spacing:.08em"></div>
            <p class="text-xs mb-4" style="color:var(--k-text-muted)">Salin password ini sekarang. Tidak akan ditampilkan lagi setelah modal ini ditutup.</p>
            <div class="flex gap-2">
                <button onclick="navigator.clipboard?.writeText(document.getElementById('tempPassDisplay').textContent);showToast('Password disalin!','success')"
                        class="k-btn k-btn--secondary flex-1 k-btn--sm">
                    Salin
                </button>
                <button onclick="document.getElementById('tempPassModal').classList.add('hidden')"
                        class="k-btn k-btn--primary flex-1 k-btn--sm">Tutup</button>
            </div>
        </div>
    </div>

    <!-- Users Table -->
    <div class="k-panel">
        <div class="k-panel__head">
            <span id="userCount" class="k-panel__title">Memuat…</span>
        </div>
        <div class="overflow-x-auto">
            <table class="k-table">
                <thead>
                    <tr>
                        <th>Nama / Email</th>
                        <th>Username</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Login Terakhir</th>
                        <th style="text-align:right">Aksi</th>
                    </tr>
                </thead>
                <tbody id="usersBody">
                    <tr><td colspan="6" class="py-8 text-center" style="color:var(--k-text-muted)">Memuat data...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
const CSRF_TOKEN = '<?= e(csrf_token()) ?>';
const CURRENT_USER_ID = '<?= e($currentDev['id']) ?>';

async function loadUsers() {
    try {
        const res  = await fetch('/api/dev_users.php');
        const json = await res.json();
        if (!json.ok) throw new Error(json.error);

        const users = json.data;
        document.getElementById('userCount').textContent = `${users.length} pengguna terdaftar`;
        const tbody = document.getElementById('usersBody');

        if (!users.length) {
            tbody.innerHTML = `<tr><td colspan="6"><div class="k-empty"><div class="k-empty__title">Belum ada pengguna</div></div></td></tr>`;
            return;
        }

        tbody.innerHTML = users.map(u => {
            const isSelf = u.id === CURRENT_USER_ID;
            const isActive = u.is_active == 1;
            const roleLabel = { owner: 'Owner', kasir: 'Admin', developer: 'Tim IT' }[u.role] || u.role;
            const roleCell = `<span style="font-size:13px;color:var(--k-text-muted)">${roleLabel}</span>`;
            const statusBadge = isActive
                ? `<span class="k-status k-status--on"><span class="k-status__dot"></span>Aktif</span>`
                : `<span class="k-status k-status--off"><span class="k-status__dot"></span>Nonaktif</span>`;
            const lastLogin = u.last_login ? u.last_login.substring(0, 16) : '-';

            return `<tr>
                <td>
                    <div class="font-medium text-sm">${escHtml(u.full_name || u.nama_lengkap || '-')}</div>
                    <div class="text-xs" style="color:var(--k-text-muted)">${escHtml(u.email)}</div>
                    ${isSelf ? '<span class="k-stat-strip__meta">(akun Anda)</span>' : ''}
                </td>
                <td class="font-mono text-sm">${escHtml(u.username ?? '-')}</td>
                <td>${roleCell}</td>
                <td>${statusBadge}</td>
                <td class="text-xs font-mono" style="color:var(--k-text-muted)">${lastLogin}</td>
                <td>
                    <div class="flex gap-1.5 justify-end flex-wrap">
                        <!-- Toggle active -->
                        ${!isSelf ? `<button onclick="toggleActive('${u.id}', ${isActive ? 1 : 0})"
                            class="k-btn k-btn--ghost k-btn--sm">${isActive ? 'Nonaktifkan' : 'Aktifkan'}</button>` : ''}
                        <!-- Change role -->
                        ${!isSelf ? `<button onclick="changeRole('${u.id}', '${u.role}')"
                            class="k-btn k-btn--ghost k-btn--sm">Ubah peran</button>` : ''}
                        <!-- Reset password -->
                        <button onclick="resetPassword('${u.id}')"
                            class="k-btn k-btn--ghost k-btn--sm">Reset sandi</button>
                    </div>
                </td>
            </tr>`;
        }).join('');

        if (typeof lucide !== 'undefined') lucide.createIcons();
    } catch(err) {
        document.getElementById('usersBody').innerHTML =
            `<tr><td colspan="6" class="py-8 text-center text-red-600">Gagal: ${err.message}</td></tr>`;
    }
}

async function apiPost(action, extra = {}) {
    const res = await fetch('/api/dev_users.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': CSRF_TOKEN,
        },
        body: JSON.stringify({ action, ...extra }),
    });
    return res.json();
}

async function toggleActive(userId, currentActive) {
    const confirmMsg = currentActive
        ? 'Nonaktifkan akun ini? Pengguna tidak bisa login.'
        : 'Aktifkan akun ini?';
    if (!confirm(confirmMsg)) return;
    const json = await apiPost('toggle_active', { user_id: userId });
    if (json.ok) { showToast(json.message, 'success'); loadUsers(); }
    else showToast(json.error, 'error');
}

async function changeRole(userId, currentRole) {
    const cycle = { kasir: 'owner', owner: 'developer', developer: 'kasir' };
    const label = { owner: 'Owner', kasir: 'Admin', developer: 'Tim IT' };
    const newRole = cycle[currentRole] || 'kasir';
    if (!confirm(`Ubah role dari "${label[currentRole]}" menjadi "${label[newRole]}"?`)) return;
    const json = await apiPost('change_role', { user_id: userId, role: newRole });
    if (json.ok) { showToast(json.message, 'success'); loadUsers(); }
    else showToast(json.error, 'error');
}

async function resetPassword(userId) {
    if (!confirm('Reset password pengguna ini? Password lama tidak bisa dipulihkan.')) return;
    const json = await apiPost('reset_password', { user_id: userId });
    if (json.ok) {
        document.getElementById('tempPassDisplay').textContent = json.data.temp_password;
        document.getElementById('tempPassModal').classList.remove('hidden');
    } else {
        showToast(json.error, 'error');
    }
}

function escHtml(str) {
    return String(str ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

loadUsers();
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>

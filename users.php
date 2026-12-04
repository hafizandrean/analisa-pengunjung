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

<div class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h2 class="text-xl font-heading font-semibold" style="color:var(--k-text)">Kelola Akun</h2>
            <p class="text-sm mt-0.5" style="color:var(--k-text-muted)">Kelola pengguna sistem KONTIVA</p>
        </div>
        <a href="register.php" class="k-btn k-btn--primary k-btn--sm">
            <i data-lucide="user-plus" class="w-4 h-4"></i> Tambah via Undangan
        </a>
    </div>

    <!-- Password Reset Modal -->
    <div id="tempPassModal" class="fixed inset-0 flex items-center justify-center z-50 hidden" style="background:rgba(0,0,0,.4)">
        <div class="k-card k-card--lg max-w-sm w-full mx-4" style="border-color:var(--k-border)">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 rounded-xl flex items-center justify-center" style="background:var(--k-success-soft)">
                    <i data-lucide="key" class="w-5 h-5 text-green-600"></i>
                </div>
                <div>
                    <div class="font-heading font-semibold text-sm">Password Sementara</div>
                    <div class="text-xs" style="color:var(--k-text-muted)">Tampilkan sekali kepada pengguna</div>
                </div>
            </div>
            <div id="tempPassDisplay" class="font-mono text-lg font-semibold text-center py-3 rounded-xl mb-4"
                 style="background:var(--k-bg);border:2px dashed var(--k-border);color:var(--k-primary);letter-spacing:.1em"></div>
            <p class="text-xs mb-4" style="color:var(--k-text-muted)">Salin password ini sekarang. Tidak akan ditampilkan lagi setelah modal ini ditutup.</p>
            <div class="flex gap-2">
                <button onclick="navigator.clipboard?.writeText(document.getElementById('tempPassDisplay').textContent);showToast('Password disalin!','success')"
                        class="k-btn k-btn--secondary flex-1 k-btn--sm">
                    <i data-lucide="copy" class="w-4 h-4"></i> Salin
                </button>
                <button onclick="document.getElementById('tempPassModal').classList.add('hidden')"
                        class="k-btn k-btn--primary flex-1 k-btn--sm">Tutup</button>
            </div>
        </div>
    </div>

    <!-- Users Table -->
    <div class="k-card" style="padding:0;overflow:hidden">
        <div class="p-4 border-b" style="border-color:var(--k-border)">
            <span id="userCount" class="text-xs font-semibold" style="color:var(--k-text-muted)">Memuat...</span>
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
            tbody.innerHTML = `<tr><td colspan="6"><div class="k-empty"><p class="k-empty__title">Belum ada pengguna</p></div></td></tr>`;
            return;
        }

        tbody.innerHTML = users.map(u => {
            const isSelf = u.id === CURRENT_USER_ID;
            const isActive = u.is_active == 1;
            const roleLabel = { owner: 'Owner', kasir: 'Admin', developer: 'Tim IT' }[u.role] || u.role;
            const roleBadge = `<span class="k-role-badge k-role-badge--${u.role}">${roleLabel}</span>`;
            const statusBadge = isActive
                ? `<span class="k-badge k-badge--success">Aktif</span>`
                : `<span class="k-badge k-badge--muted">Nonaktif</span>`;
            const lastLogin = u.last_login ? u.last_login.substring(0, 16) : '-';

            return `<tr>
                <td>
                    <div class="font-medium text-sm">${escHtml(u.full_name || u.nama_lengkap || '-')}</div>
                    <div class="text-xs" style="color:var(--k-text-muted)">${escHtml(u.email)}</div>
                    ${isSelf ? '<span class="k-badge k-badge--info">Anda</span>' : ''}
                </td>
                <td class="font-mono text-sm">${escHtml(u.username ?? '-')}</td>
                <td>${roleBadge}</td>
                <td>${statusBadge}</td>
                <td class="text-xs font-mono" style="color:var(--k-text-muted)">${lastLogin}</td>
                <td>
                    <div class="flex gap-1.5 justify-end flex-wrap">
                        <!-- Toggle active -->
                        ${!isSelf ? `<button onclick="toggleActive('${u.id}', ${isActive ? 1 : 0})"
                            class="k-btn k-btn--sm ${isActive ? 'k-btn--secondary' : 'k-btn--primary'}"
                            title="${isActive ? 'Nonaktifkan' : 'Aktifkan'}">
                            <i data-lucide="${isActive ? 'user-x' : 'user-check'}" class="w-3.5 h-3.5"></i>
                        </button>` : ''}
                        <!-- Change role -->
                        ${!isSelf ? `<button onclick="changeRole('${u.id}', '${u.role}')"
                            class="k-btn k-btn--secondary k-btn--sm" title="Ubah Role">
                            <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
                        </button>` : ''}
                        <!-- Reset password -->
                        <button onclick="resetPassword('${u.id}')"
                            class="k-btn k-btn--secondary k-btn--sm" title="Reset Password">
                            <i data-lucide="key" class="w-3.5 h-3.5"></i>
                        </button>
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

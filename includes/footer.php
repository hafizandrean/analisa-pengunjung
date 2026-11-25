        </main><!-- /k-page -->

        <!-- Footer -->
        <footer class="mt-auto py-4 px-6 text-xs flex flex-col sm:flex-row items-center justify-between gap-2"
                style="background:var(--k-surface);border-top:1px solid var(--k-border);color:var(--k-text-muted)">
            <div>
                © <?= date('Y') ?> <strong style="color:var(--k-text)"><?= e(getSetting('restaurant_name', 'Ayam Bang Jungko')) ?></strong>
                &bull; KONTIVA — Sistem Analitik Pengunjung
            </div>
            <div class="flex items-center gap-2">
                <span class="inline-block w-1.5 h-1.5 rounded-full bg-green-500"></span>
                <span>Data tersimpan aman • Privasi UU PDP No. 27/2022</span>
            </div>
        </footer>
    </div><!-- /k-content -->

    <!-- ===== BOTTOM NAVIGATION (Mobile) ===== -->
    <nav class="k-bottom-nav" role="navigation" aria-label="Navigasi bawah">
        <div class="k-bottom-nav__items">
            <?php
            $userRole    = $_SESSION['user']['role'] ?? 'owner';
            $currentPage = basename($_SERVER['PHP_SELF']);
            $ownerBN = [
                ['href'=>'index.php','icon'=>'layout-dashboard','label'=>'Dashboard'],
                ['href'=>'analytics.php','icon'=>'bar-chart-3','label'=>'Analitik'],
                ['href'=>'history.php','icon'=>'history','label'=>'Riwayat'],
                ['href'=>'profile.php','icon'=>'user-circle','label'=>'Profil'],
            ];
            $devBN = [
                ['href'=>'index.php','icon'=>'layout-dashboard','label'=>'Dashboard'],
                ['href'=>'system.php','icon'=>'activity','label'=>'Sistem'],
                ['href'=>'logs.php','icon'=>'file-text','label'=>'Log'],
                ['href'=>'users.php','icon'=>'users','label'=>'Akun'],
            ];
            $bnItems = $userRole === 'developer' ? $devBN : $ownerBN;
            foreach ($bnItems as $bn):
            ?>
            <a href="<?= e($bn['href']) ?>"
               class="k-bottom-nav__item <?= $currentPage === $bn['href'] ? 'active' : '' ?>"
               <?= $currentPage === $bn['href'] ? 'aria-current="page"' : '' ?>>
                <i data-lucide="<?= $bn['icon'] ?>" aria-hidden="true"></i>
                <span><?= e($bn['label']) ?></span>
            </a>
            <?php endforeach; ?>
        </div>
    </nav>

    <!-- Toast Container -->
    <div class="k-toast-container" id="kToastContainer" aria-live="polite" aria-atomic="false"></div>

    <!-- Scripts -->
    <script>
    // ---- Real-time clock ----
    (function() {
        const tz = '<?= e(getSetting('timezone', 'Asia/Jakarta')) ?>';
        const h12 = <?= getSetting('time_format','24') === '12' ? 'true' : 'false' ?>;
        function updateClock() {
            const el = document.getElementById('topbarClock');
            if (!el) return;
            try {
                el.textContent = new Date().toLocaleTimeString('id-ID', {
                    timeZone: tz, hour12: h12,
                    hour: '2-digit', minute: '2-digit', second: '2-digit'
                });
            } catch(e) {
                el.textContent = new Date().toTimeString().slice(0,8);
            }
        }
        setInterval(updateClock, 1000);
        updateClock();
    })();

    // ---- Toast helper (global) ----
    function showToast(message, type = 'info', duration = 3500) {
        const container = document.getElementById('kToastContainer');
        if (!container) return;
        const icons = { success: 'check-circle', warn: 'alert-triangle', error: 'x-circle', info: 'info' };
        const toast = document.createElement('div');
        toast.className = `k-toast k-toast--${type}`;
        toast.innerHTML = `<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><use href="#icon-${icons[type] || 'info'}"/></svg><span>${message}</span>`;
        // Simple close
        toast.style.cursor = 'pointer';
        toast.onclick = () => toast.remove();
        container.appendChild(toast);
        setTimeout(() => toast.remove(), duration);
    }

    // ---- Lucide icons ----
    if (typeof lucide !== 'undefined') lucide.createIcons();

    // ---- Page Visibility: hentikan polling saat tab tidak aktif ----
    window._pageVisible = !document.hidden;
    document.addEventListener('visibilitychange', () => {
        window._pageVisible = !document.hidden;
    });
    </script>
</body>
</html>

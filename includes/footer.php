        </main><!-- /k-page -->

        <!-- Footer -->
        <footer class="mt-auto py-4 px-6 text-xs flex flex-col sm:flex-row items-center justify-between gap-2"
                style="background:var(--k-surface);border-top:1px solid var(--k-border);color:var(--k-text-muted)">
            <div>
                © <?= date('Y') ?> <strong style="color:var(--k-text)"><?= e(getSetting('restaurant_name', 'Ayam Bang Jungko')) ?></strong>
                &bull; KONTIVA — Sistem Analitik Pengunjung
            </div>
            <div class="flex items-center gap-2">
                <span class="k-status__dot" style="background:var(--k-success)"></span>
                <span>Data tersimpan aman • Privasi UU PDP No. 27/2022</span>
            </div>
        </footer>
    </div><!-- /k-content -->

    <!-- ===== BOTTOM NAVIGATION (Mobile) ===== -->
    <nav class="k-bottom-nav" role="navigation" aria-label="Navigasi bawah">
        <div class="k-bottom-nav__items">
            <?php
            $currentPage = basename($_SERVER['PHP_SELF']);
            $bnItems = $bottomNavItems ?? [
                ['href'=>'index.php','icon'=>'layout-dashboard','label'=>'Dashboard'],
                ['href'=>'history.php','icon'=>'history','label'=>'Riwayat'],
                ['href'=>'settings.php','icon'=>'settings','label'=>'Pengaturan'],
            ];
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

    <!-- Vendor: GSAP + ScrollTrigger + Lenis (file dist dari node_modules, tanpa bundler) -->
    <script src="/node_modules/gsap/dist/gsap.min.js"></script>
    <script src="/node_modules/gsap/dist/ScrollTrigger.min.js"></script>
    <script src="/node_modules/lenis/dist/lenis.min.js"></script>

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

    // ---- Token tema untuk grafik (Chart.js tidak bisa memakai var() langsung) ----
    window.kTheme = function() {
        const s = getComputedStyle(document.documentElement);
        const v = n => s.getPropertyValue(n).trim();
        return {
            in: v('--k-chart-in'), out: v('--k-chart-out'), grid: v('--k-chart-grid'),
            text: v('--k-text'), muted: v('--k-text-muted'), accent: v('--k-primary-ink'),
            surface: v('--k-surface')
        };
    };

    // ---- Toast helper (global) ----
    function showToast(message, type = 'info', duration = 3500) {
        const container = document.getElementById('kToastContainer');
        if (!container) return;
        const icons = {
            success: '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>',
            warn: '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
            error: '<circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/>',
            info: '<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>'
        };
        const toast = document.createElement('div');
        toast.className = `k-toast k-toast--${type}`;
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('width', '16');
        svg.setAttribute('height', '16');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('fill', 'none');
        svg.setAttribute('stroke', 'currentColor');
        svg.setAttribute('stroke-width', '2');
        svg.setAttribute('stroke-linecap', 'round');
        svg.setAttribute('stroke-linejoin', 'round');
        svg.innerHTML = icons[type] || icons.info;
        const span = document.createElement('span');
        span.textContent = String(message ?? '');
        toast.appendChild(svg);
        toast.appendChild(span);
        toast.style.cursor = 'pointer';
        toast.onclick = () => toast.remove();
        container.appendChild(toast);
        setTimeout(() => toast.remove(), duration);
    }

    // ---- Sidebar: satu tombol di kanan atas sidebar (desktop = rail, mobile = tutup drawer),
    //      satu hamburger di topbar yang hanya tampil saat sidebar jadi drawer. ----
    (function() {
        const root     = document.documentElement;
        const body     = document.body;
        const toggle   = document.getElementById('kSidebarToggle');   // di dalam sidebar
        const menu     = document.getElementById('kNavToggle');       // topbar, mobile
        const backdrop = document.getElementById('kSidebarBackdrop');
        if (!toggle) return;

        const isMobile = () => window.innerWidth < 1024;
        const sync = () => {
            const open = isMobile() ? body.classList.contains('k-nav-open') : !root.classList.contains('k-rail');
            toggle.setAttribute('aria-expanded', String(open));
            toggle.setAttribute('aria-label', open ? 'Tutup sidebar' : 'Buka sidebar');
            if (menu) {
                menu.setAttribute('aria-expanded', String(body.classList.contains('k-nav-open')));
                menu.setAttribute('aria-label', body.classList.contains('k-nav-open') ? 'Tutup menu' : 'Buka menu');
            }
        };

        function flip() {
            if (isMobile()) {
                body.classList.toggle('k-nav-open');
            } else {
                const rail = root.classList.toggle('k-rail');
                try { localStorage.setItem('kontiva-sidebar', rail ? 'rail' : 'full'); } catch (e) {}
            }
            sync();
        }

        toggle.addEventListener('click', flip);
        if (menu) menu.addEventListener('click', flip);
        if (backdrop) backdrop.addEventListener('click', flip);

        // Esc menutup drawer mobile
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape' && isMobile() && body.classList.contains('k-nav-open')) flip();
        });

        // Resize melewati breakpoint: bersihkan state milik mode lain
        let wasMobile = isMobile();
        window.addEventListener('resize', () => {
            const nowMobile = isMobile();
            if (nowMobile !== wasMobile) {
                (nowMobile ? root : body).classList.remove('k-rail', 'k-nav-open');
                wasMobile = nowMobile;
            }
            sync();
        });

        sync();
    })();

    // ---- Lenis smooth scroll (SATU instance untuk seluruh aplikasi) ----
    // Sinkron ScrollTrigger sesuai dokumentasi Lenis. Sidebar & topbar fixed tidak terpengaruh.
    (function() {
        if (typeof Lenis === 'undefined' || typeof gsap === 'undefined') return;
        // Hormati prefers-reduced-motion: pakai scroll native.
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

        const lenis = new Lenis({ autoRaf: false });
        window.kLenis = lenis;

        if (typeof ScrollTrigger !== 'undefined') {
            gsap.registerPlugin(ScrollTrigger);
            lenis.on('scroll', ScrollTrigger.update);
        }
        gsap.ticker.add(t => lenis.raf(t * 1000));
        gsap.ticker.lagSmoothing(0);
    })();

    // ---- GSAP + ScrollTrigger: judul per kata & kartu masuk bertahap ----
    // Tanpa CSS opacity:0 → konten tetap terlihat kalau JS/GSAP gagal dimuat.
    (function() {
        if (typeof gsap === 'undefined' || typeof ScrollTrigger === 'undefined') return;
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

        gsap.registerPlugin(ScrollTrigger);

        // 1) Judul halaman: pecah per kata (splitter sendiri, bukan SplitText)
        const title = document.querySelector('#kMain h2');
        if (title && !title.children.length) {
            const text = title.textContent.trim();
            const words = text.split(/\s+/);
            title.setAttribute('aria-label', text);
            title.textContent = '';
            words.forEach((word, i) => {
                const span = document.createElement('span');
                span.className = 'k-word';
                span.textContent = word;
                span.setAttribute('aria-hidden', 'true');
                title.appendChild(span);
                if (i < words.length - 1) title.appendChild(document.createTextNode(' '));
            });
            gsap.from(title.querySelectorAll('.k-word'), {
                y: 14, opacity: 0, duration: .5, ease: 'power2.out', stagger: .045,
                scrollTrigger: { trigger: title, start: 'top 92%', once: true }
            });
        }

        // 2) Kartu: fade + naik sedikit, bertahap (stagger) saat masuk viewport.
        //    Elemen tersembunyi (modal tertutup) dilewati.
        //    Set awal hanya dijalankan bila GSAP ada → tanpa JS konten tetap terlihat.
        const cards = Array.from(document.querySelectorAll('#kMain .k-card, #kMain .k-stat'))
            .filter(el => el.offsetParent !== null);

        if (cards.length) {
            gsap.set(cards, { y: 12, opacity: 0 });
            ScrollTrigger.batch(cards, {
                start: 'top 92%',
                once: true,
                onEnter: batch => gsap.to(batch, {
                    y: 0, opacity: 1, duration: .45, ease: 'power2.out', stagger: .06, overwrite: true
                })
            });
        }
    })();

    // ---- Tema terang/gelap ----
    (function() {
        const root   = document.documentElement;
        const toggle = document.getElementById('kThemeToggle');
        const mq     = window.matchMedia('(prefers-color-scheme: dark)');

        function apply(theme, persist) {
            root.dataset.theme = theme;
            if (persist) { try { localStorage.setItem('kontiva-theme', theme); } catch (e) {} }
            if (toggle) toggle.setAttribute('aria-pressed', String(theme === 'dark'));
            // Grafik menggambar ulang saat tema berubah
            window.dispatchEvent(new CustomEvent('kontiva:themechange', { detail: { theme } }));
        }

        if (toggle) toggle.addEventListener('click', () => {
            apply(root.dataset.theme === 'dark' ? 'light' : 'dark', true);
        });

        // Ikut selera OS selama pengguna belum memilih sendiri
        mq.addEventListener('change', e => {
            let saved = null;
            try { saved = localStorage.getItem('kontiva-theme'); } catch (err) {}
            if (!saved) apply(e.matches ? 'dark' : 'light', false);
        });

        apply(root.dataset.theme === 'dark' ? 'dark' : 'light', false);
    })();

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

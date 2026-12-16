<?php
/**
 * includes/theme_boot.php — Terapkan tema sebelum paint (anti-flash).
 * Aturan: pilihan tersimpan → selera OS → terang.
 * Mode cetak selalu terang (lihat @media print di kontiva.css).
 */
?>
<script>
(function () {
    try {
        var saved = localStorage.getItem('kontiva-theme');
        var dark = saved ? saved === 'dark'
            : window.matchMedia('(prefers-color-scheme: dark)').matches;
        document.documentElement.dataset.theme = dark ? 'dark' : 'light';
    } catch (e) {
        document.documentElement.dataset.theme = 'light';
    }
})();
</script>

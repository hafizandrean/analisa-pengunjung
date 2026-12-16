<?php
/**
 * includes/art_counting_line.php — ornamen khas KONTIVA: garis hitung.
 *
 * Satu garis putus-putus horizontal = ambang pintu. Titik berongga di atasnya
 * belum lewat; titik terisi di bawahnya sudah lewat; chevron kecil = arah.
 * Dekoratif (aria-hidden), warna ikut currentColor → jalan di mode terang & gelap.
 *
 * Pemakaian:  $clClass = 'auth__art';  include __DIR__ . '/art_counting_line.php';
 */
$clClass = $clClass ?? '';
?>
<svg class="cl <?= htmlspecialchars($clClass, ENT_QUOTES, 'UTF-8') ?>" viewBox="0 0 640 420" preserveAspectRatio="xMidYMid slice"
     fill="none" aria-hidden="true" focusable="false">
    <!-- garis hitung (ambang pintu) -->
    <line class="cl__axis" x1="-40" y1="210" x2="680" y2="210"/>

    <!-- bergeser 40px per loop, jarak antar titik 40px → sambung tanpa lompatan -->
    <g class="cl__drift">
        <?php for ($x = -80; $x <= 720; $x += 40): ?>
            <?php $n = (int) (($x + 80) / 40); ?>
            <!-- belum lewat: berongga, di atas garis -->
            <circle class="cl__dot cl__dot--hollow" cx="<?= $x ?>"
                    cy="184" r="<?= $n % 4 === 0 ? 5 : 3.5 ?>"/>
            <!-- sudah lewat: terisi, di bawah garis -->
            <circle class="cl__dot cl__dot--solid" cx="<?= $x + 20 ?>"
                    cy="238" r="<?= $n % 4 === 2 ? 5 : 3.5 ?>"/>
        <?php endfor; ?>
    </g>

    <!-- chevron arah: masuk (atas) dan keluar (bawah) -->
    <g class="cl__chev">
        <?php for ($x = 20; $x <= 620; $x += 200): ?>
            <path d="M <?= $x ?> 140 l 7 7 l -7 7"/>
            <path d="M <?= $x + 100 ?> 288 l 7 7 l -7 7" class="cl__chev--out"/>
        <?php endfor; ?>
    </g>
</svg>

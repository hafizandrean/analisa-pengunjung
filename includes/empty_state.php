<?php
/**
 * includes/empty_state.php — keadaan kosong yang sama di semua halaman.
 *
 * Pemanggil boleh mengisi: $emptyTitle, $emptySub.
 * Ornamennya garis hitung kecil (lihat art_counting_line.php).
 */
$emptyTitle = $emptyTitle ?? 'Belum ada yang melintas hari ini.';
$emptySub   = $emptySub   ?? '';
?>
<div class="k-empty">
    <div class="k-empty__art-wrap">
        <?php $clClass = 'k-empty__art'; include __DIR__ . '/art_counting_line.php'; unset($clClass); ?>
    </div>
    <div class="k-empty__title"><?= htmlspecialchars($emptyTitle, ENT_QUOTES, 'UTF-8') ?></div>
    <?php if ($emptySub !== ''): ?>
    <div class="k-empty__sub"><?= htmlspecialchars($emptySub, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
</div>

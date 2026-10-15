<?php
$items = array_values(array_filter($s['items'] ?? [], fn($i) => !empty($i['text'])));
if (!$items) { return; }
$speed = ['slow' => 60, 'normal' => 40, 'fast' => 24][$s['speed'] ?? 'normal'] ?? 40;
$speed = max(14, (int)round($speed * max(1, count($items) / 6)));
$group = function () use ($items): string {
    $h = '';
    foreach ($items as $it) {
        $h .= '<span class="marquee-item">' . (!empty($it['icon']) ? icon($it['icon'], 22) : '') . e($it['text']) . '</span><span class="marquee-sep" aria-hidden="true"></span>';
    }
    return $h;
};
?>
<section id="<?= e($section_id) ?>" class="marquee marquee-fade<?= ($s['style'] ?? '') === 'large' ? ' marquee-large' : '' ?> <?= e(section_bg($s)) ?>" aria-label="<?= e(implode(', ', array_column($items, 'text'))) ?>">
  <div class="marquee-viewport">
  <div class="marquee-track" style="--speed:<?= $speed ?>s<?= ($s['direction'] ?? '') === 'right' ? ';animation-direction:reverse' : '' ?>">
    <div class="marquee-group"><?= $group() ?></div>
    <div class="marquee-group" aria-hidden="true"><?= $group() ?></div>
  </div>
  </div>
</section>

<?php
$text = trim((string)($s['text'] ?? ''));
if ($text === '') { return; }
// split into words server-side; *highlighted* parts keep their accent colour, punctuation stays attached
if (substr_count($text, '*') % 2) { $text = str_replace('*', '', $text); } // unbalanced marker: show plain text
$words = [];
$mark = false;
foreach (preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) as $token) {
    $html = '';
    foreach (preg_split('/(\*)/u', $token, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $part) {
        if ($part === '*') { $mark = !$mark; continue; }
        $html .= $mark ? '<span class="tf-hl">' . e($part) . '</span>' : e($part);
    }
    if ($html !== '') { $words[] = $html; }
}
$n = count($words);
$align = ($s['align'] ?? '') === 'center' ? 'center' : 'left';
?>
<section id="<?= e($section_id) ?>" class="section textfill tf-<?= e($align) ?><?= ($s['size'] ?? '') === 'large' ? ' tf-large' : '' ?> <?= e(section_bg($s)) ?>">
  <div class="container">
    <?php if (!empty($s['eyebrow'])): ?><span class="eyebrow reveal"><?= e($s['eyebrow']) ?></span><?php endif; ?>
    <p class="tf-text" style="--n:<?= $n ?>"><?php foreach ($words as $i => $w): ?><span class="tf-w" style="--i:<?= $i ?>"><?= $w ?></span> <?php endforeach; ?></p>
    <?php if (!empty($s['caption']) || !empty($s['button_text'])): ?>
    <div class="tf-foot reveal">
      <?php if (!empty($s['caption'])): ?><span class="tf-caption"><?= e($s['caption']) ?></span><?php endif; ?>
      <?php if (!empty($s['button_text'])): ?><a class="btn btn-outline" href="<?= e(url($s['button_url'] ?? '#')) ?>"><?= e($s['button_text']) ?><?= icon('arrow', 18) ?></a><?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
</section>

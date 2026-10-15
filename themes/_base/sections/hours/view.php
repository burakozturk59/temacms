<section id="<?= e($section_id) ?>" class="section hours <?= e(section_bg($s)) ?>">
  <div class="container split">
    <?php if (!empty($s['image'])): ?><div class="split-media reveal"><?= img_tag($s['image'], '', '(max-width: 860px) 100vw, 45vw', ['class' => 'img-main']) ?></div><?php endif; ?>
    <div class="split-content reveal">
      <?php if (!empty($s['eyebrow'])): ?><span class="eyebrow"><?= e($s['eyebrow']) ?></span><?php endif; ?>
      <?php if (!empty($s['title'])): ?><h2><?= e($s['title']) ?></h2><?php endif; ?>
      <?php if (!empty($s['text'])): ?><p class="lead"><?= nl2br(e($s['text'])) ?></p><?php endif; ?>
      <table class="hours-table">
        <?php foreach ($s['rows'] ?? [] as $r): ?><tr><th><?= e($r['day'] ?? '') ?></th><td class="<?= stripos($r['hours'] ?? '', 'kapalı') !== false ? 'closed' : '' ?>"><?= e($r['hours'] ?? '') ?></td></tr><?php endforeach; ?>
      </table>
    </div>
  </div>
</section>

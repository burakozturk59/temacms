<section id="<?= e($section_id) ?>" class="section features features-<?= e($s['style'] ?? 'cards') ?> <?= e(section_bg($s)) ?>">
  <div class="container">
    <?= section_head($s) ?>
    <div class="card-grid cols-<?= (int)($s['columns'] ?? 3) ?>">
      <?php foreach ($s['items'] ?? [] as $it): $tag = !empty($it['url']) ? 'a' : 'div'; ?>
        <<?= $tag ?> class="feature reveal"<?= $tag === 'a' ? ' href="' . e(url($it['url'])) . '"' : '' ?>>
          <?php if (!empty($it['image'])): ?><div class="feature-img"><?= img_tag($it['image'], '', '(max-width: 860px) 100vw, 40vw') ?></div>
          <?php elseif (!empty($it['icon'])): ?><span class="feature-icon"><?= icon($it['icon'], 26) ?></span><?php endif; ?>
          <div>
            <h3><?= e($it['title'] ?? '') ?></h3>
            <?php if (!empty($it['text'])): ?><p><?= nl2br(e($it['text'])) ?></p><?php endif; ?>
          </div>
        </<?= $tag ?>>
      <?php endforeach; ?>
    </div>
  </div>
</section>

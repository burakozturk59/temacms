<section id="<?= e($section_id) ?>" class="section steps <?= e(section_bg($s)) ?>">
  <div class="container">
    <?= section_head($s) ?>
    <ol class="steps-grid">
      <?php foreach ($s['items'] ?? [] as $i => $st): ?>
        <li class="step reveal"><span class="step-no"><?= str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT) ?></span><h3><?= e($st['title'] ?? '') ?></h3><p><?= e($st['text'] ?? '') ?></p></li>
      <?php endforeach; ?>
    </ol>
  </div>
</section>

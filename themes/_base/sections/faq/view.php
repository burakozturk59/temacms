<?php $faq = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => ['@type' => 'Question', 'name' => $q['question'] ?? '', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q['answer'] ?? '']], $s['items'] ?? [])]; ?>
<section id="<?= e($section_id) ?>" class="section faq <?= e(section_bg($s)) ?>">
  <div class="container narrow">
    <?= section_head($s) ?>
    <div class="faq-list">
      <?php foreach ($s['items'] ?? [] as $i => $q): ?>
        <details class="faq-item reveal"<?= $i === 0 ? ' open' : '' ?>>
          <summary><?= e($q['question'] ?? '') ?><span class="faq-icon">+</span></summary>
          <div class="faq-answer"><?= nl2br(e($q['answer'] ?? '')) ?></div>
        </details>
      <?php endforeach; ?>
    </div>
  </div>
  <script type="application/ld+json"><?= json_encode($faq, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
</section>

<?php /** @var array $revisions @var ?array $loaded @var string $base */ ?>
<?php if ($revisions): ?>
<details class="seo-box history-box">
  <summary>Sürüm geçmişi <span class="muted">(<?= count($revisions) ?>)</span></summary>
  <ul class="history-list">
    <?php foreach ($revisions as $i => $r): $cur = $loaded && (int)$loaded['id'] === (int)$r['id']; ?>
      <li class="<?= $cur ? 'is-current' : '' ?>">
        <span>
          <strong><?= $r['autosave'] ? 'Otomatik taslak' : ($i === ($revisions[0]['autosave'] ? 1 : 0) ? 'Son kayıt' : 'Kayıt') ?></strong>
          <small><?= e(date('d.m.Y H:i', strtotime($r['created_at']))) ?><?= $r['user'] ? ' · ' . e($r['user']) : '' ?></small>
        </span>
        <?php if (!$cur): ?><a class="btn btn-sm btn-ghost" href="<?= e($base) ?>?revision=<?= (int)$r['id'] ?>">Yükle</a><?php else: ?><span class="badge">Açık</span><?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
  <p class="help">Bir sürümü yüklemek hiçbir şeyi silmez; Kaydet'e basana kadar site değişmez.</p>
</details>
<?php endif; ?>

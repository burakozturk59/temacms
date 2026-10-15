<?php /** @var ?array $loaded @var ?array $pending @var string $base current editor URL */ ?>
<?php if ($loaded): ?>
  <div class="alert alert-info notice-row">
    <span><strong><?= e(date('d.m.Y H:i', strtotime($loaded['created_at']))) ?></strong> tarihli <?= $loaded['autosave'] ? 'otomatik taslak' : 'sürüm' ?> düzenleyiciye yüklendi. Beğendiyseniz <strong>Kaydet</strong>'e basın; henüz hiçbir şey değişmedi.</span>
    <a class="btn btn-sm btn-ghost" href="<?= e($base) ?>">Güncel sürüme dön</a>
  </div>
<?php elseif ($pending): ?>
  <div class="alert alert-warn notice-row" data-dismissable>
    <span>Bu sayfada <strong><?= e(date('d.m.Y H:i', strtotime($pending['created_at']))) ?></strong> tarihli kaydedilmemiş bir taslak var.</span>
    <span><a class="btn btn-sm btn-primary" href="<?= e($base) ?>?revision=<?= (int)$pending['id'] ?>">Taslağı yükle</a> <button type="button" class="btn btn-sm btn-ghost" data-dismiss>Yok say</button></span>
  </div>
<?php endif; ?>

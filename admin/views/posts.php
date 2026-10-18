<?php /** @var array $rows */ ?>
<div class="toolbar"><p class="muted">Yazılar /blog adresinde yayınlanır; RSS: /blog/feed.xml</p><span><a class="btn btn-ghost" href="<?= e(url('blog')) ?>" target="_blank">Blogu gör ↗</a> <a class="btn btn-primary" href="<?= e(admin_url('posts/new')) ?>">+ Yeni yazı</a></span></div>
<div class="card table-card">
<?php if (!$rows): ?>
  <div class="empty"><p><strong>Henüz yazı yok.</strong></p><p>Düzenli yazılar sitenizin Google'da bulunmasına yardım eder. Menüye <code>/blog</code> bağlantısı ekleyebilir, sayfalara "Son blog yazıları" bölümünü koyabilirsiniz.</p></div>
<?php else: ?>
<table class="table">
  <thead><tr><th>Başlık</th><th>Durum</th><th>Yayın tarihi</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): $future = $r['status'] === 'published' && $r['published_at'] > date('Y-m-d H:i:s'); ?>
    <tr>
      <td><a class="strong" href="<?= e(admin_url('posts/edit/' . $r['id'])) ?>"><?= e($r['title']) ?></a><br><small class="muted">/blog/<?= e($r['slug']) ?></small></td>
      <td><span class="badge<?= $r['status'] === 'published' && !$future ? ' badge-ok' : ' badge-muted' ?>"><?= $r['status'] === 'draft' ? 'Taslak' : ($future ? 'Zamanlandı' : 'Yayında') ?></span></td>
      <td class="muted nowrap"><?= e(date('d.m.Y H:i', strtotime($r['published_at']))) ?></td>
      <td class="right nowrap">
        <a class="btn btn-sm btn-ghost" href="<?= e(url('blog/' . $r['slug']) . '?preview=1') ?>" target="_blank">Önizle</a>
        <form method="post" action="<?= e(admin_url('posts/delete/' . $r['id'])) ?>" class="inline" data-confirm="Yazı silinsin mi?"><?= csrf_field() ?><button class="btn btn-sm btn-danger">Sil</button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
</div>

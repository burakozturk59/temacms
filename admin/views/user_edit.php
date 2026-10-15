<?php /** @var array $u @var array $errors @var bool $self */ ?>
<?php foreach ($errors as $er): ?><div class="alert alert-error"><?= e($er) ?></div><?php endforeach; ?>
<form method="post" class="card narrow">
  <?= csrf_field() ?>
  <div class="fields-grid">
    <div class="field"><label>Ad soyad</label><input name="name" value="<?= e($u['name']) ?>" required></div>
    <div class="field"><label>E-posta</label><input name="email" type="email" value="<?= e($u['email']) ?>" required autocomplete="off"></div>
    <?php if (!$self): ?>
    <div class="field"><label>Rol</label><select name="role"><option value="editor" <?= $u['role'] === 'editor' ? 'selected' : '' ?>>Editör</option><option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>Yönetici</option></select></div>
    <?php else: ?>
    <div class="field"><label>Mevcut şifre</label><input name="current_password" type="password" autocomplete="current-password"><small class="help">Şifre değiştirirken gerekli.</small></div>
    <?php endif; ?>
    <div class="field"><label><?= $u['id'] ? 'Yeni şifre' : 'Şifre' ?></label><input name="password" type="password" minlength="10" <?= $u['id'] ? '' : 'required' ?> autocomplete="new-password"><small class="help"><?= $u['id'] ? 'Değiştirmek istemiyorsanız boş bırakın. ' : '' ?>En az 10 karakter, harf ve rakam.</small></div>
  </div>
  <div class="actions"><?php if (!$self): ?><a class="btn btn-ghost" href="<?= e(admin_url('users')) ?>">Vazgeç</a><?php endif; ?><button class="btn btn-primary">Kaydet</button></div>
</form>

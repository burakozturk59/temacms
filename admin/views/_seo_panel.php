<?php
/** Live SEO panel for the page/item editor sidebar.
 *  @var string $kind page|item  @var int $id  @var string $collection  @var array $seo (stored seo JSON) */
$focus = (string)($seo['focus'] ?? '');
?>
<div class="seo-panel" data-seo-panel data-kind="<?= e($kind) ?>" data-id="<?= (int)$id ?>" data-collection="<?= e($collection ?? '') ?>" data-url="<?= e(admin_url('seo/analyze')) ?>">
  <div class="seo-head">
    <div class="seo-ring" data-seo-ring style="--p:<?= (int)($seo['score'] ?? 0) ?>"><span data-seo-score><?= isset($seo['score']) ? (int)$seo['score'] : '—' ?></span></div>
    <div class="seo-head-text">
      <strong>SEO puanı</strong>
      <small data-seo-summary>Hesaplanıyor…</small>
    </div>
  </div>
  <div class="field">
    <label for="seo-focus">Odak anahtar kelime</label>
    <input id="seo-focus" name="seo[focus]" value="<?= e($focus) ?>" placeholder="örn. kadıköy çiçekçi" autocomplete="off">
    <small class="help">Bu sayfanın Google'da çıkmasını istediğiniz arama.</small>
  </div>
  <div class="seo-tabs" role="tablist">
    <button type="button" class="on" data-seo-tab="checks">Kontroller</button>
    <button type="button" data-seo-tab="serp">Google</button>
    <button type="button" data-seo-tab="social">Paylaşım</button>
  </div>
  <div class="seo-pane" data-seo-pane="checks"><div data-seo-checks><p class="muted small">Analiz ediliyor…</p></div></div>
  <div class="seo-pane" data-seo-pane="serp" hidden>
    <div class="serp-toggle"><button type="button" class="on" data-serp-mode="mobile">Mobil</button><button type="button" data-serp-mode="desktop">Masaüstü</button></div>
    <div class="serp-card serp-mobile" data-serp>
      <div class="serp-site"><span class="serp-fav"></span><span><b data-serp-site></b><small data-serp-url></small></span></div>
      <div class="serp-title" data-serp-title></div>
      <div class="serp-desc" data-serp-desc></div>
    </div>
  </div>
  <div class="seo-pane" data-seo-pane="social" hidden>
    <div class="og-card">
      <div class="og-img" data-og-img><span>Görsel yok</span></div>
      <div class="og-body"><small data-og-host></small><strong data-og-title></strong><p data-og-desc></p></div>
    </div>
    <p class="help">WhatsApp, Facebook ve X'te bağlantı paylaşıldığında böyle görünür.</p>
  </div>
</div>

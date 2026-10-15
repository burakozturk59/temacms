<?php
declare(strict_types=1);

/**
 * KVKK / cookie consent. Analytics tags are emitted as inert <script type="text/plain" data-consent="analytics">
 * and only activated in the browser after the visitor accepts analytics cookies.
 * Choice is stored in the tp_consent cookie: "all" | "necessary".
 */
final class Privacy
{
    public static function bannerEnabled(): bool
    {
        return setting('cookie_banner', '1') === '1' && !DemoPreview::active();
    }

    public static function formConsent(): bool
    {
        return setting('form_consent', '1') === '1';
    }

    public static function privacyUrl(): string
    {
        return (string)setting('privacy_url', '');
    }

    /** Wrap an analytics <script> so it only runs after consent. */
    public static function gate(string $html): string
    {
        if (!self::bannerEnabled()) {
            return $html;
        }
        // external: <script async src="X"></script>  ->  <script type="text/plain" data-consent="analytics" data-src="X"></script>
        $html = preg_replace('#<script async src="([^"]+)"></script>#', '<script type="text/plain" data-consent="analytics" data-src="$1"></script>', $html);
        return (string)preg_replace('#<script>(?!</script>)#', '<script type="text/plain" data-consent="analytics">', (string)$html);
    }

    public static function banner(): string
    {
        if (!self::bannerEnabled()) {
            return '';
        }
        $title = trim((string)setting('cookie_title', '')) ?: 'Çerezleri kullanıyoruz';
        $text = trim((string)setting('cookie_text', '')) ?: 'Sitemizin düzgün çalışması için zorunlu çerezler, ziyaretleri anlamamız için ise izniniz olursa analiz çerezleri kullanıyoruz.';
        $url = self::privacyUrl();
        $hasAnalytics = setting('ga4_id', '') !== '' || setting('gtm_id', '') !== '';
        ob_start(); ?>
<div class="consent" id="consent" role="dialog" aria-modal="false" aria-labelledby="consent-title" hidden>
  <div class="consent-box">
    <div class="consent-text">
      <strong id="consent-title"><?= e($title) ?></strong>
      <p><?= e($text) ?><?php if ($url): ?> <a href="<?= e(url($url)) ?>">Aydınlatma metni</a><?php endif; ?></p>
    </div>
    <div class="consent-prefs" data-consent-prefs hidden>
      <label class="consent-opt"><input type="checkbox" checked disabled><span><b>Zorunlu çerezler</b><small>Oturum, güvenlik ve tercihlerinizin hatırlanması. Kapatılamaz.</small></span></label>
      <label class="consent-opt"><input type="checkbox" data-consent-analytics<?= $hasAnalytics ? '' : ' disabled' ?>><span><b>Analiz çerezleri</b><small><?= $hasAnalytics ? 'Ziyaretlerin anonim olarak ölçülmesi (Google Analytics).' : 'Bu sitede şu an analiz aracı kullanılmıyor.' ?></small></span></label>
    </div>
    <div class="consent-actions">
      <button type="button" class="btn btn-outline" data-consent-choice="necessary">Reddet</button>
      <button type="button" class="btn btn-outline" data-consent-toggle>Tercihler</button>
      <button type="button" class="btn btn-outline" data-consent-save hidden>Seçimi kaydet</button>
      <button type="button" class="btn btn-primary" data-consent-choice="all">Kabul et</button>
    </div>
  </div>
</div>
<script>
(function(){var K='tp_consent',box=document.getElementById('consent');
function get(){var m=document.cookie.match(/(?:^|; )tp_consent=([^;]+)/);return m?m[1]:null}
function run(){document.querySelectorAll('script[data-consent="analytics"]').forEach(function(s){var n=document.createElement('script');if(s.dataset.src){n.src=s.dataset.src;n.async=true}else{n.text=s.text}s.replaceWith(n)})}
function set(v){document.cookie=K+'='+v+';max-age=15552000;path=/;SameSite=Lax';box.hidden=true;document.documentElement.classList.remove('consent-open');if(v==='all')run()}
window.tpConsentOpen=function(){box.hidden=false;document.documentElement.classList.add('consent-open');var a=box.querySelector('[data-consent-analytics]');if(a&&!a.disabled)a.checked=get()==='all'};
var c=get();if(c==='all')run();else if(!c)window.tpConsentOpen();
box.addEventListener('click',function(e){var b=e.target.closest('[data-consent-choice]');if(b)return set(b.dataset.consentChoice);
if(e.target.closest('[data-consent-toggle]')){box.querySelector('[data-consent-prefs]').hidden=false;e.target.hidden=true;box.querySelector('[data-consent-save]').hidden=false}
if(e.target.closest('[data-consent-save]')){var a=box.querySelector('[data-consent-analytics]');set(a&&a.checked?'all':'necessary')}});
document.addEventListener('click',function(e){if(e.target.closest('[data-consent-open]')){e.preventDefault();window.tpConsentOpen()}});})();
</script>
<?php
        return (string)ob_get_clean();
    }

    /** Draft KVKK + cookie notice page filled with the site's details. Returns the new page id. */
    public static function createPage(): int
    {
        $site = (string)setting('site_title', 'Şirketimiz');
        $addr = trim(str_replace("\n", ', ', (string)setting('address', '')));
        $mail = (string)setting('email', '');
        $phone = (string)setting('phone', '');
        $contact = implode(' · ', array_filter([$addr ? 'Adres: ' . e($addr) : '', $mail ? 'E-posta: ' . e($mail) : '', $phone ? 'Telefon: ' . e($phone) : '']));
        $content = '<p><strong>Veri sorumlusu:</strong> ' . e($site) . ($contact ? '<br>' . $contact : '') . '</p>'
            . '<h3>Hangi kişisel verileri işliyoruz?</h3><p>İletişim, randevu veya rezervasyon formlarında paylaştığınız ad, telefon, e-posta ve mesaj içeriği ile sitemizi ziyaretiniz sırasında oluşan IP adresi ve çerez bilgileri.</p>'
            . '<h3>Hangi amaçlarla işliyoruz?</h3><ul><li>Taleplerinize, sorularınıza ve siparişlerinize dönüş yapmak</li><li>Randevu ve rezervasyonlarınızı yönetmek</li><li>Sitemizin güvenliğini sağlamak ve kötüye kullanımı önlemek</li><li>İzin vermeniz halinde site kullanımını analiz ederek hizmetimizi geliştirmek</li></ul>'
            . '<h3>Hukuki sebep</h3><p>Verileriniz 6698 sayılı Kişisel Verilerin Korunması Kanunu\'nun 5. maddesinde belirtilen; sözleşmenin kurulması ve ifası, hukuki yükümlülüklerin yerine getirilmesi, meşru menfaat ve açık rızanız hukuki sebeplerine dayanılarak işlenir.</p>'
            . '<h3>Aktarım</h3><p>Kişisel verileriniz; yasal zorunluluklar dışında üçüncü kişilerle paylaşılmaz. Sitemizin barındırma ve e-posta hizmeti aldığımız tedarikçiler yalnızca hizmetin sağlanması için gerekli ölçüde verilere erişebilir.</p>'
            . '<h3>Çerezler</h3><p><strong>Zorunlu çerezler</strong> sitenin çalışması ve güvenliği için kullanılır. <strong>Analiz çerezleri</strong> ise yalnızca izin verdiğinizde, ziyaretleri anonim olarak ölçmek için kullanılır. Tercihinizi sayfanın altındaki "Çerez tercihleri" bağlantısından istediğiniz zaman değiştirebilirsiniz.</p>'
            . '<h3>Haklarınız</h3><p>KVKK\'nın 11. maddesi uyarınca; verilerinizin işlenip işlenmediğini öğrenme, bilgi talep etme, düzeltilmesini veya silinmesini isteme ve işlemeye itiraz etme haklarına sahipsiniz. Taleplerinizi ' . ($mail ? e($mail) . ' adresine' : 'yukarıdaki iletişim bilgilerimizden') . ' iletebilirsiniz.</p>'
            . '<p><em>Son güncelleme: ' . date('d.m.Y') . '</em></p>';
        $slug = 'kvkk-aydinlatma-metni';
        for ($i = 2; DB::value('SELECT id FROM {pages} WHERE slug = ?', [$slug]); $i++) {
            $slug = 'kvkk-aydinlatma-metni-' . $i;
        }
        $now = date('Y-m-d H:i:s');
        $sections = [
            ['type' => 'page_header', 'hidden' => false, 'data' => ['title' => 'KVKK Aydınlatma Metni ve Çerez Politikası', 'text' => 'Kişisel verilerinizin nasıl işlendiği hakkında bilgilendirme']],
            ['type' => 'text', 'hidden' => false, 'data' => ['title' => '', 'content' => $content, 'width' => 'narrow', 'align' => 'left']],
        ];
        $id = DB::insert('pages', [
            'title' => 'KVKK Aydınlatma Metni', 'slug' => $slug, 'status' => 'published', 'is_home' => 0,
            'sections' => json_encode($sections, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'seo' => json_encode(['noindex' => '1']), 'sort' => 999, 'updated_at' => $now, 'created_at' => $now,
        ]);
        Settings::set('privacy_url', '/' . $slug);
        // add to the footer menu
        $menu = json_decode((string)DB::value('SELECT items FROM {menus} WHERE location = "footer"'), true) ?: [];
        $menu[] = ['label' => 'KVKK Aydınlatma Metni', 'url' => '/' . $slug, 'icon' => '', 'new_tab' => '0'];
        DB::query('REPLACE INTO {menus} (location, items) VALUES ("footer", ?)', [json_encode($menu, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        return $id;
    }
}

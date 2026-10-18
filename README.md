# TemaCMS

Demo tabanlı kurulumu olan, hafif ve güvenli bir web sitesi oluşturucu. Saf PHP 8.1+ ve MySQL/MariaDB ile çalışır, hiçbir bağımlılığı yok (Composer veya npm gerekmez). Bu yüzden Hostinger gibi paylaşımlı hostinglerde de doğrudan çalışır.

## Hızlı başlangıç (yerel)

```bash
php -S localhost:8090 router.php
```

Tarayıcıda `http://localhost:8090` adresini açın; kurulum sihirbazı başlar. XAMPP kullanıyorsanız klasörü `htdocs` içine koyup Apache ile de çalıştırabilirsiniz (`.htaccess` hazır).

Kurulum adımları: **Gereksinimler → Veritabanı → Demo seçimi → Site & yönetici → Tamamlandı**

## Müşteriye kurulum

1. Proje kökünde paketleri üretin:
   ```bash
   ./build.sh
   ```
   (veya `php build.php`). Sürüm numarası `core/bootstrap.php` içindeki `APP_VERSION` değerinden alınır. `dist/` klasöründe iki dosya oluşur:
   - `temacms-<sürüm>.zip`: ilk kurulum paketi
   - `temacms-<sürüm>-guncelleme.zip`: güncelleme paketi

   Paketlere `.git/`, `.claude/`, `config.php`, `router.php` ve `dist/` girmez. `uploads/` ve `storage/` yalnızca koruma dosyalarıyla (`.htaccess`, `.gitkeep`) boş olarak gelir.
2. Hostingde (örn. Hostinger hPanel) bir MySQL veritabanı ve kullanıcısı oluşturun.
3. `temacms-<sürüm>.zip` dosyasını `public_html` içine yükleyip orada açın (dosyalar doğrudan kök dizine çıkar).
4. Alan adını açın, kurulum sihirbazı başlar: veritabanı bilgileri → demo seçimi → site adı ve yönetici hesabı.
5. Kurulumdan sonra panelde **Ayarlar** sayfasında şunları yapın:
   - **E-posta (SMTP):** Hostingin e-posta hesabını girin (Hostinger için `smtp.hostinger.com`, port 465 + SSL veya 587 + TLS), ardından **Test e-postası gönder** ile deneyin. SMTP boş bırakılırsa sunucunun `mail()` fonksiyonu kullanılır.
   - **Bakım modu:** Site müşteriye teslim edilene kadar açık tutabilirsiniz. Ziyaretçiler temanın renk ve yazı tipleriyle hazırlanmış "Çok yakında" sayfasını görür (HTTP 503 + `Retry-After`, arama motorları siteyi kalıcı olarak düşürmez). Giriş yapmış yöneticiler siteyi normal görür ve üstte "Bakım modu açık" şeridi çıkar. Yönetim paneli, giriş sayfası ve demo vitrini çalışmaya devam eder.

## Güncelleme

Siteler kendilerini panelden, imzası doğrulanmış paketlerle günceller (**Sistem → Güncellemeler**).

### Yeni sürüm yayınlama (sizin makinenizde)

1. **Bir kez:** `php build.php --keygen`. İmza anahtarı `~/.temacms/update-signing.key` dosyasına yazılır, açık anahtar ekrana basılır ve `core/update-key.php` içindeki `UPDATE_PUBLIC_KEY` değerine konur. Bu dosyayı güvenli bir yere yedekleyin. Kaybolursa siteler yeni paketleri doğrulayamaz; o durumda yeni anahtarlı ilk sürüm elle (zip ile) kurulur.
2. `core/bootstrap.php` içindeki `APP_VERSION` değerini artırın, testleri çalıştırın (`php tests/run.php`).
3. Paketi ve beslemeyi üretin:
   ```
   php build.php --release=stable --notes="Yenilikler satır satır"
   ```
   Önce denemek isterseniz `--release=beta` kullanın; beta kanalındaki siteler önce alır.
4. `dist/feed/` klasörünün içeriğini (`feed.json` + zip) güncelleme alan adınızdaki klasöre yükleyin. Bu klasörün adresi `core/update-key.php` içindeki `UPDATE_FEED_URL` değeridir, örneğin `https://guncelleme.alanadiniz.com/feed.json`. Paketler imzalı olduğu için barındırma yerinin ayrıca güvenilir olması gerekmez. Yalnızca https kabul edilir.

### Müşteri sitesinde

- Panel 12 saatte bir arka planda kontrol eder. Yeni sürüm varsa menüde rozet ve Genel bakış'ta bildirim çıkar.
- **Güncellemeyi kur** (parola onayıyla) şunları yapar:
  - paketin boyutunu, sha256 özetini ve Ed25519 imzasını doğrular, paketteki her dosyayı manifestle karşılaştırır;
  - dosyaların ve veritabanının yedeğini `storage/backups/` altına alır (son 3 yedek saklanır);
  - yeni dosyaları yazar, sürümden çıkarılan dosyaları siler;
  - siteye kendi kendine istek atarak yeni kodun çalıştığını doğrular. Doğrulama başarısızsa otomatik olarak önceki sürüme döner.
- Kurulum sırasında ziyaretçiler kısa bir bakım sayfası görür. Yarıda kalan bir kurulumun kilidi 15 dakika sonra kendiliğinden düşer.
- `config.php`, `uploads/`, `storage/`, `install/` ve kök `.htaccess` güncellemeyle **asla** değişmez.
- Yedekten geri dönmek için: **Güncellemeler → Yedekler → Geri yükle**.
- Kanal ayarı **Ayarlar → Güncellemeler** altındadır (Kararlı / Beta). Yerel denemelerde `config.php` içinde `update_url` ve `update_public_key` ile başka bir besleme ve anahtar verilebilir. `debug => true` iken `http://localhost` adresi de kabul edilir.

### Elle güncelleme (besleme ayarlı değilse)

`php build.php` iki paket üretir. `temacms-<sürüm>-guncelleme.zip` dosyasını sitenin köküne **üzerine yazarak** açın. Pakette `install/`, `config.php`, `uploads/`, `storage/` ve kök `.htaccess` yoktur. Önce yedek alın.

### Demo güncellemeleri ("Demodan içerik al")

- Bir demoya yeni sayfa, bölüm veya ürün eklediğinizde bunlar sitelere kodla birlikte gider, ama mevcut içeriğin üzerine **yazılmaz**.
- Müşteri **Temalar & Demolar → Demodan içerik al** ekranında (Genel bakış'ta da bildirim çıkar) yenileri görür, istediğini seçer:
  - sayfalar ve öğeler **taslak** olarak eklenir;
  - bölümler ilgili sayfaya demodaki yerine **gizli** olarak eklenir;
  - istemediğini "Bir daha gösterme" ile gizler.
- Bunun için demo bölümlerinin kalıcı bir `uid` değeri vardır. "Demo paketi olarak kaydet" ve içe aktarma bunu korur, elle demo.json düzenlerken mevcut `uid` değerlerini değiştirmeyin.
- Temanın `theme.json` dosyasındaki `changelog` listesi Temalar ekranında sürüm notu olarak görünür.

## Klasör yapısı

```
core/            Çekirdek: DB, Auth, Theme motoru, Fields (form üretici), Importer/Exporter, Media
admin/           Yönetim paneli (router, controllers, views, assets)
install/         Kurulum sihirbazı
themes/_base/    Ortak bölüm kütüphanesi + varsayılan şablonlar + base.css/js
themes/<slug>/   Demo temaları (cicekci, tamirci, restoran)
uploads/         Yüklenen medya (PHP çalıştırma kapalı)
storage/         installed.lock, güncelleme yedekleri (web erişimine kapalı)
tests/           Test koşucusu ve testler (php tests/run.php; pakete girmez)
tools/           Ekip araçları: tools/tema.php (pakete girmez)
docs/            Tema rehberi, taslak şablonu, taslaklar (pakete girmez)
```

## Tema / demo yapısı

```
themes/<slug>/
  theme.json          Ad, kategori, renk/yazı tipi seçenekleri, koleksiyonlar, izinli bölümler
  demo.json           Kurulumda yüklenen içerik: ayarlar, sayfalar, menüler, koleksiyon öğeleri
  preview.jpg         Kurulum ekranındaki kart görseli
  assets/style.css    Temaya özel stil (base.css değişkenlerini ezer)
  sections/<tip>/     (isteğe bağlı) Bölüm görünümünü ezme veya temaya özel yeni bölüm
  demo-assets/        (dışa aktarınca oluşur) Demo görselleri
```

**Bölümler** (`themes/_base/sections/<tip>/`): her bölümün bir `schema.json` (panelde hangi alanların görüneceği) ve bir `view.php` (sitede nasıl görüneceği) dosyası var. Panel formları şemadan otomatik üretilir; yeni bir bölüm eklemek için admin kodu yazmanız gerekmez.

Hazır bölümler: hero, marquee (kayan şerit), page_header, features, about, collection_grid, price_list, gallery, testimonials, stats, cta, contact, faq, text, team, steps, pricing, hours, scroll_story (sabitlenen hikâye), scroll_gallery (yatay kaydırmalı galeri), scroll_text (kaydırdıkça dolan metin).

**Başlık vurgusu:** Başlıklarda bir kelimeyi `*yıldız*` içine alırsanız, kelime temanın vurgu rengini ve kendini çizen bir alt çizgiyi alır. Örnek: `Sevdiklerinize en *taze* duygular`.

**Alan tipleri:** text, textarea, richtext, image, url, color, number, select, toggle, icon, repeater, collection, password (kayıtlı değer forma geri basılmaz; boş gönderilirse eski değer korunur)

**Koleksiyonlar** (`theme.json > collections`): ürünler, hizmetler, menü gibi listeler. Alanları şemadan tanımlanır, panelde ayrı bir menü olarak çıkar. `detail: true` olan koleksiyonların öğelerine `/<slug>/<öğe>` adresinden ayrı bir sayfa açılır.

## Hareket

Kaydırmaya bağlı efektler `themes/_base/assets/motion.js` ve `base.css` sonundaki "Scroll motion" bölümündedir. Panelde **Ayarlar → Hareket**:

- **Hareket seviyesi:** Kapalı / Ölçülü (varsayılan) / Zengin. Seviye `<body>` üzerinde `motion-off`, `motion-subtle` veya `motion-rich` sınıfı olarak çıkar.
  - **Ölçülü:** ilk hero kaydırınca hafifçe uzaklaşır, içeriği silikleşip yukarı kayar; "Görsel + metin" bölümündeki görsel perde gibi açılır (clip-path); ekranı dolduran koyu bir bölüme girerken sayfa arka planı yumuşakça koyulaşır; kayan şeridin hızı kaydırma hızıyla artar.
  - **Zengin:** aynı efektler daha belirgin. Perde galeri, kart, bento ve ekip görsellerine de uygulanır. Dolan metinde kelimeler hafifçe yükselir. Yukarı kaydırınca şerit ters yöne akar.
  - **Kapalı:** giriş, belirme ve kaydırma animasyonları kapanır, içerik doğrudan görünür. `motion.js` hiç yüklenmez. Hover efektleri ve kayan şerit çalışmaya devam eder.
- **Yumuşak kaydırma (inertia):** varsayılan olarak kapalıdır. Fare tekerleğiyle kaydırmayı süzerek yavaşlatır. Yalnızca masaüstünde çalışır; dokunmatik ekran, klavye, kaydırma çubuğu ve kendi içinde kayan alanlar etkilenmez.

**Yeni bölümler**

- **Sabitlenen hikâye** (`scroll_story`): Görsel ekranda sabit kalır, yanındaki adımlar kaydırdıkça sırayla öne çıkar. Her adımın kendi görseli olabilir; görseli olmayan adım bir öncekini veya bölümün varsayılan görselini kullanır. Görseller yumuşakça geçer; sayaç ve ilerleme çizgisi vardır.
- **Yatay kaydırmalı galeri** (`scroll_gallery`): Bölüm ekrana sabitlenir; dikey kaydırma kartları yatayda akıtır. İsteğe bağlı son kart bir sayfaya yönlendirir.
- **Kaydırdıkça dolan metin** (`scroll_text`): Büyük bir cümle, kaydırdıkça kelime kelime soluk renkten tam renge geçer. `*yıldız*` içindeki kelimeler vurgu rengini alır.

Sabitleme yalnızca 861 px ve üzeri ekranlarda çalışır. Telefon ve tablette bu bölümler sabitlemesiz, düz bir dikey akışa döner: hikâyede her adım kendi görseliyle alt alta, galeride kartlar ızgara hâlinde görünür.

**Teknik kurallar**

- Tarayıcı destekliyorsa CSS kaydırma animasyonları (`animation-timeline: view()` / `scroll()`) kullanılır ve `<html>` `mo-native` sınıfını alır. Desteklemeyen tarayıcılarda (ör. Firefox) `motion.js` aynı ilerleme değerlerini IntersectionObserver + requestAnimationFrame ile yazar (`mo-fallback`).
- Yalnızca `transform`, `opacity` ve `clip-path` canlandırılır. Koyu arka plan geçişi de `background` değil, sabit bir katmanın opaklığıdır.
- Efektler, `motion.js` `<html>` öğesine `mo-on` sınıfını ekledikten sonra başlar. Betik yüklenmez veya hata verirse sayfa hareketsiz ve tamamen görünür kalır. Sabitlenen bölümler de ancak kendi kurulumları başarılı olursa (`st-on`, `hs-on`) sabitlenir. Mevcut `js-fallback` güvenlik ağı aynen korunur.
- Ziyaretçinin cihazında `prefers-reduced-motion` açıksa seviye ne olursa olsun tüm efektler kapalıdır ve içerik tam görünür.

**Temaya özel karakter:** Her tema hareketini `assets/style.css` içinde `--m-*` değişkenleriyle tanımlar: eğri (`--m-ease`, `--m-scroll-ease`), süre (`--m-dur`), perde şekli (`--m-clip-from` / `--m-clip-to`), hero uzaklaşması (`--m-hero-zoom`, `--m-hero-lift`, `--m-hero-range`), galeri temposu (`--m-hs-pace`) vb. Flora yumuşak ve süzülen (kemer biçimli perde, uzun eğriler); Motor Usta keskin silme ve kayma (logodaki eğik çizgiyle aynı açıda perde, kısa ve sert eğriler, adımlar yandan kayar); Lezzet yavaş ve sinematik (ortadan açılan sinema perdesi, uzun giriş-çıkış eğrileri, yavaş yakınlaşan görseller).

## Yeni tema / demo geliştirme (ekip)

Ayrıntılı rehber: [docs/tema-rehberi/README.md](docs/tema-rehberi/README.md). Kısaca:

1. **Taslak:** [docs/tema-taslak-sablonu.md](docs/tema-taslak-sablonu.md) → `docs/taslaklar/<slug>.md` (örnek: [cicekci.md](docs/taslaklar/cicekci.md)).
2. **Üretim, iki yol:**
   - **Claude Code ile:** "yeni-demo skill'iyle docs/taslaklar/<slug>.md taslağından temayı üret". Skill `.claude/skills/yeni-demo` içinde, depoyla gelir.
   - **Demo stüdyosu (panel):** `config.php` içinde `'theme_studio' => true` olan bir kurulumda **Temalar & Demolar → Tema stüdyosu**: Yeni tema → panelden hazırla → Demo paketi olarak kaydet → Paketi indir (.zip). Paket `php tools/tema.php ice-aktar paket.zip` ile projeye alınır.
3. **Kontrol:** `php tools/tema.php kontrol <slug>`: renk kontrastı, bölüm uid'leri, izinli bölümler, görseller ve menü bağlantıları. Tema yalnızca veri, CSS ve görsel içerir; PHP / JS içeren paket reddedilir.
4. **PR:** `tema/<slug>` dalı. GitHub kontrolü tema kontrolünü ve testleri çalıştırır, inceleme sonrası birleştirilir ve sürümle yayınlanır.

Araçlar:

```
php tools/tema.php yeni <slug> --ad="…" --kategori="…" [--kaynak=cicekci]
php tools/tema.php kontrol <slug>... | --hepsi
php tools/tema.php paketle <slug>
php tools/tema.php ice-aktar <paket.zip> [--uzerine-yaz]
php tools/tema.php sema        # docs/tema-rehberi/bolumler.md (bölüm tipleri ve alanları)
```

## SEO

Panelde **SEO** sayfası (yalnızca yöneticiler):

- **Genel**
  - Başlık şablonları: `%title% %sep% %site%` gibi. Ana sayfa, sayfa ve ürün/hizmet için ayrı.
  - Ayraç, varsayılan meta açıklama ve paylaşım görseli.
  - "Siteyi arama motorlarından gizle" seçeneği.
  - Google arama sonucu önizlemesi.
- **İşletme & Schema:** İşletme türü, il/ilçe, koordinat, fiyat aralığı ve yapılandırılmış açılış saatleri. Bunlarla tek bir JSON-LD `@graph` üretilir:
  - LocalBusiness alt türü (Florist, AutoRepair, Restaurant…), WebSite, WebPage ve BreadcrumbList,
  - ürünlerde Product + Offer, hizmetlerde Service, menü sayfalarında Menu / MenuSection / MenuItem,
  - SSS bölümünde FAQPage.
- **Doğrulama & Analiz:** Google, Bing ve Yandex doğrulama kodları (meta etiketinin tamamı yapıştırılabilir), GA4 ve Google Tag Manager. Giriş yapmış yöneticiler ölçülmez.
- **Sitemap & Robots:** `sitemap.xml` (index), `sitemap-sayfalar.xml`, koleksiyon sitemap'leri (görselli), robots.txt ek kuralları, `llms.txt` ve IndexNow (kaydedilen sayfa Bing/Yandex'e anında bildirilir).
- **Yönlendirmeler:** 301 / 302 / 307 / 410. Yayındaki bir sayfanın veya ürünün adresi değişince 301 otomatik eklenir; zincir ve döngü oluşmaz.
- **404 kayıtları:** Bulunamayan adresler, kaç kez istendikleri ve nereden gelindiği listelenir. Tek tıkla yönlendirme yapılabilir.

Sayfa ve ürün düzenleyicide **SEO ayarları**: SEO başlığı, açıklama (karakter sayacıyla), noindex, nofollow, canonical, sosyal medya başlığı, açıklaması ve görseli. Boş bırakılan alanlar otomatik doldurulur: açıklama sayfanın ilk metninden, paylaşım görseli ilk görselden alınır.

### SEO puanı ve analiz (Rank Math tarzı)

- **Odak anahtar kelime ve 0–100 puan:** Sayfa ve ürün düzenleyicinin kenarında **SEO puanı** paneli var. Siz yazdıkça, bölüm ekledikçe ya da görsel değiştirdikçe analiz kendiliğinden yenilenir. Kontroller dört grupta toplanır:
  - **Temel SEO:** anahtar kelime başlıkta, açıklamada, adreste, ilk paragrafta ve içerikte geçiyor mu; içerik yeterince uzun mu?
  - **Ek kontroller:** anahtar kelime alt başlıklarda ve görsel alt metinlerinde geçiyor mu; yoğunluğu uygun mu (%0,5–2,5); adres kısa mı; iç ve dış bağlantı var mı; aynı kelime başka bir sayfada kullanılmış mı?
  - **Başlık okunabilirliği:** başlık ve açıklama uzunluğu, dikkat çekici kelime veya sayı.
  - **İçerik okunabilirliği:** uzun cümle oranı, Türkçe geçiş kelimeleri, paragraf uzunluğu, görsel kullanımı.
- **Türkçe uyumlu eşleştirme:** "İ/ı" harfleri doğru küçültülür ve ekler hesaba katılır; örneğin "çiçekçi" kelimesi "çiçekçiye" içinde de bulunur.
- **Önizlemeler:** Google arama sonucu (mobil ve masaüstü) ile WhatsApp/Facebook paylaşım kartı canlı gösterilir.
- **Puanın görüldüğü yerler:** Puan kayıtla birlikte saklanır ve Sayfalar ile ürün/hizmet listelerinde renkli rozet olarak görünür.
- **Site geneli denetim** (SEO → Denetim ve Genel bakış'taki "SEO sağlığı" kartı):
  - site gizli mi,
  - odak kelimesi eksik veya puanı düşük içerikler,
  - otomatik açıklamalar,
  - tekrarlanan başlıklar,
  - **kırık iç bağlantılar** (menüler, butonlar, metin içi bağlantılar),
  - alt metni eksik veya optimize edilmemiş görseller,
  - eksik işletme bilgileri,
  - Search Console ve analiz bağlantısı.

  Her sorundan ilgili sayfaya tek tıkla gidilir.
- **Medya alt metni:** Medya sayfasında her görselin altında alt metin alanı vardır, yazınca otomatik kaydedilir. "Alt metni eksik" filtresi bulunur. Şablonlar bağlamsal bir alt metin vermiyorsa kütüphanedeki alt metin kullanılır.

**Hız:** Yüklenen görsellerden otomatik WebP ve 480 / 960 / 1600 px kopyalar üretilir. Şablonlar `srcset`, `sizes` ve `width`/`height` ile basılır; sayfanın üst kısmındaki görsel ön yüklenir. Eski yüklemeler için Medya sayfasında **Görselleri optimize et** butonu vardır.

**Veritabanı güncellemeleri:** `core/Schema.php` sürümlü göçler içerir. Güncelleme dosyaları yüklendikten sonraki ilk istekte eksik tablo ve sütunlar kendiliğinden eklenir.

## Ziyaretçi deneyimi (UI/UX)

- **KVKK ve çerez onayı:** Pencerede Kabul et, Reddet ve Tercihler (zorunlu ve analiz çerezleri) seçenekleri var.
  - Google Analytics ve Tag Manager, ziyaretçi onay verene kadar hiç çalışmaz. Seçim 180 gün hatırlanır ve altbilgideki "Çerez tercihleri" bağlantısıyla değiştirilebilir.
  - Ayarlar → KVKK & Çerezler bölümünde **Örnek aydınlatma metni sayfası oluştur** butonu var. Butona basınca site bilgileriyle doldurulmuş bir taslak oluşturulur, alt menüye eklenir ve formlara bağlanır. Taslak hukuki danışmanlık yerine geçmez.
- **Formlar:**
  - Sayfa yenilenmeden gönderilir; JS kapalıysa eski yöntemle çalışır.
  - Tarayıcıda anlık doğrulama yapılır, sunucu alan bazlı hata mesajları döner. Yükleniyor ve başarı durumları gösterilir.
  - KVKK onay kutusu ve onay zamanı kaydedilir.
- **Randevu / rezervasyon:** İletişim bölümünde "Form türü" seçeneği var: İletişim, Randevu (tarih + saat) veya Rezervasyon (tarih + saat + kişi sayısı).
  - Talepler Mesajlar'da rozetle görünür ve bildirim e-postasına eklenir.
  - Motor Usta demosunda randevu, Lezzet demosunda rezervasyon açık.
- **Gezinti:** Görsel ekmek kırıntısı (schema ile aynı yol), yukarı çık butonu, menü bağlantılarını ve iletişim seçeneğini gösteren 404 sayfası.
- **Koyu mod** (Görünüm → Koyu mod): Kapalı, cihaza göre veya ziyaretçi seçsin (üst menüde ay/güneş butonu, seçim hatırlanır). Her tema kendi koyu paletiyle gelir (`theme.json` → `options.dark`).
- **Erişilebilirlik:**
  - Tüm temalarda metin, soluk metin ve buton kontrastı açık ve koyu modda WCAG AA (4,5:1) seviyesinde.
  - Form alanlarında etiket, `aria-invalid` ve `aria-describedby` var; durum mesajları `aria-live` ile duyurulur.
  - Görsellerde alt metin, simge butonlarda erişilebilir ad bulunur.

## Blog

- **Panel → Blog:** yazı listesi ve düzenleyici. Alanlar: başlık, özet, içerik (zengin metin), kapak, durum, yayın tarihi (ileri tarih = zamanlanmış yazı), adres, SEO başlığı/açıklaması, "aramada gösterme".
- **Site:** `/blog` (sayfalı liste, `?sayfa=2`), `/blog/<adres>` (yazı; `BlogPosting` yapılandırılmış verisi, okuma süresi, diğer yazılar), `/blog/feed.xml` (RSS; sayfa başlığında otomatik bağlantı).
- **Sitemap:** yazılar `sitemap-blog.xml` içinde.
- **Bölüm:** "Son blog yazıları" her temada kullanılabilir; yazı yoksa görünmez. Menüye `/blog` bağlantısı elle eklenir.
- **Ayarlar → Blog:** başlık, açıklama, sayfa başına yazı.

## Randevu ve rezervasyon

İletişim bölümünde form türü "Randevu" ya da "Rezervasyon" seçiliyse:

- **Ayarlar → Randevu:** çalışma günleri (gün gün), ilk randevu ve kapanış saati, randevu süresi, aynı saatte kaç randevu alınabileceği, en az kaç saat önceden ve en fazla kaç gün sonrasına randevu alınabileceği, kapalı günler, otomatik onay.
- **Formda:** tarih seçilince yalnızca o günün boş saatleri listelenir; dolu saatler "dolu" diye görünür. JS kapalıysa normal saat alanı çalışır, kontrol sunucuda yine yapılır.
- **Çakışma:** son yer, aynı anda gelen iki istekte bile tek kişiye verilir (kilitli sayım).
- **Panel → Randevular:** günlere göre liste, onay bekleyen sayısı menüde. "Onayla" ya da "İptal et" müşteriye e-posta gönderir (e-postası varsa); WhatsApp düğmesi hazır mesajla açılır. Genel bakış'ta bugünün randevuları görünür.
- Demolar kendi saatlerini taşır (`booking_*` ayarları); "Randevuları yönet" kapatılırsa eski davranışa dönülür (her saat kabul, yalnızca mesaj).

## Yönetim paneli

- **Canlı önizleme:** Sayfa ve ürün düzenleyicide **Canlı önizleme** butonu ekranı ikiye böler. Sağda, kaydedilmemiş haliyle sitenin kendisi görünür ve yazdıkça yenilenir; kaydırma konumu korunur.
  - Masaüstü modunda sayfa gerçek masaüstü genişliğinde (1280 px) çizilip panele sığdırılır. Mobil modda 390 px telefon çerçevesi kullanılır.
  - Önizlemedeki bağlantılar ve formlar devre dışıdır.
- **Sürüm geçmişi:** Her kayıt bir sürüm olarak saklanır (son 30). Kenar çubuğundaki **Sürüm geçmişi** listesinden bir sürüm düzenleyiciye yüklenebilir; Kaydet'e basılana kadar site değişmez.
- **Otomatik taslak:** Kaydedilmemiş değişiklikler 30 saniyede bir otomatik taslak olarak saklanır. Sayfa tekrar açıldığında "kaydedilmemiş bir taslak var" uyarısıyla geri yüklenebilir.
- **Hazır bölümler:** Bölüm ekleme penceresinin **Hazır bölümler** sekmesinde, etkin temanın demo sayfalarındaki tüm dolu bölümler ve sizin kaydettikleriniz listelenir. Bir bölümü kaydetmek için bölüm araç çubuğundaki ☆ butonu kullanılır.
- **Kısayol ve bildirimler:** Ctrl/⌘+S açık formu kaydeder. Uyarılar sağ üstte beliren ve kendiliğinden kaybolan bildirimler olarak gösterilir.
- **Medya:** Dosya adı veya alt metinle arama yapılabilir. **Kırp** aracında oranlar şunlardır: Serbest, 1:1, 4:3, 16:9, 4:5 ve sosyal medya paylaşımı için 1200×630.
  - Kırpma yeni bir kopya oluşturur, orijinal korunur. Kopyanın WebP sürümleri otomatik üretilir; görsel büyütülmez.
- **Yayına hazırlık kontrol listesi** (Genel bakış): 14 madde ve her eksik için "Düzelt" bağlantısı:
  - logo ve site simgesi,
  - iletişim bilgileri ve demo değerlerinin değiştirilmesi,
  - arama motoru görünürlüğü ve bakım modu,
  - KVKK metni ve çerez onayı,
  - SMTP ve Search Console,
  - HTTPS, yönetim adresi, hata ayıklama, görsel optimizasyonu.

## Demo vitrini

`/demolar` adresi `themes/` klasöründeki tüm demoları otomatik listeler. Yeni bir demo klasörü eklendiği anda burada görünür; son 21 günde eklenen veya güncellenen demolar "Yeni" rozetiyle en üstte çıkar.

- **Canlı önizleme** (`/demo/<tema>/`): Demo doğrudan `demo.json` dosyasından çizilir. Hiçbir şey kurulmaz, veritabanı ve aktif site etkilenmez. Önizlemede iletişim formu kapalıdır ve sayfalar arama motorlarına kapatılır (noindex).
- **Cihaz görünümü** (`/demolar/<tema>`): Masaüstü, tablet ve mobil çerçeve arasında geçiş yapılabilir (klavyeden 1, 2, 3 tuşlarıyla da). Sayfa seçici, önceki/sonraki demo ve yeni sekmede açma butonları vardır.
- **"Bu demoyla kur" butonu:**
  - Kurulum yapılmamışsa demo önceden seçili olarak kurulum sihirbazını açar.
  - Yönetici giriş yapmışsa paneldeki kurulum penceresini açar.
  - Ziyaretçiye ise sitenin WhatsApp hattından "Bu tasarımı istiyorum" mesajı gönderme seçeneği sunar.
- **Görünürlük** (Ayarlar → Demo vitrini): Yalnızca yöneticiler (varsayılan), herkese açık veya kapalı. Kurulum yapılmamış bir sunucuda vitrin her zaman açıktır. Kendi demo sunucunuzda "Herkese açık" seçin.

## Güvenlik

- Tüm sorgularda PDO hazır ifadeler (prepared statements) kullanılır.
- Tüm formlarda CSRF koruması vardır.
- Şifreler `password_hash` ile saklanır.
- Giriş denemeleri sınırlıdır: 15 dakikada 5 hatalı denemeden sonra kilitlenir.
- Oturum çerezi httponly ve SameSite ayarlıdır, oturum boşta kalınca zaman aşımına uğrar.
- Yönetim paneli adresi kurulumda değiştirilebilir (varsayılan `/yonetim`).
- Yüklemeler gerçek MIME türüne göre beyaz listeden geçer. Script içeren SVG'ler reddedilir. `uploads/` içinde PHP çalışmaz.
- Rich text alanları temizlenir, diğer tüm çıktılar escape edilir.
- İletişim formunda honeypot, minimum doldurma süresi ve IP başına hız sınırı vardır.
- SMTP şifresi panelde forma geri basılmaz. SMTP ve bakım modu ayarlarını yalnızca yöneticiler görür. TLS bağlantılarında sunucu sertifikası doğrulanır.
- Kurulum tamamlandıktan sonra kilitlenir. `core/`, `storage/`, `config.php` ve tema PHP dosyaları web erişimine kapalıdır.
- Güncellemeler Ed25519 ile imzalıdır; imzası, özeti veya dosya manifesti tutmayan paket hiçbir dosyaya dokunmadan reddedilir. Kurulum ve geri alma parola onayı ister.
- Eklenti sistemi yoktur. Üçüncü taraf kod çalıştırılmaz, saldırı yüzeyi küçüktür.

## Yeniden kurulum (geliştirme)

`config.php` ve `storage/installed.lock` dosyalarını silin, ardından veritabanını boşaltın.

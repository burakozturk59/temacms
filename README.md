# TemaCMS

Demo tabanlı kurulumu olan, hafif ve güvenli bir web sitesi oluşturucu. Saf PHP 8.1+ ve MySQL/MariaDB ile çalışır, hiçbir bağımlılığı yok (Composer veya npm gerekmez). Bu yüzden Hostinger gibi paylaşımlı hostinglerde de doğrudan çalışır.

## Hızlı başlangıç (yerel)

```bash
php -S localhost:8090 router.php
```

Tarayıcıda `http://localhost:8090` adresini açın; kurulum sihirbazı başlar. XAMPP kullanıyorsanız klasörü `htdocs` içine koyup Apache ile de çalıştırabilirsiniz (`.htaccess` hazır).

Kurulum adımları: **Gereksinimler → Veritabanı → Demo seçimi → Site & yönetici → Tamamlandı**

## Klasör yapısı

```
core/            Çekirdek: DB, Auth, Theme motoru, Fields (form üretici), Importer/Exporter, Media
admin/           Yönetim paneli (router, controllers, views, assets)
install/         Kurulum sihirbazı
themes/_base/    Ortak bölüm kütüphanesi + varsayılan şablonlar + base.css/js
themes/<slug>/   Demo temaları (cicekci, tamirci, restoran)
uploads/         Yüklenen medya (PHP çalıştırma kapalı)
storage/         installed.lock, yedekler (web erişimine kapalı)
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

Hazır bölümler: hero, marquee (kayan şerit), page_header, features, about, collection_grid, price_list, gallery, testimonials, stats, cta, contact, faq, text, team, steps, pricing, hours.

**Başlık vurgusu:** Başlıklarda bir kelimeyi `*yıldız*` içine alırsanız, kelime temanın vurgu rengini ve kendini çizen bir alt çizgiyi alır. Örnek: `Sevdiklerinize en *taze* duygular`.

**Alan tipleri:** text, textarea, richtext, image, url, color, number, select, toggle, icon, repeater, collection

**Koleksiyonlar** (`theme.json > collections`): ürünler, hizmetler, menü gibi listeler. Alanları şemadan tanımlanır, panelde ayrı bir menü olarak çıkar. `detail: true` olan koleksiyonların öğelerine `/<slug>/<öğe>` adresinden ayrı bir sayfa açılır.

## Yeni demo üretme süreci

1. Mevcut bir temanın klasörünü kopyalayın (örn. `themes/cicekci` → `themes/kuafor`), ardından `theme.json` içindeki ad, renkler ve koleksiyonları düzenleyin.
2. `assets/style.css` dosyasında temanın karakterini oluşturun.
3. Panelde **Temalar & Demolar** sayfasından temayı etkinleştirin, sonra sayfaları ve içerikleri panelden hazırlayın.
4. **"Demo paketi olarak kaydet"** butonuna basın. Site, `themes/kuafor/demo.json` dosyasına yazılır ve görseller `demo-assets/` klasörüne kopyalanır. Önceki dosya `storage/backups` altına yedeklenir.
5. Bundan sonra yapılan her yeni kurulumda bu demo seçilebilir.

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
- Kurulum tamamlandıktan sonra kilitlenir. `core/`, `storage/`, `config.php` ve tema PHP dosyaları web erişimine kapalıdır.
- Eklenti sistemi yoktur. Üçüncü taraf kod çalıştırılmaz, saldırı yüzeyi küçüktür.

## Yeniden kurulum (geliştirme)

`config.php` ve `storage/installed.lock` dosyalarını silin, ardından veritabanını boşaltın.

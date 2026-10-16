# Ekip için tema / demo rehberi

Yeni bir demo iki yoldan biriyle hazırlanır. İkisi de aynı taslaktan başlar, aynı otomatik kontrolden geçer
ve aynı PR → inceleme → yayın sürecine girer.

```
Taslak (docs/taslaklar/<slug>.md)
  ├─ A) Claude Code ile (teknik)  → yerelde tema → php tools/tema.php kontrol → PR
  └─ B) Demo stüdyosu (panel)     → panelde hazırla → Paketi indir (.zip) → yükleyen kişi içe aktarır → PR
PR → GitHub kontrolü (tema kontrolü + testler) → inceleme → birleştir → sürüm yayını
```

Bir tema yalnızca şu dosyalardan oluşur (PHP yok):

```
themes/<slug>/theme.json        ad, renkler, yazı tipleri, izinli bölümler, koleksiyonlar
themes/<slug>/demo.json         demo içeriği: ayarlar, menüler, sayfalar (bölümler), koleksiyon öğeleri
themes/<slug>/assets/style.css  temaya özel stiller (ortak stiller: themes/_base/assets/base.css)
themes/<slug>/preview.jpg       Temalar ekranı ve demo vitrini için önizleme
themes/<slug>/demo-assets/      demoda kullanılan kendi görselleriniz (isteğe bağlı)
```

Bölüm tipleri ve alanları: [bolumler.md](bolumler.md) (`php tools/tema.php sema` ile üretilir).

## 1. Taslak

`docs/tema-taslak-sablonu.md` dosyasını `docs/taslaklar/<slug>.md` olarak kopyalayıp doldurun.
Örnek: [docs/taslaklar/cicekci.md](../taslaklar/cicekci.md).

## 2A. Claude Code ile (teknik ekip)

Gerekenler: PHP 8, depo erişimi, Claude Code.

1. Depoyu klonlayın, yerel kurulumu yapın (README → Hızlı başlangıç).
2. Taslağı yazıp Claude Code'a şunu söyleyin:
   > yeni-demo skill'iyle docs/taslaklar/kuafor.md taslağından temayı üret
3. Claude, depodaki `.claude/skills/yeni-demo` adımlarını izler: iskeleti açar, theme.json / demo.json / style.css'i yazar,
   `php tools/tema.php kontrol` temiz geçene kadar düzeltir, `/demo/<slug>/` ekran görüntülerini alır ve `tema/<slug>` dalında PR açar.
4. PR'daki ekran görüntülerine bakın; değişiklik isterseniz aynı oturumda söyleyin.

Elle çalışmak isterseniz aynı komutlar:

```
php tools/tema.php yeni kuafor --ad="Makas — Kuaför" --kategori="Kuaför" --kaynak=cicekci
php tools/tema.php kontrol kuafor
php tools/tema.php sema
```

## 2B. Demo stüdyosu (panelden, kod bilmeden)

Stüdyo, ekibe açık normal bir TemaCMS kurulumudur (ör. `studyo.alanadiniz.com`), `config.php` içinde
`'theme_studio' => true` açıktır. Müşteri sitelerinde bu ayar **kapalı** kalır.

1. **Temalar & Demolar → Tema stüdyosu → Yeni tema:** ad, kategori ve en yakın başlangıç temasını seçin.
2. Açılan pencerede **Demoyu kur → Tümünü değiştir** ile başlangıç içeriğini yükleyin.
3. Taslağa göre hazırlayın:
   - Sayfalar ve bölümler: **Sayfalar**
   - Ürün / hizmet: koleksiyon menüsü
   - Renkler ve yazı tipleri: **Görünüm** (ek stiller için Özel CSS)
   - Menüler, iletişim bilgileri: **Menüler**, **Ayarlar**
   - Görseller: **Medya** (yüklediğiniz görseller pakete otomatik eklenir)
4. **Demo paketi olarak kaydet** → **Kontrol** → hata yoksa **Paketi indir (.zip)**.
5. Zip'i ekipteki teknik kişiye gönderin. O kişi yerelde `php tools/tema.php ice-aktar paket.zip` (ya da
   geliştirme sitesinde **Tema paketi yükle**) yapar, kontrol temizse `tema/<slug>` dalında PR açar.

Paket yalnızca theme.json, demo.json, CSS ve görsel kabul eder; PHP / JS / SVG içeren ya da kontrolden geçmeyen paket
hiçbir şey yazmadan reddedilir. Var olan bir temayı güncellemek için theme.json'daki `version` artırılmalı.

## 3. İnceleme

PR açıldığında GitHub kontrolü `php tools/tema.php kontrol --hepsi` ve testleri çalıştırır. İnceleyen kişi:

- PR şablonundaki listeyi işaretler (kontrol temiz, ekran görüntüleri, sürüm/changelog, görsel lisansları).
- `/demo/<slug>/` sayfasına masaüstü ve telefonda bakar.

## 4. Yayın

1. theme.json'da `version` ve `changelog` güncellenir (yeni tema için 1.0.0).
2. PR birleştirilir; demo vitrininde (`/demolar`) yeni tema kendiliğinden listelenir.
3. Müşteri sitelerine ulaşması için `APP_VERSION` artırılır ve `php build.php --release=stable --notes="…"` ile sürüm yayınlanır.
   - Yeni tema: yeni kurulumlarda ve tema değiştiren müşterilerde seçilebilir olur.
   - Var olan bir demoya eklenen sayfa/bölüm/ürün: müşteriler **Demodan içerik al** ekranından alır, mevcut içerikleri değişmez.

## Kurallar

- Var olan bölümlerin `uid` değerleri asla değiştirilmez; yeni bölüm yeni uid alır (`s_` + 10 küçük onaltılık hane).
- Gerçek işletme adı, gerçek kişi fotoğrafı ya da lisansı belirsiz görsel kullanılmaz.
- Yeni bir **bölüm tipi** gerekiyorsa tema içinde yapılmaz: `themes/_base/sections/` altına kodla eklenir, ayrı PR olur.
- Metin ve buton yazıları Türkçe; kontrast kontrolü geçmeyen renk kullanılmaz.

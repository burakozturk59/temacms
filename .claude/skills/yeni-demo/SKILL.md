---
name: yeni-demo
description: TemaCMS için doldurulmuş bir taslaktan (docs/taslaklar/<slug>.md) yeni tema ve demo üretir; tema kontrolünden geçirir, ekran görüntüsü alır ve PR açar. "yeni demo", "yeni tema", "taslaktan tema üret", "demo yap" isteklerinde kullan.
---

# Yeni demo / tema üretimi

Amaç: ekipteki herkesin Claude'u aynı yoldan, aynı kaliteyle tema üretsin. Ekip süreci: `docs/tema-rehberi/README.md`.

## 0. Hazırlık

- Taslağı oku: `docs/taslaklar/<slug>.md`. Taslak yoksa `docs/tema-taslak-sablonu.md` şablonunu kullanıcıyla birlikte doldur.
- Boş ya da belirsiz satırlar için kullanıcıya **tek seferde** soru sor (renk, sayfalar, koleksiyon alanları, mobil buton). Gerisini makul varsayımla doldur ve PR açıklamasında listele.
- Bölüm tiplerini ve alanlarını `docs/tema-rehberi/bolumler.md` dosyasından öğren; yalnızca orada olan tipleri ve alanları kullan.
- Örnek olarak taslağa en yakın temanın `themes/<kaynak>/demo.json` dosyasına bak (cicekci, restoran, tamirci).
- `git checkout -b tema/<slug>` ile dal aç (main'de çalışma).

## 1. İskelet

```
php tools/tema.php yeni <slug> --ad="<Tema adı>" --kategori="<Kategori>" --kaynak=<en yakın tema>
```

## 2. theme.json

- `name`, `category`, `description`, `schema_type`, `version` (yeni tema 1.0.0), `changelog`.
- `options.colors`: primary, secondary, accent, bg, surface, text, muted, dark, border (+ koyu mod istendiyse `options.dark`, koyu ana renkte yazı rengi gerekiyorsa `on-primary`). Metin/arka plan, soluk metin/arka plan ve buton yazısı/ana renk kontrastı **en az 4.5** olmalı; kontrol bunu hesaplar.
- `options.fonts.heading/body`: Google Fonts adları.
- `sections`: temada kullanılabilecek bölüm tipleri (demo.json'da kullandıklarının hepsi burada olmalı).
- `collections`: taslaktaki koleksiyonlar (`label`, `singular`, `slug`, `icon`, `detail`, `cta_text`, `fields`). Alan tipleri bolumler.md'deki listeden.

## 3. demo.json

- `settings`: site_title, tagline, phone, whatsapp, email, address, working_hours, meta_description, header_cta_text/url, biz_* alanları. Kurgusal işletme bilgisi kullan; gerçek telefon/adres yazma (ör. 0212 555 xx xx).
- `menus.header` / `menus.footer`: yalnızca var olan sayfa adreslerine (`/adres`) ya da koleksiyon adresine bağlantı.
- `pages`: taslaktaki sayfalar; **tam bir** sayfada `"is_home": true`. Her bölüm `{"uid": "...", "type": "...", "data": {...}}`.
  - Her bölüme yeni ve benzersiz bir uid ver: `php -r 'echo "s_".bin2hex(random_bytes(5)), PHP_EOL;'`
  - Metinler taslaktaki tona uygun, gerçekçi ve Türkçe; başlıkta bir kelimeyi `*yıldız*` ile vurgula.
- `items.<koleksiyon>`: taslaktaki sayıda örnek öğe, alanları dolu (`title`, `slug`, `data`).
- Görseller: `https://` (lisansı ticari kullanıma uygun: Unsplash/Pexels) ya da `themes/<slug>/demo-assets/` altındaki dosya. `http://` ve `uploads/` kullanma.

## 4. style.css

`themes/<slug>/assets/style.css` içine yalnızca temaya özel dokunuşları yaz (başlık stili, kart köşeleri, vurgu detayları). Ortak düzen `themes/_base/assets/base.css`'te; onu kopyalama. CSS değişkenleri: `--c-primary`, `--c-bg`, `--c-text`, `--f-heading`… Mobil görünümü bozma.

## 5. Kontrol

```
php tools/tema.php kontrol <slug>
```

Hata kalmayana kadar düzelt. Uyarıları da gözden geçir (şemada olmayan alan sitede görünmez).

## 6. Görsel doğrulama

- Yerel sunucu açıkken `/demo/<slug>/` ve diğer sayfaları masaüstü (1280 px) ve telefon (375 px) genişliğinde aç; ekran görüntüsü al.
- Kontrol et: taşma yok, metinler okunuyor, görseller yükleniyor, menü ve butonlar doğru sayfaya gidiyor, koyu mod (varsa) okunuyor.
- Ana sayfanın masaüstü ekran görüntüsünü 1200×800 civarında kırpıp `themes/<slug>/preview.jpg` olarak kaydet (iskeletteki düz renk yer tutucunun yerine).

## 7. Testler ve PR

```
php tests/run.php
php tools/tema.php kontrol --hepsi
```

- Değişen dosyalar yalnızca `themes/<slug>/` ve `docs/taslaklar/<slug>.md` olmalı. `config.php`, `storage/`, `uploads/` commit edilmez.
- Commit → `git push -u origin tema/<slug>` → PR (`.github/pull_request_template.md` listesini doldur, ekran görüntülerini ekle, varsayımlarını yaz).
- PR'ı birleştirme; inceleme ve yayın ekibindir.

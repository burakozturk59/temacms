# Bölüm başvurusu

> Bu dosya `php tools/tema.php sema` ile üretilir; elle düzenlemeyin.

demo.json içindeki her bölüm şu biçimdedir:

```json
{"uid": "s_3fa9c01b2e", "type": "hero", "data": {"title": "…"}}
```

- **uid** zorunludur: `s_` + 10 küçük onaltılık hane, demo içinde benzersiz. Bir kez verildikten sonra değiştirilmez (müşteri siteleri yeni bölümleri bununla tanır).
- **data** yalnızca aşağıdaki alanları içerir. Her bölüm ayrıca `background` (default, light, dark, primary), `head_layout` (center, left, split) ve `anchor` alanlarını alabilir.
- **image** alanları `demo-assets/dosya.jpg` (tema klasöründe) ya da `https://` adresi olur.
- Başlıklarda bir kelimeyi vurgulamak için yıldız kullanılır: `En *taze* çiçekler`.

Alan tipleri: `text` tek satır · `textarea` çok satır · `richtext` biçimli metin · `image` görsel · `url` bağlantı (/sayfa ya da https://) · `number` sayı · `toggle` "1"/"0" · `select` seçeneklerden biri · `icon` simge adı · `color` #rrggbb · `collection` koleksiyon anahtarı · `repeater` öğe listesi.

Simgeler: `flower`, `leaf`, `gift`, `heart`, `truck`, `clock`, `phone`, `mail`, `map`, `star`, `wrench`, `car`, `shield`, `check`, `award`, `users`, `calendar`, `utensils`, `coffee`, `flame`, `sparkles`, `settings`, `zap`, `smile`, `tag`, `home`, `grid`, `info`, `image`, `user`

## `about` — Görsel + metin

Hakkımızda gibi yanında görsel olan metin alanı.

Kullanan temalar: cicekci, restoran, tamirci

| Alan | Tip | Etiket | Not |
|---|---|---|---|
| `eyebrow` | text | Üst etiket |  |
| `title` | text | Başlık |  |
| `text` | richtext | Metin |  |
| `image` | image | Görsel |  |
| `image2` | image | İkinci görsel (isteğe bağlı) |  |
| `image_position` | select | Görsel konumu | seçenekler: `left`, `right` · varsayılan: `left` |
| `badge_value` | text | Görsel rozeti değeri |  |
| `badge_label` | text | Görsel rozeti metni |  |
| `bullets` | repeater | Madde listesi |  |
| `bullets[].text` | text | Metin |  |
| `button_text` | text | Buton yazısı |  |
| `button_url` | url | Buton adresi |  |

## `collection_grid` — Koleksiyon listesi

Ürünler, hizmetler gibi koleksiyon öğelerini kart olarak listeler.

Kullanan temalar: cicekci, restoran, tamirci

| Alan | Tip | Etiket | Not |
|---|---|---|---|
| `eyebrow` | text | Üst etiket |  |
| `title` | text | Başlık |  |
| `subtitle` | textarea | Alt başlık |  |
| `collection` | collection | Koleksiyon |  |
| `category` | text | Sadece bu kategori |  |
| `limit` | number | En fazla öğe | varsayılan: `6` |
| `columns` | select | Sütun | seçenekler: `2`, `3`, `4` · varsayılan: `3` |
| `mobile_layout` | select | Mobil görünüm | seçenekler: `carousel`, `grid`, `list` · varsayılan: `carousel` |
| `show_filter` | toggle | Kategori filtresi göster |  |
| `button_text` | text | Alt buton yazısı |  |
| `button_url` | url | Alt buton adresi |  |

## `contact` — İletişim

İletişim bilgileri, form ve harita. Bilgiler Ayarlar > İletişim'den gelir.

Kullanan temalar: cicekci, restoran, tamirci

| Alan | Tip | Etiket | Not |
|---|---|---|---|
| `eyebrow` | text | Üst etiket |  |
| `title` | text | Başlık |  |
| `subtitle` | textarea | Alt başlık |  |
| `show_form` | toggle | Formu göster | varsayılan: `1` |
| `show_map` | toggle | Haritayı göster | varsayılan: `1` |
| `booking` | select | Form türü | seçenekler: `none`, `appointment`, `reservation` · varsayılan: `none` |
| `form_title` | text | Form başlığı | varsayılan: `Bize yazın` |
| `subject_options` | textarea | Konu seçenekleri (her satıra bir tane) | Boş bırakılırsa konu alanı gösterilmez. |
| `button_text` | text | Gönder butonu | varsayılan: `Gönder` |

## `cta` — Harekete geçirme bandı

Dikkat çekici başlık ve buton içeren bant.

Kullanan temalar: cicekci, restoran, tamirci

| Alan | Tip | Etiket | Not |
|---|---|---|---|
| `title` | text | Başlık |  |
| `text` | textarea | Metin |  |
| `image` | image | Arka plan görseli |  |
| `button_text` | text | Buton yazısı |  |
| `button_url` | url | Buton adresi |  |
| `show_phone` | toggle | Telefon butonu göster | varsayılan: `1` |

## `faq` — Sıkça sorulan sorular

Açılır kapanır soru-cevap listesi.

Kullanan temalar: cicekci, restoran, tamirci

| Alan | Tip | Etiket | Not |
|---|---|---|---|
| `eyebrow` | text | Üst etiket |  |
| `title` | text | Başlık |  |
| `subtitle` | textarea | Alt başlık |  |
| `items` | repeater | Sorular |  |
| `items[].question` | text | Soru |  |
| `items[].answer` | textarea | Cevap |  |

## `features` — Özellikler / Hizmet kutuları

İkonlu kutular halinde avantajlar veya hizmetler.

Kullanan temalar: cicekci, restoran, tamirci

| Alan | Tip | Etiket | Not |
|---|---|---|---|
| `eyebrow` | text | Üst etiket |  |
| `title` | text | Başlık |  |
| `subtitle` | textarea | Alt başlık |  |
| `columns` | select | Sütun | seçenekler: `2`, `3`, `4` · varsayılan: `3` |
| `style` | select | Stil | seçenekler: `cards`, `plain`, `inline`, `bento` · varsayılan: `cards` |
| `items` | repeater | Kutular |  |
| `items[].title` | text | Başlık |  |
| `items[].icon` | icon | İkon |  |
| `items[].text` | textarea | Metin |  |
| `items[].image` | image | Görsel (ikon yerine) |  |
| `items[].url` | url | Bağlantı |  |

## `gallery` — Galeri

Görsel galerisi, tıklayınca büyür.

Kullanan temalar: cicekci, restoran, tamirci

| Alan | Tip | Etiket | Not |
|---|---|---|---|
| `eyebrow` | text | Üst etiket |  |
| `title` | text | Başlık |  |
| `subtitle` | textarea | Alt başlık |  |
| `style` | select | Düzen | seçenekler: `grid`, `masonry` · varsayılan: `grid` |
| `columns` | select | Sütun | seçenekler: `2`, `3`, `4` · varsayılan: `3` |
| `images` | repeater | Görseller |  |
| `images[].caption` | text | Açıklama |  |
| `images[].image` | image | Görsel |  |

## `hero` — Hero (Karşılama)

Büyük başlık, görsel ve butonlar içeren giriş alanı.

Kullanan temalar: cicekci, restoran, tamirci

| Alan | Tip | Etiket | Not |
|---|---|---|---|
| `eyebrow` | text | Üst etiket |  |
| `title` | text | Başlık | Bir kelimeyi vurgulamak için yıldız içine alın: *taze* |
| `text` | textarea | Açıklama |  |
| `image` | image | Görsel |  |
| `card_title` | text | Görsel üstü kart başlığı | Görsel yanda yerleşiminde görselin üzerinde yüzen küçük kart. |
| `card_text` | text | Kart metni |  |
| `card_icon` | icon | Kart ikonu |  |
| `layout` | select | Yerleşim | seçenekler: `split`, `cover`, `center` · varsayılan: `split` |
| `height` | select | Yükseklik | seçenekler: `normal`, `tall`, `full` · varsayılan: `normal` |
| `button_text` | text | Buton 1 yazısı |  |
| `button_url` | url | Buton 1 adresi |  |
| `button2_text` | text | Buton 2 yazısı |  |
| `button2_url` | url | Buton 2 adresi |  |
| `badges` | repeater | Rozetler |  |
| `badges[].icon` | icon | İkon |  |
| `badges[].text` | text | Metin |  |

## `hours` — Çalışma saatleri

Gün gün açılış saatleri tablosu ve yanında görsel.

Kullanan temalar: cicekci, restoran, tamirci

| Alan | Tip | Etiket | Not |
|---|---|---|---|
| `eyebrow` | text | Üst etiket |  |
| `title` | text | Başlık |  |
| `text` | textarea | Açıklama |  |
| `image` | image | Görsel |  |
| `rows` | repeater | Saatler |  |
| `rows[].day` | text | Gün |  |
| `rows[].hours` | text | Saat |  |

## `marquee` — Kayan şerit

Yavaşça kayan anahtar kelimeler, markalar veya avantajlar bandı.

Kullanan temalar: cicekci, restoran, tamirci

| Alan | Tip | Etiket | Not |
|---|---|---|---|
| `style` | select | Boyut | seçenekler: `normal`, `large` · varsayılan: `normal` |
| `speed` | select | Hız | seçenekler: `slow`, `normal`, `fast` · varsayılan: `normal` |
| `direction` | select | Yön | seçenekler: `left`, `right` · varsayılan: `left` |
| `items` | repeater | Öğeler |  |
| `items[].text` | text | Metin |  |
| `items[].icon` | icon | İkon |  |

## `page_header` — Sayfa başlığı

İç sayfalar için başlık bandı.

Kullanan temalar: cicekci, restoran, tamirci

| Alan | Tip | Etiket | Not |
|---|---|---|---|
| `title` | text | Başlık |  |
| `text` | text | Alt metin |  |
| `image` | image | Arka plan görseli |  |
| `show_breadcrumb` | toggle | Sayfa yolunu (breadcrumb) göster | varsayılan: `1` |

## `price_list` — Fiyat listesi / Menü

Koleksiyon öğelerini kategoriye göre gruplu, fiyatlı liste olarak gösterir (restoran menüsü, hizmet fiyatları).

Kullanan temalar: restoran

| Alan | Tip | Etiket | Not |
|---|---|---|---|
| `eyebrow` | text | Üst etiket |  |
| `title` | text | Başlık |  |
| `subtitle` | textarea | Alt başlık |  |
| `collection` | collection | Koleksiyon |  |
| `style` | select | Görünüm | seçenekler: `tabs`, `columns` · varsayılan: `tabs` |
| `show_images` | toggle | Görselleri göster | varsayılan: `1` |
| `note` | text | Alt not |  |

## `pricing` — Paketler

Fiyat paketleri karşılaştırması.

Kullanan temalar: cicekci, tamirci

| Alan | Tip | Etiket | Not |
|---|---|---|---|
| `eyebrow` | text | Üst etiket |  |
| `title` | text | Başlık |  |
| `subtitle` | textarea | Alt başlık |  |
| `plans` | repeater | Paketler |  |
| `plans[].name` | text | Paket adı |  |
| `plans[].price` | text | Fiyat |  |
| `plans[].period` | text | Dönem / not |  |
| `plans[].featured` | toggle | Öne çıkar |  |
| `plans[].features` | textarea | Özellikler (her satıra bir tane) |  |
| `plans[].button_text` | text | Buton yazısı |  |
| `plans[].button_url` | url | Buton adresi |  |

## `scroll_gallery` — Yatay kaydırmalı galeri

Bölüm ekrana sabitlenir; aşağı kaydırdıkça kartlar yatayda akar. Mobilde kartlar alt alta sıralanır.

Kullanan temalar: cicekci, restoran, tamirci

| Alan | Tip | Etiket | Not |
|---|---|---|---|
| `eyebrow` | text | Üst etiket |  |
| `title` | text | Başlık | Bir kelimeyi vurgulamak için yıldız içine alın: *taze* |
| `subtitle` | textarea | Alt başlık |  |
| `card_size` | select | Kart boyutu | seçenekler: `normal`, `large`, `tall` · varsayılan: `normal` |
| `items` | repeater | Kartlar |  |
| `items[].image` | image | Görsel |  |
| `items[].tag` | text | Küçük etiket |  |
| `items[].title` | text | Başlık |  |
| `items[].text` | textarea | Kısa metin |  |
| `items[].url` | url | Bağlantı (isteğe bağlı) |  |
| `button_text` | text | Son kart buton yazısı | Doluysa galerinin sonuna bir yönlendirme kartı eklenir. |
| `button_url` | url | Son kart buton adresi |  |

## `scroll_story` — Sabitlenen hikâye

Görsel ekranda sabit kalır, yanındaki metin adımları kaydırdıkça değişir. Mobilde adımlar görselleriyle alt alta sıralanır.

Kullanan temalar: cicekci, restoran, tamirci

| Alan | Tip | Etiket | Not |
|---|---|---|---|
| `eyebrow` | text | Üst etiket |  |
| `title` | text | Başlık | Bir kelimeyi vurgulamak için yıldız içine alın: *taze* |
| `subtitle` | textarea | Alt başlık |  |
| `image` | image | Varsayılan görsel | Kendi görseli olmayan adımlarda bu görsel (veya bir önceki adımın görseli) gösterilir. |
| `image_position` | select | Görsel konumu | seçenekler: `left`, `right` · varsayılan: `left` |
| `steps` | repeater | Adımlar |  |
| `steps[].label` | text | Küçük etiket |  |
| `steps[].title` | text | Başlık |  |
| `steps[].text` | textarea | Metin |  |
| `steps[].image` | image | Adım görseli (isteğe bağlı) |  |
| `button_text` | text | Buton yazısı |  |
| `button_url` | url | Buton adresi |  |

## `scroll_text` — Kaydırdıkça dolan metin

Büyük bir cümle; sayfa kaydırıldıkça kelime kelime soluk renkten tam renge geçer.

Kullanan temalar: cicekci, restoran, tamirci

| Alan | Tip | Etiket | Not |
|---|---|---|---|
| `eyebrow` | text | Üst etiket |  |
| `text` | textarea | Cümle | Kısa ve güçlü bir cümle (en fazla 40-50 kelime önerilir). Vurgulamak istediğiniz kelimeyi yıldız içine alın: *taze* |
| `caption` | text | Alt yazı |  |
| `size` | select | Yazı boyutu | seçenekler: `normal`, `large` · varsayılan: `normal` |
| `align` | select | Hizalama | seçenekler: `left`, `center` · varsayılan: `left` |
| `button_text` | text | Buton yazısı |  |
| `button_url` | url | Buton adresi |  |

## `stats` — Sayılar

Rakamlarla başarılar (ör. 10.000+ mutlu müşteri).

Kullanan temalar: cicekci, restoran, tamirci

| Alan | Tip | Etiket | Not |
|---|---|---|---|
| `title` | text | Başlık (isteğe bağlı) |  |
| `items` | repeater | Sayılar |  |
| `items[].value` | text | Değer |  |
| `items[].label` | text | Etiket |  |

## `steps` — Adımlar / Süreç

Numaralı çalışma süreci.

Kullanan temalar: cicekci, restoran, tamirci

| Alan | Tip | Etiket | Not |
|---|---|---|---|
| `eyebrow` | text | Üst etiket |  |
| `title` | text | Başlık |  |
| `subtitle` | textarea | Alt başlık |  |
| `items` | repeater | Adımlar |  |
| `items[].title` | text | Başlık |  |
| `items[].text` | textarea | Metin |  |

## `team` — Ekip

Ekip üyeleri fotoğraf ve unvanlarıyla.

Kullanan temalar: cicekci, restoran, tamirci

| Alan | Tip | Etiket | Not |
|---|---|---|---|
| `eyebrow` | text | Üst etiket |  |
| `title` | text | Başlık |  |
| `subtitle` | textarea | Alt başlık |  |
| `items` | repeater | Üyeler |  |
| `items[].name` | text | Ad |  |
| `items[].role` | text | Unvan |  |
| `items[].photo` | image | Fotoğraf |  |

## `testimonials` — Müşteri yorumları

Puanlı müşteri yorumları.

Kullanan temalar: cicekci, restoran, tamirci

| Alan | Tip | Etiket | Not |
|---|---|---|---|
| `eyebrow` | text | Üst etiket |  |
| `title` | text | Başlık |  |
| `subtitle` | textarea | Alt başlık |  |
| `layout` | select | Görünüm | seçenekler: `grid`, `marquee` · varsayılan: `grid` |
| `items` | repeater | Yorumlar |  |
| `items[].name` | text | Ad |  |
| `items[].role` | text | Unvan / şehir |  |
| `items[].text` | textarea | Yorum |  |
| `items[].rating` | select | Puan | seçenekler: `5`, `4`, `3` · varsayılan: `5` |
| `items[].avatar` | image | Fotoğraf |  |

## `text` — Metin içeriği

Serbest biçimli zengin metin (KVKK, hakkımızda yazısı vb.).

Kullanan temalar: cicekci, restoran, tamirci

| Alan | Tip | Etiket | Not |
|---|---|---|---|
| `title` | text | Başlık |  |
| `content` | richtext | İçerik |  |
| `width` | select | Genişlik | seçenekler: `narrow`, `wide` · varsayılan: `narrow` |
| `align` | select | Hizalama | seçenekler: `left`, `center` · varsayılan: `left` |


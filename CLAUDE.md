# TemaCMS

Demo tabanlı kurulum yapan, WordPress benzeri ama kendi yazdığımız site oluşturucu. Saf PHP 8 + MySQL/MariaDB,
**hiçbir bağımlılık yok** (Composer/npm eklenmez); paylaşımlı hostingte (Hostinger) çalışır. Arayüz ve
kullanıcıya görünen tüm metinler **Türkçe**.

## Yapı

- `core/` çekirdek sınıflar (`core/load.php` hepsini yükler), `admin/` yönetim paneli, `install/` kurulum sihirbazı
- `themes/_base/` ortak bölüm kütüphanesi (`sections/<tip>/{schema.json,view.php}`), şablonlar ve CSS/JS
- `themes/<slug>/` temalar: yalnızca theme.json, demo.json, assets/style.css, preview.jpg, demo-assets/ (PHP yok)
- `tools/tema.php` tema araçları, `build.php` sürüm paketi ve imzalı güncelleme beslemesi
- `tests/` sıfır bağımlılıklı testler

## Komutlar

```
php tests/run.php [filtre]                         # testler (DB testleri tt_ önekiyle)
TEMACMS_TEST_DB=127.0.0.1:3307:temacms_test:root: php tests/run.php   # ayrı test veritabanıyla
php tools/tema.php kontrol --hepsi                 # tema kontrolü
php -S localhost:8090 router.php                   # yerel sunucu
```

## Kurallar

- `config.php`, `storage/`, `uploads/`, `dist/` asla commit edilmez. Gizli anahtar/parola koda yazılmaz.
- Her iş ayrı dalda yapılır ve PR ile gelir; `main`'e doğrudan gönderilmez, birleştirme insan onayıyla olur.
- Önce test yazılır (`tests/*Test.php`, test adı → closure döndüren dizi), sonra kod. `php tests/run.php` yeşil kalmalı.
- Yeni veritabanı değişikliği `core/Schema.php` içinde yeni bir migration adımı ve `VERSION` artışıyla yapılır.
- Güvenlik: tüm sorgular hazır ifade, tüm formlar CSRF, tüm çıktılar `e()` ile escape.
- **Yeni tema / demo işi** için `.claude/skills/yeni-demo/SKILL.md` adımlarını izle; ekip süreci `docs/tema-rehberi/README.md`.

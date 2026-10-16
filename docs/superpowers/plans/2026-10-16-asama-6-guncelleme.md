# Aşama 6 — Tek tıkla güncelleme ve "Demodan içerik al" Uygulama Planı

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Müşteri siteleri yönetim panelinden tek tıkla, imzası doğrulanmış sürüm paketleriyle (yedek alarak, sorun olursa geri dönerek) güncellenebilsin; kurulu temanın demosuna sonradan eklenen sayfa, bölüm ve öğeleri mevcut içeriği ezmeden seçerek alabilsin.

**Architecture:** `build.php` imzalı güncelleme paketi ve bir **güncelleme beslemesi** (`dist/feed/feed.json` + zip) üretir; besleme statik dosyadır, herhangi bir alan adına yüklenir. Siteler beslemeyi okur, Ed25519 imzasını gömülü açık anahtarla doğrular, kod + veritabanı yedeği alır, dosyaları güvenli şekilde değiştirir, kendine HTTP sağlık isteği atar ve başarısızsa otomatik geri alır. Demo senkronu, demo bölümlerine verilen kalıcı `uid` değerleriyle demo.json ile veritabanını karşılaştırır; yeni sayfa/öğeler taslak, yeni bölümler gizli olarak eklenir.

**Tech Stack:** PHP 8 (bağımlılık yok), `ext-sodium` (Ed25519), `ZipArchive`, cURL, PDO/MySQL. Testler için sıfır bağımlılıklı CLI test koşucusu (`php tests/run.php`).

**Spec:** Ayrı spec dosyası yok; gereksinimler bu konuşmada onaylandı ve aşağıda "Gereksinimler" başlığında özetlendi.

## Gereksinimler (onaylanan kapsam)

1. Panelde "Güncelleme var: vX.Y.Z" bildirimi + sürüm notları; tek tıkla kurulum.
2. Paket imzalı olmalı; imzası veya özeti tutmayan paket hiçbir dosyaya dokunmadan reddedilir.
3. Kurulumdan önce kod + veritabanı yedeği; hata olursa otomatik, istenirse elle geri alma.
4. Sürüm kanalı: `stable` (varsayılan) ve `beta`; siteler `main`'den değil yayınlanmış sürümlerden güncellenir.
5. "Demodan içerik al": kurulu temanın güncel demo.json'undaki yeni sayfa, bölüm ve koleksiyon öğelerini listele; seçileni ekle; mevcut içeriğin üzerine asla yazma.
6. Tema sürüm notları panelde görünür (theme.json `changelog`).

## Global Constraints

- Saf PHP 8.0+ uyumlu kod, Composer/npm bağımlılığı yok; paylaşımlı hostingte çalışmalı (`exec`/`shell_exec` kullanılmaz).
- `config.php`, `uploads/`, `storage/`, `install/` ve kökteki `.htaccess` güncelleyici tarafından **asla** yazılmaz/silinmez.
- İmza: Ed25519 (`sodium_crypto_sign_detached`). İmzalanan mesaj tam olarak: `"temacms-update\n{version}\n{channel}\n{sha256}\n{size}"`.
- Gizli anahtar asla depoya girmez: varsayılan yolu `~/.temacms/update-signing.key` (ya da `TEMACMS_SIGN_KEY` ortam değişkeni). Açık anahtar `core/update-key.php` içinde `UPDATE_PUBLIC_KEY` sabiti (base64).
- Besleme adresi: `config.php` içindeki `update_url`, yoksa `core/update-key.php` içindeki `UPDATE_FEED_URL`. Yalnızca `https://`; `debug=true` iken `http://localhost` ve `http://127.0.0.1` de kabul edilir.
- Güncelleme kurma ve geri alma yalnızca admin rolüyle, CSRF + **mevcut parolanın yeniden girilmesiyle** yapılır.
- Kullanıcıya görünen tüm metinler Türkçe; mevcut panel bileşenleri (`card`, `alert`, `btn`, toast) kullanılır.
- `APP_VERSION` bu aşamada `1.6.0` olur.
- Testler: `php tests/run.php` sıfır hatayla bitmeli. DB testleri yerel veritabanında `tt_` önekiyle çalışır ve tablolarını sonunda siler.

## Review Focus

1. **Hosting kendine HTTP isteğini engelliyor** (loopback kapalı): sağlık kontrolü ağ hatası verirse geri alma yapılmamalı; güncelleme "doğrulanamadı" uyarısıyla tamamlanmalı (Task 4 testi: `health_network_error_keeps_update`).
2. **max_execution_time kurulum ortasında kesiyor:** `storage/update.lock` kalıcı kalır; 15 dakikadan eski kilit bayat sayılmalı, site bakım sayfasında takılı kalmamalı (Task 4 testi: `stale_lock_is_ignored`, Task 5 doğrulaması).
3. **Kopyalama yarıda hata veriyor** (disk dolu, izin yok): o ana kadar yazılmış dosyalar yedekten geri gelmeli (Task 4 testi: `copy_failure_restores_files`).
4. **Müşteri demo sayfasını çok değiştirmiş / eski kurulumda uid yok:** diff onlarca sahte "yeni bölüm" göstermemeli; aynı indekste aynı tipte uid'siz bölüm "mevcut" sayılmalı, reddedilenler bir daha listelenmemeli (Task 7 testleri: `legacy_sections_match_by_type_and_index`, `dismissed_not_listed`).
5. **Kanal beta→stable değişimi daha eski sürüm gösteriyor:** asla sürüm düşürme önerilmemeli (Task 4 testi: `older_or_equal_version_not_offered`).

---

## Dosya yapısı

| Dosya | Sorumluluk |
|---|---|
| `core/load.php` (yeni) | `bootstrap.php`'deki tüm `require` listesi; testler ve bootstrap ortak kullanır |
| `core/Release.php` (yeni) | Paketlenecek dosya listesi, paket manifesti, imza mesajı, imzalama/doğrulama (build.php ve Updater ortak) |
| `core/update-key.php` (yeni) | `UPDATE_PUBLIC_KEY`, `UPDATE_FEED_URL` sabitleri |
| `core/Backup.php` (yeni) | Kod dosyalarını zip'leme, DB'yi SQL'e dökme ve geri yükleme, eski yedekleri budama |
| `core/Updater.php` (yeni) | Besleme kontrolü, indirme, doğrulama, güvenli açma, uygulama, kilit, sağlık kontrolü, geri alma |
| `core/DemoSync.php` (yeni) | Demo ↔ veritabanı farkı, seçili içeriği ekleme, reddetme |
| `build.php` | `--keygen`, `--release=<kanal>` ve `--notes=` seçenekleri; `Release` sınıfını kullanır |
| `core/Importer.php` | Bölümlere `uid` atama; `prepare()` ile tekil veri için görsel işleme |
| `core/Exporter.php` | Bölüm `uid` değerlerini korur/üretir |
| `admin/controllers.php`, `admin/router.php` | Güncelleme ve demo senkron eylemleri |
| `admin/views/update.php`, `admin/views/demo_sync.php` (yeni) | Arayüzler |
| `admin/views/dashboard.php`, `admin/views/layout.php`, `admin/views/themes.php`, `admin/views/_section_card.php` | Bildirim, menü, bağlantı, uid alanı |
| `core/Site.php` | Güncelleme kilidi varken ziyaretçiye bakım sayfası |
| `tests/run.php`, `tests/lib.php`, `tests/*Test.php` (yeni) | Test koşucusu ve testler |

---

### Task 1: Test koşucusu ve ortak yükleyici

**Files:**
- Create: `core/load.php`, `tests/run.php`, `tests/lib.php`, `tests/SmokeTest.php`
- Modify: `core/bootstrap.php:15-33` (require satırları → `require CORE . '/load.php';`)

**Interfaces:**
- Produces:
  - `tests/lib.php`: `eq(mixed $expected, mixed $actual, string $msg = ''): void`, `ok(bool $cond, string $msg = ''): void`, `throws(callable $fn, string $class = Throwable::class): Throwable`, `tmpdir(): string` (scratch altında, test sonunda silinir), `test_db(): void` (config.php'deki bağlantıya `prefix => 'tt_'` ile bağlanır, `Schema::install` çalıştırır, `register_shutdown_function` ile `tt_` tablolarını düşürür).
  - Test dosyası sözleşmesi: `tests/XTest.php` bir `array<string, callable>` döndürür; anahtar test adıdır.
  - `php tests/run.php [filtre]` → her test için `✓ Dosya::ad` / `✗ Dosya::ad — mesaj`, çıkış kodu hata varsa 1.
  - `tests/run.php` sabitleri (`ROOT`, `CORE`, `THEMES`, `UPLOADS`, `STORAGE`, `CONFIG_FILE`, `APP_VERSION`) tanımlar ve `core/load.php`'yi yükler; session/header başlatmaz.

- [ ] **Step 1:** `tests/SmokeTest.php` yaz: `'helpers_loaded' => fn() => eq('merhaba-dunya', slugify('Merhaba Dünya'))` ve `'db_fixture' => function () { test_db(); ok((bool)DB::value("SHOW TABLES LIKE 'tt_pages'")); }`.
- [ ] **Step 2:** `php tests/run.php` → `tests/run.php` olmadığı için hata.
- [ ] **Step 3:** `core/load.php`, `tests/lib.php`, `tests/run.php` yaz; `bootstrap.php` require listesini `load.php`'ye taşı.
- [ ] **Step 4:** `php tests/run.php` → 2 ✓. Ayrıca `curl -s -o /dev/null -w '%{http_code}' http://localhost:8090/` → `200` (site bozulmadı).
- [ ] **Step 5:** Commit: `git add core/load.php core/bootstrap.php tests && git commit -m "Test koşucusu ve ortak yükleyici"`

---

### Task 2: Release — paket manifesti, imza ve besleme üretimi

**Files:**
- Create: `core/Release.php`, `core/update-key.php`, `tests/ReleaseTest.php`
- Modify: `build.php` (dosya toplama `Release::files()`'a taşınır; yeni seçenekler), `.gitignore` (değişmez; `dist/` zaten hariç)

**Interfaces:**
- Produces:
  - `Release::files(string $root, bool $forUpdate): list<string>` — mevcut `collect()` mantığı; `$forUpdate` ise `install/`, `uploads/`, `storage/` ve kök `.htaccess` hariç.
  - `Release::manifest(string $root, list<string> $files, string $version): array{product:string, version:string, files: array<string,string>}` — dosya yolu → sha256.
  - `Release::message(string $version, string $channel, string $sha256, int $size): string` — Global Constraints'teki biçim.
  - `Release::safeEntry(string $path): bool` — `..`, `\`, mutlak yol, NUL, `config.php`, kök `.htaccess`, `install/`, `uploads/`, `storage/` ile başlayan girişler `false`.
  - `Release::sign(string $message, string $secretKeyB64): string` (base64 imza), `Release::verify(string $message, string $sigB64, string $publicKeyB64): bool` (hatalı base64/uzunlukta `false`, istisna yok).
  - Paket zip'inin kökünde `temacms-package.json` (= `manifest()` çıktısı) bulunur.
  - `core/update-key.php`: `const UPDATE_PUBLIC_KEY = '<base64>'; const UPDATE_FEED_URL = '';` (boşsa güncelleme kontrolü "besleme ayarlı değil" der).
  - Besleme biçimi (`dist/feed/feed.json`):
    ```json
    {"product":"temacms","channels":{"stable":{"version":"1.6.0","url":"temacms-1.6.0-guncelleme.zip","sha256":"…","size":123,"signature":"…","notes":"…","released":"2026-10-16","min_php":"8.0"}}}
    ```
    `url` beslemeye göre göreli veya mutlak olabilir. `--release=beta` yalnızca `beta` girdisini günceller, diğer kanalı korur (mevcut `dist/feed/feed.json` okunur).
  - CLI: `php build.php` (eskisi gibi iki zip), `php build.php --keygen` (anahtar dosyası yoksa oluşturur, `chmod 600`, açık anahtarı yazdırır; varsa üzerine yazmayı reddeder), `php build.php --release=stable --notes="…"` (zip + `dist/feed/` üretir, imzalar).

- [ ] **Step 1: Testleri yaz** (`tests/ReleaseTest.php`)
  - `sign_verify_roundtrip`: `sodium_crypto_sign_keypair()` ile anahtar; `verify(message('1.6.0','stable',str_repeat('a',64),10), sign(...), pub)` → `true`.
  - `tampered_sha_fails`: aynı imza, sha256'nın bir karakteri değişik mesajla → `false`.
  - `wrong_key_fails` ve `garbage_signature_fails` (`'xx'`) → `false`, istisna yok.
  - `private_paths_rejected`: `safeEntry` için `config.php`, `.htaccess`, `uploads/a`, `storage/a`, `install/a`, `/etc/x`, `a\\b`, `core/../../x` → `false`; `core/a.php`, `themes/_base/x.css`, `index.php` → `true`.
  - `update_files_exclude_private`: `files(ROOT, true)` içinde `config.php`, `.htaccess`, `uploads/`, `storage/`, `install/`, `build.php`, `tests/`, `docs/` ile başlayan hiçbir yol yok; `core/bootstrap.php` var.
  - `manifest_hashes`: `manifest(ROOT, ['index.php'], '9.9.9')['files']['index.php'] === hash_file('sha256', ROOT.'/index.php')`.
- [ ] **Step 2:** `php tests/run.php Release` → FAIL (`Release` yok).
- [ ] **Step 3:** `core/Release.php`, `core/update-key.php` yaz; `build.php`'yi `Release` ile yeniden düzenle (`tests/` ve `docs/` de paket dışı), `--keygen` ve `--release` ekle.
- [ ] **Step 4:** `php tests/run.php Release` → PASS. Sonra `TEMACMS_SIGN_KEY=$SCRATCH/k php build.php --keygen` ve `TEMACMS_SIGN_KEY=$SCRATCH/k php build.php --release=stable --notes=deneme` → `dist/feed/feed.json` ve zip oluşur; zip içinde `temacms-package.json` var (`unzip -l`).
- [ ] **Step 5: Gerçek anahtar** — kullanıcının makinesinde `php build.php --keygen` çalıştır, yazdırılan açık anahtarı `core/update-key.php`'ye koy. (Gizli anahtar `~/.temacms/` altında kalır; kullanıcıya yedeklemesi söylenir.)
- [ ] **Step 6:** Commit: `git add core/Release.php core/update-key.php build.php tests/ReleaseTest.php && git commit -m "İmzalı güncelleme paketi ve besleme üretimi"`

---

### Task 3: Backup — kod ve veritabanı yedeği

**Files:**
- Create: `core/Backup.php`, `tests/BackupTest.php`

**Interfaces:**
- Consumes: `Release::files(string $root, bool $forUpdate)`, `Release::safeEntry(string $path)`.
- Produces:
  - `Backup::create(string $root, string $label): string` — `storage/backups/update-{label}-{YmdHis}/` dizini oluşturur, içine `files.zip` (= `Release::files($root, true)`), `db.sql`, `meta.json` (`{version, created_at, db_version, prefix}`) yazar; dizin yolunu döner.
  - `Backup::dumpDb(string $file): void` — yalnızca geçerli önekli tablolar; `SHOW CREATE TABLE` + 200 satırlık `INSERT` grupları; satır satır yazar (belleğe toplamaz).
  - `Backup::restoreDb(string $file): void` — önekli tabloları `DROP` edip dosyayı ifade ifade çalıştırır (`;\n` ayracı; dump bu ayırıcıyı garantiler).
  - `Backup::restoreFiles(string $root, string $dir): void` — `files.zip`'i köke açar (her giriş `Release::safeEntry` ile süzülür).
  - `Backup::list(string $root): list<array{id:string, dir:string, version:string, created_at:string}>` (yeniden eskiye), `Backup::prune(string $root, int $keep = 3): void` (yalnızca `update-` ile başlayanları budar).

- [ ] **Step 1: Testleri yaz** (`tests/BackupTest.php`, `test_db()` kullanır)
  - `db_roundtrip`: `tt_pages`'e Türkçe karakter ve `'` / `\` içeren bir satır ekle → `dumpDb` → satırı sil ve başka satır ekle → `restoreDb` → tablo yalnızca ilk satırı içerir, metin birebir aynı.
  - `dump_only_prefixed`: aynı DB'de `zz_x` tablosu oluştur; dump dosyasında `zz_x` geçmez; testin sonunda `zz_x` silinir.
  - `files_zip_excludes_private`: geçici kök dizinde `config.php`, `uploads/a.jpg`, `core/a.php` → zip içinde yalnızca `core/a.php`.
  - `prune_keeps_three`: 5 sahte `update-*` dizini → `prune` sonrası en yeni 3 kalır, `manual-x` dizinine dokunulmaz.
- [ ] **Step 2:** `php tests/run.php Backup` → FAIL.
- [ ] **Step 3:** `core/Backup.php` yaz. (Test için `Backup` kökü parametre alır; `STORAGE` sabitine değil `$root . '/storage'` yoluna yazar.)
- [ ] **Step 4:** `php tests/run.php Backup` → PASS.
- [ ] **Step 5:** Commit: `git add core/Backup.php tests/BackupTest.php && git commit -m "Güncelleme öncesi kod ve veritabanı yedeği"`

---

### Task 4: Updater — kontrol, doğrulama, uygulama, geri alma

**Files:**
- Create: `core/Updater.php`, `tests/UpdaterTest.php`

**Interfaces:**
- Consumes: `Release::message/verify/manifest/safeEntry`, `Backup::create/restoreFiles/restoreDb/prune`.
- Produces:
  - `new Updater(string $root, array $opts = [])` — `$opts`: `feed_url`, `public_key`, `channel` (`stable|beta`), `current` (varsayılan `APP_VERSION`), `fetch` (`callable(string $url, ?string $saveTo): string`, varsayılan cURL), `health` (`callable(): array{ok:bool, network_error:bool, version:?string}`, varsayılan kendine HTTP isteği), `allow_http` (bool).
  - `Updater::fromConfig(array $config): self` — `config.php` + ayarlar (`update_channel`) + sabitlerden kurar.
  - `check(bool $force = false): ?array` — beslemeden kanal girdisini getirir, `version_compare($entry['version'], current, '>')` ise girdiyi döner, değilse `null`. Sonuç `Settings` içinde `update_cache` (`{checked_at, entry}`) olarak 12 saat saklanır; `$force` önbelleği atlar. `min_php` sağlanmıyorsa girdi `blocked => 'PHP x gerekli'` ile döner.
  - `download(array $entry): string` — zip'i `storage/updates/` altına indirir (en fazla 50 MB, 120 sn, TLS doğrulamalı, ≤3 yönlendirme), boyut + sha256 + imza doğrular; herhangi biri tutmazsa dosyayı silip `RuntimeException('Paket doğrulanamadı: …')` atar.
  - `install(array $entry): array{version:string, backup:string, health:string}` — sıra: kilit al (`storage/update.lock`, `flock` + zaman damgası; 15 dk'dan eski kilit bayattır) → `download` → zip'i `storage/updates/staging-{v}/` altına aç (her giriş `Release::safeEntry`, her dosya manifest sha256'sıyla karşılaştırılır, manifest dışı dosya reddedilir) → `Backup::create` → dosyaları geçici ad + `rename` ile kopyala → eski kurulumun `storage/installed-files.json` listesinde olup yeni manifestte olmayan dosyaları sil (yalnızca `core/`, `admin/`, `themes/` altında) → `installed-files.json` yaz → `opcache_reset()` → sağlık kontrolü. `health` değeri `ok | unverified | rolled_back`. Kilit her durumda bırakılır; staging silinir; `Backup::prune(3)`.
    - Kopyalama sırasında istisna → `Backup::restoreFiles` ve istisnayı yeniden at.
    - Sağlık `ok=false` ve `network_error=false` (veya sürüm ≠ yeni sürüm) → dosyaları ve `db_version` değiştiyse DB'yi geri yükle, `health = 'rolled_back'` ve `RuntimeException('Güncelleme doğrulanamadı, önceki sürüme dönüldü.')`.
    - `network_error=true` → geri alma yok, `health = 'unverified'`.
  - `rollback(string $backupId): void` — dosya + DB geri yükleme (kilitle).
  - `static locked(string $root): bool` — taze kilit var mı (Site için).
  - Varsayılan sağlık kontrolü: `storage/update-health.json` içine tek kullanımlık rastgele token yazar, `GET {site_url}/{ADMIN_PATH}/update/health?t={token}` çağırır; beklenen yanıt `{"ok":true,"version":"…"}`.

- [ ] **Step 1: Testleri yaz** (`tests/UpdaterTest.php`; geçici kökte sahte kurulum: `core/a.php` "v1", `config.php`, `.htaccess`, `uploads/x.jpg`, `storage/`; test anahtar çifti; `fetch` sahte besleme ve test içinde `ZipArchive` ile üretilmiş paketi döndürür; `test_db()`)
  - `newer_version_offered`: besleme 1.7.0, current 1.6.0 → `check()['version'] === '1.7.0'`.
  - `older_or_equal_version_not_offered`: 1.6.0 ve 1.5.9 → `null`.
  - `channel_selects_entry`: besleme stable 1.6.1 + beta 1.7.0-beta.1, `channel=beta` → `1.7.0-beta.1`.
  - `bad_signature_rejected_nothing_written`: imza başka anahtarla → `throws(RuntimeException)`; `core/a.php` hâlâ "v1", `storage/updates/` boş, yedek dizini yok.
  - `zip_slip_rejected`: pakette `../evil.php` girişi (manifest ve imza geçerli) → istisna, kök dışında `evil.php` yok.
  - `install_replaces_and_deletes`: eski `installed-files.json` = [`core/a.php`,`core/old.php`]; paket = [`core/a.php` "v2", `core/new.php`] → `a.php` "v2", `new.php` var, `old.php` silindi, `config.php`/`.htaccess`/`uploads/x.jpg` değişmedi, `health === 'ok'`.
  - `failed_health_rolls_back`: `health` → `['ok'=>false,'network_error'=>false]` → istisna; `core/a.php` "v1", `core/new.php` yok.
  - `health_network_error_keeps_update`: `network_error=true` → dönüş `health === 'unverified'`, `a.php` "v2".
  - `copy_failure_restores_files`: hedefte `core/b.php` dizin olarak var (dosya yazılamaz), pakette `core/a.php` "v2" ve `core/b.php` → istisna; `a.php` "v1".
  - `stale_lock_is_ignored`: 20 dk önceki damgalı kilit dosyası → `locked()` `false`, `install` çalışır; taze kilit → `install` `RuntimeException('Başka bir güncelleme sürüyor')`.
  - `rollback_restores_db`: kurulumdan sonra `tt_settings` içine satır ekle → `rollback($backup)` → satır yok.
- [ ] **Step 2:** `php tests/run.php Updater` → FAIL.
- [ ] **Step 3:** `core/Updater.php` yaz; `core/load.php`'ye `Release`, `Backup`, `Updater`, `update-key.php` ekle.
- [ ] **Step 4:** `php tests/run.php` → tümü PASS.
- [ ] **Step 5:** Commit: `git add core/Updater.php core/load.php tests/UpdaterTest.php && git commit -m "Updater: imzalı paket doğrulama, yedekli kurulum, otomatik geri alma"`

---

### Task 5: Güncelleme arayüzü

**Files:**
- Create: `admin/views/update.php`
- Modify: `admin/router.php`, `admin/controllers.php` (`update`, `updateCheck`, `updateInstall`, `updateHealth`, `updateRollback`, `settingsFields` içine `update_channel`), `admin/views/layout.php` (Sistem altında "Güncellemeler" + rozet), `admin/views/dashboard.php` (bildirim), `admin/assets/admin.js` (panel açılışında arka planda kontrol), `admin/assets/admin.css`, `core/Site.php` (`Updater::locked(ROOT)` iken bakım sayfası), `core/maintenance.php` (kilitliyken başlık "Kısa bir bakım yapıyoruz")

**Interfaces:**
- Consumes: `Updater::fromConfig`, `check`, `install`, `rollback`, `locked`; `Backup::list`.
- Produces (rotalar, hepsi admin; POST olanlar CSRF ister):
  - `GET update` → mevcut sürüm, kanal, son kontrol zamanı, mevcut güncelleme (sürüm, tarih, notlar düz metin `nl2br(e())`), yedek listesi + "Geri al".
  - `POST update/check` → `check(true)`; JSON (`Accept: application/json`) ya da yönlendirme. Yanıt: `{available:bool, version?:string, notes?:string}`.
  - `POST update/install` → `password` alanı `password_verify` ile doğrulanır (hatalıysa toast "Parola hatalı", hiçbir şey yapılmaz) → `install()` → başarılıysa toast "TemaCMS {v} kuruldu", `unverified` ise uyarı toast'ı.
  - `GET update/health?t=` → oturum gerektirmez; token `storage/update-health.json` ile `hash_equals` ve 5 dk geçerlilik; yanıt `{"ok":true,"version":APP_VERSION}`, aksi halde 403. Token tek kullanımlık.
  - `POST update/rollback/{id}` → parola doğrulama → `rollback`.
  - `update_channel` ayarı: Ayarlar → yeni "Güncellemeler" grubu, `select` (`stable` "Kararlı (önerilen)", `beta` "Beta — yeni özellikler önce gelir").
  - Panel bildirimi: `admin.js` her panel yüklemesinde `update_cache` 12 saatten eskiyse `update/check`'e arka planda istek atar (sayfa yüklenmesini bekletmez); güncelleme varsa layout'taki "Güncellemeler" yanında rozet ve Genel bakış'ta "TemaCMS {v} hazır — Notları gör" kartı.

- [ ] **Step 1:** Rota/eylem/görünümleri yaz.
- [ ] **Step 2: Yerel uçtan uca doğrulama** — test anahtarıyla besleme üret (`TEMACMS_SIGN_KEY=$SCRATCH/k php build.php --release=stable`), `dist/feed`'i `php -S localhost:8091 -t dist/feed` ile sun; projeyi `$SCRATCH/musteri` altına kopyala, `APP_VERSION`'ı `1.5.9` yap, `config.php`'ye `debug=>true, update_url=>'http://localhost:8091/feed.json', update_public_key=><test açık anahtar>` ekle, `php -S localhost:8092` ile çalıştır. Tarayıcıda: bildirim görünür → yanlış parola reddedilir → doğru parolayla kurulum → sürüm 1.6.0, toast başarılı, `storage/backups/update-1.5.9-*` var → "Geri al" → sürüm 1.5.9. Kurulum sırasında ziyaretçi sayfası 503 bakım döner (kilit dosyasını elle oluşturup `curl -I` ile).
- [ ] **Step 3:** `curl` ile: CSRF'siz `POST update/install` → 419/hata; editör rolüyle `GET update` → 403; `update/health` geçersiz token → 403.
- [ ] **Step 4:** Commit: `git commit -m "Panelde tek tıkla güncelleme, sürüm kanalı ve geri alma"`

---

### Task 6: Bölümlere kalıcı uid

**Files:**
- Modify: `core/Importer.php` (bölüm `uid` korunur, yoksa üretilir; `prepare()`), `core/Exporter.php` (uid korunur/üretilir), `admin/views/_section_card.php` (gizli `[uid]` alanı), `admin/controllers.php:846-849` (`pageRowFromPost` uid'i taşır), `admin/controllers.php` `presetData` (demo hazır bölümü demo uid'ini taşır, kayıtlı hazır bölüm yeni uid alır), `themes/*/demo.json` (tüm bölümlere uid eklenir)
- Create: `tests/SectionUidTest.php`

**Interfaces:**
- Produces:
  - `section_uid(): string` (`core/helpers.php`) → `'s_' . bin2hex(random_bytes(5))`; geçerlilik deseni `/^s_[a-f0-9]{10}$/`.
  - Bölüm biçimi: `{"uid":"s_…","type":"…","hidden":false,"data":{…}}`.
  - `Importer::prepare(array $data): array` — tek bir sayfa/bölüm/öğe verisindeki uzak görselleri paralel indirir ve `demo-assets/` görsellerini medyaya alır (mevcut `collect` + `Media::fetchMany` + `walk`'un herkese açık sarmalı).

- [ ] **Step 1: Testleri yaz** (`test_db()`)
  - `import_keeps_demo_uid`: geçici bir temanın demo.json'unda `uid:"s_aaaaaaaaaa"` olan bölüm → import sonrası `tt_pages.sections[0].uid === 's_aaaaaaaaaa'`.
  - `import_generates_missing_uid`: uid'siz bölüm → desene uyan uid.
  - `export_preserves_uid`: import → `(new Exporter($slug))->build(false)` → aynı uid.
- [ ] **Step 2:** `php tests/run.php SectionUid` → FAIL.
- [ ] **Step 3:** Uygula; mevcut üç demo.json'a tek seferlik betikle uid ekle (betik scratch'te kalır, commit'lenmez).
- [ ] **Step 4:** Testler PASS. Panelde bir sayfayı kaydet → DB'de uid'ler değişmeden kalır (`DB` sorgusu ile karşılaştır).
- [ ] **Step 5:** Commit: `git commit -m "Bölümlere kalıcı uid (demo senkronu için)"`

---

### Task 7: DemoSync — fark ve ekleme

**Files:**
- Create: `core/DemoSync.php`, `tests/DemoSyncTest.php`
- Modify: `core/load.php`

**Interfaces:**
- Consumes: `Importer::demoData`, `Importer::prepare`, `Revisions::snapshot`, `section_uid`.
- Produces:
  - `DemoSync::diff(string $slug): array{pages: list<array{slug,title,sections:int}>, sections: list<array{uid,page_id,page_title,type,label,after_uid:?string}>, items: list<array{collection,slug,title}>}`
    - Yeni sayfa: demo sayfa slug'ı DB'de yok.
    - Yeni bölüm: demo sayfasıyla aynı slug'lı DB sayfasında (veya başka herhangi bir sayfada) bu uid yok **ve** DB sayfasında aynı indekste aynı tipte uid'siz bölüm yok (eski kurulum eşleşmesi). `after_uid` = demodaki önceki bölümün uid'i.
    - Yeni öğe: `(collection, slug)` DB'de yok; koleksiyon temada tanımlı değilse atlanır.
    - `Settings` `demo_sync_dismissed_{slug}` listesindeki anahtarlar (`page:slug`, `section:uid`, `item:coll/slug`) hariç.
  - `DemoSync::apply(string $slug, array $pick, bool $downloadImages): list<string>` — `$pick = ['pages'=>[slug], 'sections'=>[uid], 'items'=>["coll/slug"]]`. Sayfalar `status=draft`, `is_home=0`; bölümler `hidden=true` olarak `after_uid`'in arkasına (yoksa sona), sayfa değişmeden önce `Revisions::snapshot('page', id, row)`; öğeler `status=draft`, `sort` = koleksiyonun sonu. Slug çakışmasında `-2`, `-3` eki. Seçilip diff'te olmayan anahtar sessizce atlanır. Dönüş: Türkçe günlük satırları.
  - `DemoSync::dismiss(string $slug, list<string> $keys): void`, `DemoSync::pendingCount(string $slug): int` (sonucu `demo_sync_cache` içinde demo.json `filemtime` ile önbelleğe alır).

- [ ] **Step 1: Testleri yaz** (`test_db()`, geçici tema: 2 sayfa, 3 bölüm, 2 öğe; önce import)
  - `fresh_import_has_no_diff`: import sonrası `diff` tüm listeler boş.
  - `new_demo_content_listed`: demo.json'a yeni sayfa, mevcut sayfaya 2. sıraya yeni bölüm, yeni öğe ekle → her listede 1 kayıt, bölümün `after_uid`'i 1. bölümün uid'i.
  - `customer_edits_not_listed`: müşteri mevcut bölümün metnini değiştirip sırasını çevirmiş → diff boş.
  - `legacy_sections_match_by_type_and_index`: DB bölümlerinden uid'leri sil → diff'te bölüm yok.
  - `deleted_by_customer_is_listed_then_dismissed`: müşteri bir demo bölümünü silmiş → listelenir; `dismiss` sonrası listelenmez (`dismissed_not_listed`).
  - `apply_adds_safely`: `apply` → yeni sayfa `draft`, yeni bölüm `hidden=true` ve doğru sırada, mevcut bölümlerin `data`'sı birebir aynı, sayfa için 1 revizyon, öğe `draft`; ardından `diff` boş.
  - `apply_slug_conflict`: müşteri aynı slug'lı başka sayfa oluşturmuşsa demo sayfası zaten "var" sayılır (listelenmez); öğe slug'ı farklı koleksiyonda çakışmaz.
- [ ] **Step 2:** FAIL. **Step 3:** `core/DemoSync.php` yaz. **Step 4:** `php tests/run.php` → tümü PASS.
- [ ] **Step 5:** Commit: `git commit -m "DemoSync: demodaki yeni içeriği bulma ve güvenli ekleme"`

---

### Task 8: "Demodan içerik al" arayüzü ve tema sürüm notları

**Files:**
- Create: `admin/views/demo_sync.php`
- Modify: `admin/router.php` (`themes/sync` GET/POST, `themes/sync-dismiss` POST), `admin/controllers.php`, `admin/views/themes.php` (etkin tema kartında "Demodan içerik al (N yeni)" butonu + `changelog`), `admin/views/dashboard.php` (N>0 ise "Temanızın demosunda N yeni içerik var" kartı), `themes/*/theme.json` (`changelog` alanı)

**Interfaces:**
- Consumes: `DemoSync::diff/apply/dismiss/pendingCount`.
- Produces:
  - `theme.json` → `"changelog": [{"version":"1.1.0","date":"2026-10-16","notes":"…"}]` (yeniden eskiye); themes sayfasında son 3 kayıt.
  - `GET themes/sync`: üç grup (Yeni sayfalar / Mevcut sayfalara yeni bölümler / Yeni öğeler), her satır onay kutusu + "Canlı önizle" bağlantısı (`/demolar/{slug}` sayfasına) + "Bir daha gösterme". Üstte bilgi kutusu: "Eklenen sayfa ve öğeler taslak, bölümler gizli olarak eklenir; kontrol edip yayınlarsınız. Mevcut içeriğiniz değişmez." Liste boşsa "Demonuzla güncelsiniz" boş durumu.
  - `POST themes/sync` → `apply` → toast'ta günlük; eklenen sayfaların düzenleme bağlantıları.
  - Editör rolü de kullanabilir (içerik işlemi), ama `Auth::require()` ile oturum şart.

- [ ] **Step 1:** Uygula.
- [ ] **Step 2: Doğrula** — yerel sitede çiçekçi demo.json'una geçici bir bölüm ve ürün ekle → Genel bakış kartı "2 yeni içerik" → sync sayfasında seç, ekle → sayfa düzenleyicide bölüm gizli olarak görünür, ürün taslak → kart kaybolur. Demo.json değişikliğini geri al. Ekran görüntüsü (masaüstü + 375 px).
- [ ] **Step 3:** Commit: `git commit -m "Demodan içerik al ekranı ve tema sürüm notları"`

---

### Task 9: Belgeler, sürüm ve PR

**Files:**
- Modify: `README.md` ("Güncelleme yayınlama" ve "Müşteri sitesini güncelleme" bölümleri), `core/bootstrap.php` (`APP_VERSION` → `1.6.0`), `themes/*/theme.json` (sürüm + changelog)

- [ ] **Step 1:** README'ye yayın akışını yaz: `php build.php --release=stable --notes="…"` → `dist/feed/` içeriğini besleme alan adına yükle (Hostinger Dosya Yöneticisi/FTP) → siteler 12 saat içinde görür. Gizli anahtar yedekleme uyarısı; anahtar kaybolursa yeni anahtarlı sürüm elle (zip) kurulmalı.
- [ ] **Step 2:** `php tests/run.php` → tümü PASS; `php build.php` → iki zip üretilir, `tests/` ve `docs/` pakette yok (`unzip -l | grep -c tests/` → 0).
- [ ] **Step 3:** Commit, `asama-6/guncelleme` dalını gönder, PR aç (kullanıcı onayı olmadan birleştirme yok).

---

## Kullanıcının karar vermesi gereken tek konu

**Besleme nerede barınacak?** Depo private olduğu için GitHub Releases müşteri sitelerinden indirilemez. Plan varsayılanı: kendi alan adınızda statik bir klasör (ör. `https://guncelleme.<alanadiniz>/feed.json`). Paketler imzalı olduğundan barındırma yerinin güvenilir olması gerekmez; ancak zip herkese açık URL'de durur (kodunuz indirilebilir). Kodu gizli tutmak isterseniz sonraki adımda site başına lisans anahtarıyla korunan indirme eklenebilir — bu aşamada kapsam dışı.

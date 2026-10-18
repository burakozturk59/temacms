<?php
declare(strict_types=1);

/** Public site routes. */
final class Site
{
    public static function dispatch(string $path): void
    {
        // Maintenance mode: visitors get the "coming soon" page; logged-in users see the site
        if ((self::maintenance() || Updater::locked(ROOT)) && !Auth::check()
            && !in_array($path, ['robots.txt', 'manifest.webmanifest', 'sitemap.xml'], true) && !preg_match('#^app-icon-\d+\.png$#', $path)) {
            self::maintenancePage();
        }
        Sitemap::route($path);
        if ($path === 'manifest.webmanifest') {
            self::manifest();
        }
        if (preg_match('#^app-icon-(180|192|512)\.png$#', $path, $m)) {
            self::appIcon((int)$m[1]);
        }
        if ($path === 'form/contact' && is_post()) {
            self::contact();
        }
        if ($path === 'form/slots') {
            self::slots();
        }
        Redirects::handle($path);
        if ($path === 'blog' || str_starts_with($path, 'blog/')) {
            self::blog($path);
        }

        // Single page
        if ($path === '') {
            $page = DB::one('SELECT * FROM {pages} WHERE is_home = 1 AND status = "published" LIMIT 1')
                ?? DB::one('SELECT * FROM {pages} WHERE status = "published" ORDER BY sort LIMIT 1');
        } elseif (!str_contains($path, '/')) {
            $page = DB::one('SELECT * FROM {pages} WHERE slug = ? AND status = "published"', [$path]);
            if ($page && $page['is_home']) {
                redirect(url(''));
            }
        } else {
            $page = null;
        }

        // Admin preview of drafts
        if (!$page && isset($_GET['preview']) && Auth::check() && !str_contains($path, '/')) {
            $page = DB::one('SELECT * FROM {pages} WHERE slug = ?', [$path ?: '__none__']);
        }

        if ($page) {
            echo Theme::renderPage($page);
            exit;
        }

        // Collection item detail: /{collection-slug}/{item-slug}
        $parts = explode('/', $path);
        if (count($parts) === 2) {
            foreach (Theme::collections() as $key => $c) {
                if (($c['slug'] ?? $key) === $parts[0] && !empty($c['detail'])) {
                    $item = DB::one('SELECT * FROM {items} WHERE collection = ? AND slug = ? AND status = "published"', [$key, $parts[1]]);
                    if ($item) {
                        echo Theme::renderItem(Theme::collection($key), $item);
                        exit;
                    }
                }
            }
        }

        Redirects::log404($path);
        abort(404);
    }

    public static function maintenance(): bool
    {
        return !DemoPreview::active() && (string)setting('maintenance_mode', '0') === '1';
    }

    private static function maintenancePage(): never
    {
        http_response_code(503);
        header('Retry-After: ' . (Updater::locked(ROOT) ? '300' : '3600'));
        header('Cache-Control: no-store');
        header('Content-Type: text/html; charset=utf-8');
        echo render_file(CORE . '/maintenance.php');
        exit;
    }

    private static function contact(): never
    {
        $back = safe_back((string)($_POST['_back'] ?? '/'));
        $ajax = str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
        $messages = [
            'ok' => 'Mesajınız alındı. En kısa sürede dönüş yapacağız.',
            'invalid' => 'Lütfen işaretli alanları kontrol edin.',
            'expired' => 'Oturum süresi doldu. Sayfayı yenileyip tekrar deneyin.',
            'limit' => 'Çok fazla mesaj gönderildi. Lütfen biraz sonra tekrar deneyin.',
        ];
        $finish = function (string $status, array $errors = []) use ($ajax, $back, $messages) {
            if ($ajax) {
                json_out(['ok' => $status === 'ok', 'status' => $status, 'message' => $messages[$status], 'errors' => (object)$errors], $status === 'ok' ? 200 : 422);
            }
            redirect(url($back) . (str_contains($back, '?') ? '&' : '?') . 'form=' . $status . '#iletisim-formu');
        };

        $t = $_POST['_csrf'] ?? '';
        if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
            $finish('expired');
        }
        // Honeypot + minimum fill time: pretend success to bots
        if (!empty($_POST['website']) || (time() - (int)($_POST['_ts'] ?? 0)) < 3) {
            $finish('ok');
        }
        $recent = (int)DB::value('SELECT COUNT(*) FROM {messages} WHERE ip = ? AND created_at > (NOW() - INTERVAL 10 MINUTE)', [rate_ip(client_ip())]);
        if ($recent >= 5) {
            $finish('limit');
        }
        $booking = in_array($_POST['_booking'] ?? '', ['appointment', 'reservation'], true) ? $_POST['_booking'] : 'none';
        $name = mb_substr(trim(strip_tags((string)($_POST['name'] ?? ''))), 0, 150);
        $msg = mb_substr(trim(strip_tags((string)($_POST['message'] ?? ''))), 0, 5000);
        $rawEmail = trim((string)($_POST['email'] ?? ''));
        $email = filter_var($rawEmail, FILTER_VALIDATE_EMAIL) ?: null;
        $phone = mb_substr(preg_replace('/[^0-9+\s()\-]/', '', (string)($_POST['phone'] ?? '')), 0, 50) ?: null;

        $errors = [];
        if ($name === '') {
            $errors['name'] = 'Adınızı yazın.';
        }
        if ($rawEmail !== '' && !$email) {
            $errors['email'] = 'Geçerli bir e-posta adresi yazın.';
        }
        if ($phone !== null && strlen(preg_replace('/\D/', '', $phone)) < 10) {
            $errors['phone'] = 'Telefon numarası eksik görünüyor.';
        }
        if (!$email && !$phone && !isset($errors['email']) && !isset($errors['phone'])) {
            $errors['phone'] = 'Telefon veya e-postadan en az birini yazın.';
        }
        if ($booking === 'none' && $msg === '') {
            $errors['message'] = 'Mesajınızı yazın.';
        }
        $meta = [];
        if ($booking !== 'none') {
            $date = (string)($_POST['date'] ?? '');
            $time = (string)($_POST['time'] ?? '');
            $d = DateTime::createFromFormat('!Y-m-d', $date);
            if (!$d || $d->format('Y-m-d') !== $date) {
                $errors['date'] = 'Bir tarih seçin.';
            } elseif ($date < date('Y-m-d')) {
                $errors['date'] = 'Geçmiş bir tarih seçilemez.';
            }
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
                $errors['time'] = 'Bir saat seçin.';
            } elseif (!isset($errors['date']) && !Booking::isAvailable($date, $time)) {
                $errors['time'] = 'Bu saat dolu ya da randevuya kapalı. Lütfen başka bir saat seçin.';
            }
            $meta = ['booking' => $booking, 'date' => $date, 'time' => $time];
            if ($booking === 'reservation') {
                $guests = (int)($_POST['guests'] ?? 0);
                if ($guests < 1 || $guests > 50) {
                    $errors['guests'] = 'Kişi sayısı 1–50 arasında olmalı.';
                }
                $meta['guests'] = $guests;
            }
        }
        if (Privacy::formConsent() && ($_POST['consent'] ?? '') !== '1') {
            $errors['consent'] = 'Devam etmek için onay kutusunu işaretleyin.';
        }
        if ($errors) {
            $finish('invalid', $errors);
        }
        if (Privacy::formConsent()) {
            $meta['consent_at'] = date('c');
        }
        $subject = mb_substr(trim(strip_tags((string)($_POST['subject'] ?? ''))), 0, 200) ?: null;
        if ($booking !== 'none' && !$subject) {
            $subject = $booking === 'reservation' ? 'Rezervasyon talebi' : 'Randevu talebi';
        }
        $bookingId = null;
        $pdo = DB::pdo();
        $row = [
            'name' => $name, 'email' => $email, 'phone' => $phone, 'subject' => $subject,
            'message' => $msg !== '' ? $msg : '—', 'page' => mb_substr($back, 0, 200), 'ip' => rate_ip(client_ip()),
            'meta' => null, 'created_at' => date('Y-m-d H:i:s'),
        ];
        if ($booking !== 'none') {
            // booking and message are stored together: a failed message insert must not leave the slot taken
            $pdo->beginTransaction();
            try {
                $bookingId = Booking::create([
                    'name' => $name, 'phone' => $phone, 'email' => $email, 'service' => $subject, 'date' => $meta['date'], 'time' => $meta['time'],
                    'guests' => $meta['guests'] ?? null, 'note' => $msg, 'ip' => rate_ip(client_ip()),
                ], false);
                $meta['booking_id'] = $bookingId;
                $messageId = DB::insert('messages', ['meta' => json_encode($meta, JSON_UNESCAPED_UNICODE)] + $row);
                DB::update('bookings', ['message_id' => $messageId], ['id' => $bookingId]);
                $pdo->commit();
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $finish('invalid', ['time' => $ex instanceof PDOException ? 'Bu saat az önce doldu ya da kaydedilemedi. Lütfen başka bir saat seçin.' : $ex->getMessage()]);
            }
        } else {
            $messageId = DB::insert('messages', ['meta' => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null] + $row);
        }
        $to = (string)setting('notify_email', '');
        // at most 30 notification mails an hour: a flood fills the inbox list, not the mailbox (and keeps SMTP off blacklists)
        $mailsThisHour = (int)DB::value('SELECT COUNT(*) FROM {messages} WHERE created_at > (NOW() - INTERVAL 1 HOUR)');
        if ($to !== '' && filter_var($to, FILTER_VALIDATE_EMAIL) && $mailsThisHour <= 30) {
            $lines = ["Ad: $name", 'E-posta: ' . ($email ?? '—'), 'Telefon: ' . ($phone ?? '—')];
            if ($subject) {
                $lines[] = "Konu: $subject";
            }
            if (!empty($meta['date'])) {
                $lines[] = 'Tarih: ' . date('d.m.Y', strtotime($meta['date'])) . ' ' . $meta['time'] . (isset($meta['guests']) ? ' · ' . $meta['guests'] . ' kişi' : '');
            }
            Mailer::send($to, ($subject ?: 'Yeni mesaj') . ': ' . $name, implode("\n", $lines) . "\n\n" . $msg, $email);
        }
        $finish('ok');
    }

    /** /blog, /blog/<slug>, /blog/feed.xml */
    private static function blog(string $path): never
    {
        if ($path === 'blog/feed.xml') {
            header('Content-Type: application/rss+xml; charset=utf-8');
            echo Blog::rss();
            exit;
        }
        if ($path === 'blog') {
            $page = max(1, (int)($_GET['sayfa'] ?? 1));
            $data = Blog::published($page);
            if ($page > 1 && !$data['posts']) {
                abort(404);
            }
            echo Theme::renderBlog($data);
            exit;
        }
        $slug = substr($path, 5);
        $post = !str_contains($slug, '/') ? Blog::find($slug, isset($_GET['preview']) && Auth::check()) : null;
        if (!$post) {
            Redirects::log404($path);
            abort(404);
        }
        echo Theme::renderPost($post);
        exit;
    }

    /** Free times of a day for the booking form: GET form/slots?date=YYYY-MM-DD */
    private static function slots(): never
    {
        header('Cache-Control: no-store');
        $date = (string)($_GET['date'] ?? '');
        if (!Booking::managed() || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            json_out(['managed' => Booking::managed(), 'slots' => []], Booking::managed() ? 422 : 200);
        }
        json_out(['managed' => true, 'date' => $date, 'slots' => Booking::slots($date)]);
    }

    /** Web app manifest so the site can be added to the home screen like an app. */
    private static function manifest(): never
    {
        $c = Theme::options()['colors'] ?? [];
        $name = (string)setting('site_title', 'Site');
        $short = (string)setting('app_name', '') ?: (mb_strlen($name) <= 12 ? $name : explode(' ', $name)[0]);
        header('Content-Type: application/manifest+json; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        echo json_encode([
            'name' => $name,
            'short_name' => $short,
            'description' => (string)setting('meta_description', ''),
            'lang' => 'tr',
            'start_url' => url('') ?: '/',
            'scope' => url('') ?: '/',
            'display' => 'standalone',
            'background_color' => $c['bg'] ?? '#ffffff',
            'theme_color' => $c['bg'] ?? '#ffffff',
            'icons' => [
                ['src' => url('app-icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => url('app-icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => url('app-icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * Home-screen icon: the uploaded app icon (resized), else the logo on the theme background,
     * else a monogram on the primary colour. Cached in storage/cache.
     */
    private static function appIcon(int $size): never
    {
        $c = Theme::options()['colors'] ?? [];
        $src = (string)(setting('app_icon', '') ?: '');
        $logo = (string)setting('logo', '');
        $title = (string)setting('site_title', 'S');
        $key = md5(implode('|', [$size, $src, $logo, $title, json_encode($c), APP_VERSION]));
        $dir = STORAGE . '/cache';
        $file = "$dir/icon-$size-$key.png";
        if (!is_file($file) && function_exists('imagecreatetruecolor')) {
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $hex = fn(string $h, string $d) => sscanf(preg_match('/^#[0-9a-f]{6}$/i', $h) ? $h : $d, '#%02x%02x%02x');
            $im = imagecreatetruecolor($size, $size);
            $local = fn(string $p) => ($p !== '' && str_starts_with($p, 'uploads/') && !str_contains($p, '..') && is_file(ROOT . '/' . $p)) ? ROOT . '/' . $p : null;
            $load = function (?string $f) {
                if (!$f) {
                    return null;
                }
                return match (strtolower(pathinfo($f, PATHINFO_EXTENSION))) {
                    'png' => @imagecreatefrompng($f), 'jpg', 'jpeg' => @imagecreatefromjpeg($f), 'webp' => @imagecreatefromwebp($f), default => null,
                } ?: null;
            };
            if ($img = $load($local($src))) {
                imagecopyresampled($im, $img, 0, 0, 0, 0, $size, $size, imagesx($img), imagesy($img));
            } elseif ($img = $load($local($logo))) {
                [$r, $g, $b] = $hex($c['bg'] ?? '', '#ffffff');
                imagefill($im, 0, 0, imagecolorallocate($im, $r, $g, $b));
                $box = (int)($size * 0.62);
                $ratio = min($box / imagesx($img), $box / imagesy($img));
                $w = (int)(imagesx($img) * $ratio);
                $h = (int)(imagesy($img) * $ratio);
                imagecopyresampled($im, $img, (int)(($size - $w) / 2), (int)(($size - $h) / 2), 0, 0, $w, $h, imagesx($img), imagesy($img));
            } else {
                [$r, $g, $b] = $hex($c['primary'] ?? '', '#333333');
                imagefill($im, 0, 0, imagecolorallocate($im, $r, $g, $b));
                $white = imagecolorallocate($im, 255, 255, 255);
                $letter = mb_strtoupper(mb_substr(trim($title) ?: 'S', 0, 1));
                $font = null;
                foreach ([THEMES . '/_base/assets/icon-font.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf', '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf', '/System/Library/Fonts/Supplemental/Arial Bold.ttf'] as $f) {
                    if (is_file($f)) {
                        $font = $f;
                        break;
                    }
                }
                if ($font && function_exists('imagettftext')) {
                    $pt = $size * 0.42;
                    $bb = imagettfbbox($pt, 0, $font, $letter);
                    $tw = $bb[2] - $bb[0];
                    $th = $bb[1] - $bb[7];
                    imagettftext($im, $pt, 0, (int)(($size - $tw) / 2 - $bb[0]), (int)(($size + $th) / 2 - $bb[1]), $white, $font, $letter);
                } else {
                    imagefilledellipse($im, (int)($size / 2), (int)($size / 2), (int)($size * .34), (int)($size * .34), $white);
                }
            }
            imagepng($im, $file);
        }
        if (!is_file($file)) {
            abort(404);
        }
        header('Content-Type: image/png');
        header('Cache-Control: public, max-age=86400');
        readfile($file);
        exit;
    }

}

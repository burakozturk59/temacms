<?php
declare(strict_types=1);

/**
 * Minimal dependency-free mailer. Uses SMTP (STARTTLS / implicit SSL, AUTH LOGIN) when
 * an SMTP host is set in Ayarlar → E-posta, otherwise falls back to PHP mail().
 * Plain-text UTF-8 messages only.
 */
final class Mailer
{
    private const TIMEOUT = 15;

    public static string $lastError = '';

    /** @var resource|null */
    private static $sock = null;

    public static function smtpEnabled(): bool
    {
        return trim((string)setting('smtp_host', '')) !== '';
    }

    public static function send(string $to, string $subject, string $body, ?string $replyTo = null): bool
    {
        self::$lastError = '';
        $to = self::cleanAddress($to);
        if ($to === null) {
            self::$lastError = 'Geçersiz alıcı adresi.';
            return false;
        }
        $replyTo = $replyTo !== null ? self::cleanAddress($replyTo) : null;
        $from = self::cleanAddress((string)setting('smtp_from', ''))
            ?? self::cleanAddress((string)setting('smtp_user', ''))
            ?? 'noreply@' . self::host();
        $fromName = trim(str_replace(["\r", "\n"], '', (string)setting('site_title', 'Web sitesi')));
        $subject = self::encodeHeader(str_replace(["\r", "\n"], ' ', $subject));
        $body = str_replace(["\r\n", "\r"], "\n", $body);

        $headers = [
            'Date: ' . date('r'),
            'From: ' . ($fromName !== '' ? self::encodeHeader($fromName) . ' ' : '') . '<' . $from . '>',
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . self::host() . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        if ($replyTo) {
            $headers[] = 'Reply-To: <' . $replyTo . '>';
        }
        $encoded = rtrim(chunk_split(base64_encode($body), 76, "\r\n"));

        if (!self::smtpEnabled()) {
            if (!function_exists('mail') || !@mail($to, $subject, $encoded, implode("\r\n", array_slice($headers, 1)))) {
                self::$lastError = 'PHP mail() ile gönderilemedi. Sunucuda e-posta gönderimi kapalı olabilir; SMTP ayarlarını kullanın.';
                return false;
            }
            return true;
        }

        $data = implode("\r\n", array_merge($headers, ['To: <' . $to . '>', 'Subject: ' . $subject])) . "\r\n\r\n" . $encoded;
        try {
            self::smtp($from, $to, $data);
            return true;
        } catch (RuntimeException $e) {
            self::$lastError = $e->getMessage();
            return false;
        } finally {
            if (self::$sock) {
                @fclose(self::$sock);
                self::$sock = null;
            }
        }
    }

    private static function smtp(string $from, string $to, string $data): void
    {
        $host = trim((string)setting('smtp_host', ''));
        $secure = (string)setting('smtp_secure', 'tls');
        $port = (int)setting('smtp_port', 0) ?: match ($secure) { 'ssl' => 465, 'none' => 25, default => 587 };
        $user = (string)setting('smtp_user', '');
        $pass = (string)setting('smtp_pass', '');

        $ctx = stream_context_create(['ssl' => ['peer_name' => $host, 'verify_peer' => true, 'verify_peer_name' => true]]);
        $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $sock = @stream_socket_client($remote, $errno, $errstr, self::TIMEOUT, STREAM_CLIENT_CONNECT, $ctx);
        if (!$sock) {
            throw new RuntimeException("SMTP sunucusuna bağlanılamadı ($host:$port): " . ($errstr ?: 'bilinmeyen hata'));
        }
        self::$sock = $sock;
        stream_set_timeout($sock, self::TIMEOUT);

        self::expect(null, [220]);
        $ehlo = self::expect('EHLO ' . self::host(), [250]);
        if ($secure === 'tls') {
            if (!preg_match('/^250[ -]STARTTLS/mi', $ehlo)) {
                throw new RuntimeException('Sunucu STARTTLS desteklemiyor. Şifreleme olarak SSL veya "Yok" seçin.');
            }
            self::expect('STARTTLS', [220]);
            if (!@stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new RuntimeException('TLS bağlantısı kurulamadı (sertifika doğrulanamadı olabilir).');
            }
            self::expect('EHLO ' . self::host(), [250]);
        }
        if ($user !== '') {
            self::expect('AUTH LOGIN', [334]);
            self::expect(base64_encode($user), [334]);
            self::expect(base64_encode($pass), [235], 'Kimlik doğrulama başarısız: kullanıcı adı veya şifre hatalı.');
        }
        self::expect('MAIL FROM:<' . $from . '>', [250]);
        self::expect('RCPT TO:<' . $to . '>', [250, 251]);
        self::expect('DATA', [354]);
        // Dot-stuffing: lines starting with "." get an extra dot
        self::expect(preg_replace('/^\./m', '..', $data) . "\r\n.", [250]);
        self::write('QUIT');
    }

    private static function write(string $line): void
    {
        if (@fwrite(self::$sock, $line . "\r\n") === false) {
            throw new RuntimeException('SMTP bağlantısı koptu.');
        }
    }

    /** Sends a command (null = just read) and checks the reply code. Returns the full reply. */
    private static function expect(?string $cmd, array $codes, string $error = ''): string
    {
        if ($cmd !== null) {
            self::write($cmd);
        }
        $reply = '';
        while (($line = fgets(self::$sock, 1024)) !== false) {
            $reply .= $line;
            // Multi-line replies use "250-"; the last line has a space after the code
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        $code = (int)substr($reply, 0, 3);
        if (!in_array($code, $codes, true)) {
            if ($reply === '') {
                throw new RuntimeException('SMTP sunucusu yanıt vermedi (zaman aşımı).');
            }
            throw new RuntimeException($error !== '' ? $error : 'SMTP hatası: ' . trim(mb_substr($reply, 0, 300)));
        }
        return $reply;
    }

    private static function cleanAddress(string $email): ?string
    {
        $email = trim($email);
        return $email !== '' && !preg_match('/[\r\n<>]/', $email) && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    private static function encodeHeader(string $v): string
    {
        return preg_match('/[^\x20-\x7e]/', $v) ? '=?UTF-8?B?' . base64_encode($v) . '?=' : $v;
    }

    private static function host(): string
    {
        $h = preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
        $h = preg_replace('/[^a-z0-9.\-]/i', '', (string)$h);
        return $h !== '' ? $h : 'localhost';
    }
}

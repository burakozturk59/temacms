<?php
declare(strict_types=1);

final class Auth
{
    private const MAX_ATTEMPTS = 5;
    private const LOCK_MINUTES = 15;
    private const IDLE_TIMEOUT = 7200; // 2 saat

    public static function user(): ?array
    {
        static $user = false;
        if ($user !== false) {
            return $user;
        }
        $id = $_SESSION['uid'] ?? null;
        if (!$id) {
            return $user = null;
        }
        if (time() - ($_SESSION['last_seen'] ?? 0) > self::IDLE_TIMEOUT
            || ($_SESSION['ua'] ?? '') !== hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '')) {
            self::logout();
            return $user = null;
        }
        $_SESSION['last_seen'] = time();
        $row = DB::one('SELECT id, name, email, role, password FROM {users} WHERE id = ?', [$id]);
        // a password change (or a deleted user) ends every other session of that account
        if (!$row || !hash_equals(self::passwordMark($row['password']), (string)($_SESSION['pw'] ?? ''))) {
            self::logout();
            return $user = null;
        }
        unset($row['password']);
        return $user = $row;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function isAdmin(): bool
    {
        return (self::user()['role'] ?? '') === 'admin';
    }

    /**
     * Locked when this IP failed 5 times for this e-mail, when one IP tries many accounts (20), or when an account is
     * attacked from many IPs (25). An attacker elsewhere can no longer lock the real admin out with 5 tries.
     */
    public static function isLocked(string $email): bool
    {
        DB::query('DELETE FROM {login_attempts} WHERE created_at < (NOW() - INTERVAL 1 DAY)');
        $since = 'created_at > (NOW() - INTERVAL ' . self::LOCK_MINUTES . ' MINUTE)';
        $ip = rate_ip(client_ip());
        return (int)DB::value("SELECT COUNT(*) FROM {login_attempts} WHERE ip = ? AND email = ? AND $since", [$ip, $email]) >= self::MAX_ATTEMPTS
            || (int)DB::value("SELECT COUNT(*) FROM {login_attempts} WHERE ip = ? AND $since", [$ip]) >= 20
            || (int)DB::value("SELECT COUNT(*) FROM {login_attempts} WHERE email = ? AND $since", [$email]) >= 25;
    }

    public static function attempt(string $email, string $password): bool|string
    {
        $email = mb_strtolower(trim($email));
        if (self::isLocked($email)) {
            return 'Çok fazla hatalı deneme. Lütfen ' . self::LOCK_MINUTES . ' dakika sonra tekrar deneyin.';
        }
        $u = DB::one('SELECT * FROM {users} WHERE email = ?', [$email]);
        // verify against a dummy hash for unknown e-mails, so timing does not reveal which accounts exist
        $ok = password_verify($password, $u['password'] ?? self::dummyHash());
        if (!$u || !$ok) {
            DB::insert('login_attempts', ['ip' => rate_ip(client_ip()), 'email' => $email, 'created_at' => date('Y-m-d H:i:s')]);
            usleep(random_int(200000, 500000));
            return false;
        }
        if (password_needs_rehash($u['password'], PASSWORD_DEFAULT)) {
            $u['password'] = password_hash($password, PASSWORD_DEFAULT);
            DB::update('users', ['password' => $u['password']], ['id' => $u['id']]);
        }
        DB::delete('login_attempts', ['email' => $email]);
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        $_SESSION['last_seen'] = time();
        $_SESSION['ua'] = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
        $_SESSION['pw'] = self::passwordMark($u['password']);
        unset($_SESSION['_csrf']);
        DB::update('users', ['last_login' => date('Y-m-d H:i:s')], ['id' => $u['id']]);
        return true;
    }

    /** A hash with the current default cost, so unknown e-mails take as long as real ones. */
    public static function dummyHash(): string
    {
        static $h = null;
        return $h ??= password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
    }

    /** Session marker derived from the stored password hash (the hash itself never goes into the session). */
    public static function passwordMark(string $hash): string
    {
        return hash_hmac('sha256', $hash, 'temacms-session');
    }

    public static function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
    }

    public static function require(bool $adminOnly = false): void
    {
        if (!self::check()) {
            redirect(admin_url('login'));
        }
        if ($adminOnly && !self::isAdmin()) {
            http_response_code(403);
            exit('Bu işlem için yetkiniz yok.');
        }
    }
}

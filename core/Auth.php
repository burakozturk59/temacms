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
        $user = DB::one('SELECT id, name, email, role FROM {users} WHERE id = ?', [$id]);
        return $user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function isAdmin(): bool
    {
        return (self::user()['role'] ?? '') === 'admin';
    }

    public static function isLocked(string $email): bool
    {
        $n = (int)DB::value(
            'SELECT COUNT(*) FROM {login_attempts} WHERE (ip = ? OR email = ?) AND created_at > (NOW() - INTERVAL ' . self::LOCK_MINUTES . ' MINUTE)',
            [client_ip(), $email]
        );
        return $n >= self::MAX_ATTEMPTS;
    }

    public static function attempt(string $email, string $password): bool|string
    {
        $email = mb_strtolower(trim($email));
        if (self::isLocked($email)) {
            return 'Çok fazla hatalı deneme. Lütfen ' . self::LOCK_MINUTES . ' dakika sonra tekrar deneyin.';
        }
        $u = DB::one('SELECT * FROM {users} WHERE email = ?', [$email]);
        if (!$u || !password_verify($password, $u['password'])) {
            DB::insert('login_attempts', ['ip' => client_ip(), 'email' => $email, 'created_at' => date('Y-m-d H:i:s')]);
            usleep(random_int(200000, 500000));
            return false;
        }
        if (password_needs_rehash($u['password'], PASSWORD_DEFAULT)) {
            DB::update('users', ['password' => password_hash($password, PASSWORD_DEFAULT)], ['id' => $u['id']]);
        }
        DB::delete('login_attempts', ['email' => $email]);
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        $_SESSION['last_seen'] = time();
        $_SESSION['ua'] = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
        unset($_SESSION['_csrf']);
        DB::update('users', ['last_login' => date('Y-m-d H:i:s')], ['id' => $u['id']]);
        return true;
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

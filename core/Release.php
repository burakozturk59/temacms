<?php
declare(strict_types=1);

/**
 * Release packaging and verification, shared by build.php (signing side) and Updater (site side).
 * Update packages are signed with Ed25519 over Release::message(); the site embeds only the public key.
 */
final class Release
{
    /** Never shipped in any package. */
    private const SKIP = ['.git', '.github', '.claude', '.superpowers', 'dist', 'tests', 'docs', 'tools', 'CLAUDE.md', 'config.php', 'router.php', 'build.php', 'build.sh', '.gitignore'];
    private const JUNK = ['.DS_Store', 'Thumbs.db'];

    /**
     * Project-relative file paths to package, sorted.
     * $forUpdate leaves out everything an update must never touch (install/, uploads/, storage/, root .htaccess).
     * @return list<string>
     */
    public static function files(string $root, bool $forUpdate): array
    {
        $root = rtrim($root, '/');
        $files = [];
        $it = new RecursiveIteratorIterator(
            new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
                function (SplFileInfo $f) use ($root) {
                    $rel = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($root))), '/');
                    if (in_array($rel, self::SKIP, true) || in_array($f->getFilename(), self::JUNK, true) || $f->isLink()) {
                        return false;
                    }
                    // uploads/ and storage/ ship empty: only their protection files
                    if (preg_match('#^(uploads|storage)/(.+)$#', $rel, $m)) {
                        return in_array($m[2], ['.htaccess', '.gitkeep'], true);
                    }
                    return true;
                }
            ),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($it as $f) {
            if ($f->isFile()) {
                $files[] = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($root))), '/');
            }
        }
        if ($forUpdate) {
            $files = array_filter($files, fn($f) => self::safeEntry($f));
        }
        $files = array_values($files);
        sort($files);
        return $files;
    }

    /**
     * Files a fresh install counts as "ours" (written to storage/installed-files.json by the installer), so the
     * first update can also delete files a release dropped. Only core/, admin/, themes/ and root-level files.
     * @return list<string>
     */
    public static function installedList(string $root): array
    {
        return array_values(array_filter(self::files($root, true), fn($f) => !str_contains($f, '/') || preg_match('#^(core|admin|themes)/#', $f)));
    }

    /** Whether an update package may write this project-relative path. */
    public static function safeEntry(string $path): bool
    {
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '\\') || str_starts_with($path, '/') || preg_match('#^[a-z]:#i', $path)) {
            return false;
        }
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                return false;
            }
        }
        if (in_array($path, ['config.php', '.htaccess'], true)) {
            return false;
        }
        return !preg_match('#^(install|uploads|storage)/#', $path);
    }

    /** @param list<string> $files */
    public static function manifest(string $root, array $files, string $version): array
    {
        $hashes = [];
        foreach ($files as $f) {
            $hashes[$f] = hash_file('sha256', rtrim($root, '/') . '/' . $f);
        }
        return ['product' => 'temacms', 'version' => $version, 'files' => $hashes];
    }

    public static function message(string $version, string $channel, string $sha256, int $size): string
    {
        return "temacms-update\n$version\n$channel\n$sha256\n$size";
    }

    public static function sign(string $message, string $secretKeyB64): string
    {
        return base64_encode(sodium_crypto_sign_detached($message, (string)base64_decode($secretKeyB64, true)));
    }

    public static function verify(string $message, string $sigB64, string $publicKeyB64): bool
    {
        $sig = base64_decode($sigB64, true);
        $key = base64_decode($publicKeyB64, true);
        if ($sig === false || $key === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES || strlen($key) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return false;
        }
        try {
            return sodium_crypto_sign_verify_detached($sig, $message, $key);
        } catch (Throwable) {
            return false;
        }
    }
}

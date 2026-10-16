<?php
declare(strict_types=1);

/**
 * Update channel identity. The public key verifies every update package (php build.php --keygen prints it).
 * The feed URL is where `php build.php --release` output (dist/feed/) is uploaded; config.php 'update_url' overrides it.
 */
const UPDATE_PUBLIC_KEY = 'diuuAh3ZLKpYGq9EYlAET8Xx+Gawt8yj+tBTKoEqYHI=';
const UPDATE_FEED_URL = '';

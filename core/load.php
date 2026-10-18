<?php
declare(strict_types=1);

/** Loads every core class. Shared by bootstrap.php and the test runner (tests/run.php). */
require CORE . '/helpers.php';
require CORE . '/DB.php';
require CORE . '/Settings.php';
require CORE . '/Auth.php';
require CORE . '/Theme.php';
require CORE . '/Fields.php';
require CORE . '/Media.php';
require CORE . '/Mailer.php';
require CORE . '/Importer.php';
require CORE . '/Exporter.php';
require CORE . '/Schema.php';
require CORE . '/DemoPreview.php';
require CORE . '/Seo.php';
require CORE . '/SeoAnalyzer.php';
require CORE . '/SeoAudit.php';
require CORE . '/Privacy.php';
require CORE . '/Revisions.php';
require CORE . '/Redirects.php';
require CORE . '/Sitemap.php';
require CORE . '/update-key.php';
require CORE . '/Release.php';
require CORE . '/Backup.php';
require CORE . '/Updater.php';
require CORE . '/DemoSync.php';
require CORE . '/ThemeCheck.php';
require CORE . '/ThemePackage.php';
require CORE . '/AutoBackup.php';
require CORE . '/Booking.php';
require CORE . '/Blog.php';

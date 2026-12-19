<?php
/**
 * Single entry point every page includes first.
 * Starts the session, loads DB config, helper functions and auth.
 */

if (session_status() === PHP_SESSION_NONE) {
    // Harden session cookie settings before starting the session.
    $cookieParams = session_get_cookie_params();
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => $cookieParams['path'],
        'domain'   => $cookieParams['domain'],
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Usalama (2026-12-19): tovuti nyingine haziwezi kuweka kurasa zetu ndani ya <iframe> (clickjacking),
// na browser haipewi ruhusa ya kamera/maikrofoni/mahali kwa kurasa hizi.
if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header("Content-Security-Policy: frame-ancestors 'self'");
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
}

// Maintenance mode: visitors see a maintenance page while config/maintenance.on exists (see includes/maintenance.php).
require_once __DIR__ . "/maintenance.php";
maintenance_gate();

// Two websites, one codebase: send a page opened on the wrong address to the right one (see includes/site.php).
require_once __DIR__ . "/site.php";
enforce_site_split();

// Takwimu za wageni (owner 2026-11-26): kila ukurasa wa umma unahesabiwa (si /admin/, /api/). Ona admin/statistics.php.
require_once __DIR__ . '/analytics.php';
nva_track(is_portal() ? 'masomo' : 'website', ['skip' => '~/(admin|api|cron)/~']);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/card-photos.php';

// Make sure the Super Admin column/account exists before anything else
// runs (login.php reads it, and every admin page's sidebar checks it).
ensure_super_admin_setup($pdo);

// Make sure the Gallery table exists (auto-migrates existing installs
// that pre-date the Gallery feature — no manual SQL import needed).
ensure_gallery_table_exists($pdo);

// Who uploaded each resource (teachers may edit/delete only their own, see can_manage_resource()).
ensure_resource_owner_column($pdo);

// Announcements / News for the school website (auto-created table, see includes/announcements.php).
require_once __DIR__ . '/announcements.php';
require_once __DIR__ . '/school-info.php';
require_once __DIR__ . '/departments.php'; // Heads of Department (admin/manage-departments.php)
ensure_departments_table($pdo);
require_once __DIR__ . '/alumni.php';      // Alumni register (alumni.php, admin/manage-alumni.php)
ensure_alumni_table($pdo);
require_once __DIR__ . '/necta-results.php'; // NECTA results, updated automatically by cron/necta-check.php
ensure_announcements_table($pdo);

// There is no file-size limit on this site — uploads of any size are
// allowed (the .htaccess in the project root pushes PHP's own
// upload_max_filesize / post_max_size ceilings as high as PHP allows,
// since those two cannot be changed here — PHP enforces them before a
// script even runs). memory_limit and the execution/input time limits
// CAN be raised at runtime, so we remove them here too as a safety net in
// case the .htaccess values aren't picked up (e.g. PHP running as CGI/FPM).
@ini_set('memory_limit', '-1');
@set_time_limit(0);

if (!APP_DEBUG) {
    error_reporting(0);
    ini_set('display_errors', '0');
}

// Keep the database in sync with whatever files actually sit in uploads/
// on disk, so a file copied in (or deleted) directly through Windows
// Explorer shows up (or disappears) on the website automatically —
// no upload form or manual database edit required. Throttled internally
// so this stays cheap even under normal browsing traffic. Never allowed
// to break a page if something about the scan goes wrong.
try {
    require_once __DIR__ . '/live-import.php';
    run_live_import($pdo);
} catch (Throwable $e) {
    // Never let the importer break a page.
}
try {
    sync_filesystem_with_database($pdo);
} catch (Throwable $e) {
    // Silently skip this cycle; the next request will try again.
}

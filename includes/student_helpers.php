<?php

if (!function_exists('e')) {

    function e($s): string
    {
        $flags = ENT_QUOTES;
        if (defined('ENT_HTML_SUBSTITUTE')) {
            $flags |= ENT_HTML_SUBSTITUTE;
        }
        return htmlspecialchars($s ?? '', $flags, 'UTF-8');
    }
}

function redirect(string $url, ?string $msg = null, string $type = 'info'): void
{
    // Set flash message in session before redirect
    if ($msg !== null) {
        $_SESSION["flash_{$type}"] = $msg;
    }
    header("Location: {$url}");
    exit;
}


function flash(string $type, string $message): void
{
    $_SESSION["flash_{$type}"] = $message;
}


function get_flash(string $type): string
{
    $key = "flash_{$type}";
    if (isset($_SESSION[$key]) && $_SESSION[$key] !== '') {
        $msg = $_SESSION[$key];
        unset($_SESSION[$key]);
        return $msg;
    }
    return '';
}


function require_student(string $redirect_to = '../auth/login.php'): bool
{
    if (!isset($_SESSION['usr_role']) || $_SESSION['usr_role'] !== 'siswa') {
        $_SESSION['flash_error'] = 'Akses ditolak. Silakan login sebagai siswa.';
        redirect($redirect_to);
        return false;
    }
    return true;
}


function require_admin(string $redirect_to = '../auth/login.php'): void
{
    if (!isset($_SESSION['usr_role']) || $_SESSION['usr_role'] !== 'admin') {
        $_SESSION['flash_error'] = 'Akses ditolak. Silakan login sebagai admin.';
        redirect($redirect_to);
    }
}


function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}


function verify_csrf(?array &$errors = null): bool
{
    if (!isset($_SESSION['csrf_token']) || empty($_SESSION['csrf_token'])) {
        if ($errors !== null) $errors[] = 'Token keamanan tidak valid — session tidak memiliki token.';
        return false;
    }
    if (!isset($_POST['csrf_token']) || empty($_POST['csrf_token'])) {
        if ($errors !== null) $errors[] = 'Token CSRF hilang dalam permintaan POST.';
        return false;
    }
    if (!hash_equals((string)$_SESSION['csrf_token'], (string)$_POST['csrf_token'])) {
        if ($errors !== null) $errors[] = 'Token keamanan tidak valid (mismatch).';
        return false;
    }
    return true;
}


function sudah_dikirim(PDO $pdo, int $pdtId): bool
{
    if ($pdtId <= 0) return false;
    $st = $pdo->prepare(
        "SELECT 1 FROM riwayat_status WHERE pdt_id = :pid AND rs_catatan = 'Dikirim oleh siswa' LIMIT 1"
    );
    $st->execute(['pid' => $pdtId]);
    return (bool) $st->fetchColumn();
}

/** Ambil waktu pengiriman (riwayat_status) atau null. */
function waktu_dikirim(PDO $pdo, int $pdtId): ?string
{
    if ($pdtId <= 0) return null;
    $st = $pdo->prepare(
        "SELECT rs_tgl_ubah FROM riwayat_status WHERE pdt_id = :pid AND rs_catatan = 'Dikirim oleh siswa' ORDER BY rs_id DESC LIMIT 1"
    );
    $st->execute(['pid' => $pdtId]);
    $v = $st->fetchColumn();
    return $v ? (string) $v : null;
}

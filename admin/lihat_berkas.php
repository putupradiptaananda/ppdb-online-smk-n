<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/student_helpers.php';
require_admin();

$pdo = db();
$brkId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$download = isset($_GET['unduh']) && $_GET['unduh'] === '1';

if ($brkId <= 0) {
    http_response_code(400);
    echo 'ID berkas tidak valid.';
    exit;
}

$st = $pdo->prepare(
    'SELECT b.brk_id, b.brk_nama_file, b.brk_jenis, b.pdt_id
     FROM berkas b
     JOIN pendaftaran p ON p.pdt_id = b.pdt_id
     WHERE b.brk_id = :id
     LIMIT 1'
);
$st->execute(['id' => $brkId]);
$berkas = $st->fetch();

if (!$berkas) {
    http_response_code(404);
    echo 'Berkas tidak ditemukan.';
    exit;
}

$baseDir = realpath(__DIR__ . '/../siswa/storage/dokumen');
$fileName = basename((string)$berkas['brk_nama_file']);
$fullPath = $baseDir ? realpath($baseDir . DIRECTORY_SEPARATOR . $fileName) : false;

if (!$baseDir || !$fullPath || strpos($fullPath, $baseDir) !== 0 || !is_file($fullPath)) {
    http_response_code(404);
    echo 'File fisik tidak ditemukan.';
    exit;
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($fullPath) ?: 'application/octet-stream';
$allowed = ['application/pdf', 'image/jpeg', 'image/png'];
if (!in_array($mime, $allowed, true)) {
    $mime = 'application/octet-stream';
}

$size = filesize($fullPath);
$disposition = $download ? 'attachment' : 'inline';
$safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $fileName);

header('Content-Type: ' . $mime);
header('Content-Length: ' . ($size !== false ? (string)$size : '0'));
header('Content-Disposition: ' . $disposition . '; filename="' . $safeName . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');

readfile($fullPath);
exit;

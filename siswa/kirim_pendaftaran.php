<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/student_helpers.php';
require_student();

$pdo = db();
$userId = (int) $_SESSION['usr_id'];
$thn = '2026/2027';

$stS = $pdo->prepare('SELECT * FROM siswa WHERE usr_id = :uid LIMIT 1');
$stS->execute(['uid' => $userId]);
$siswa = $stS->fetch() ?: [];
$swaId = (int) ($siswa['swa_id'] ?? 0);

$stR = $pdo->prepare(
    'SELECT p.*, j.jrs_kode, j.jrs_nama
     FROM pendaftaran p JOIN jurusan j ON j.jrs_id = p.jrs_id
     WHERE p.swa_id = :sw AND p.pdt_thn_ajar = :thn LIMIT 1'
);
$stR->execute(['sw' => $swaId, 'thn' => $thn]);
$reg = $stR->fetch() ?: [];
$pdtId = (int) ($reg['pdt_id'] ?? 0);

if ($pdtId <= 0) {
    flash('error', 'Buat draft pendaftaran dan pilih jurusan terlebih dahulu.');
    redirect('pendaftaran.php');
}

$submitted = sudah_dikirim($pdo, $pdtId);
$locked = $submitted || in_array($reg['pdt_status'] ?? '', ['diverifikasi', 'diterima', 'ditolak'], true);

$docStmt = $pdo->prepare('SELECT brk_jenis FROM berkas WHERE pdt_id = :pid');
$docStmt->execute(['pid' => $pdtId]);
$uploaded = $docStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

$checks = [
    'Nama lengkap' => !empty($siswa['swa_nama_lengkap']),
    'NISN' => !empty($siswa['swa_nisn']),
    'Jenis kelamin' => !empty($siswa['swa_kelamin']),
    'Tempat lahir' => !empty($siswa['swa_tmpt_lahir']),
    'Tanggal lahir' => !empty($siswa['swa_tgl_lahir']),
    'No. HP' => !empty($siswa['swa_no_hp']),
    'Alamat' => !empty($siswa['swa_alamat']),
    'Asal sekolah' => !empty($siswa['swa_asal_sekolah']),
    'Pilihan jurusan' => !empty($reg['jrs_id']),
    'Pas foto' => in_array('pas_foto', $uploaded, true),
    'Kartu Keluarga' => in_array('kartu_keluarga', $uploaded, true),
    'Akta Kelahiran' => in_array('akta_kelahiran', $uploaded, true),
    'Rapor semester terakhir' => in_array('rapor', $uploaded, true),
];
$allReady = !in_array(false, $checks, true);

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($errors)) {
    } elseif ($locked) {
        $errors[] = 'Pendaftaran ini sudah dikirim atau sedang diproses.';
    } elseif (!$allReady) {
        $errors[] = 'Masih ada data atau berkas wajib yang belum lengkap.';
    } else {
        try {
            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT pdt_status FROM pendaftaran WHERE pdt_id = :pid FOR UPDATE');
            $lock->execute(['pid' => $pdtId]);
            $cur = $lock->fetchColumn();
            if ($cur === false) throw new RuntimeException('Pendaftaran tidak ditemukan.');
            $dup = $pdo->prepare("SELECT 1 FROM riwayat_status WHERE pdt_id = :pid AND rs_catatan = 'Dikirim oleh siswa' LIMIT 1");
            $dup->execute(['pid' => $pdtId]);
            if ($dup->fetchColumn()) throw new RuntimeException('Pendaftaran sudah pernah dikirim.');

            // Simpan riwayat pengiriman. Kolom pdt_status tetap 'menunggu' sesuai enum schema.
            $hist = $pdo->prepare(
                'INSERT INTO riwayat_status (pdt_id, admin_id, rs_status_sblm, rs_status_baru, rs_catatan)
                 VALUES (:pid, :aid, :old, :new, :cat)'
            );
            $hist->execute([
                'pid' => $pdtId,
                'aid' => $userId, // aktor siswa; FK mengarah ke users
                'old' => (string) $cur,
                'new' => 'menunggu',
                'cat' => 'Dikirim oleh siswa',
            ]);
            $pdo->commit();
            flash('success', 'Pendaftaran berhasil dikirim. Status: Menunggu verifikasi admin.');
            redirect('dashboard.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Kirim pendaftaran error: ' . $e->getMessage());
            $errors[] = 'Pendaftaran gagal dikirim. Silakan coba lagi.';
        }
    }
}

$msgSuccess = get_flash('success');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Kirim Pendaftaran — PPDB SMK Nusantara</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Oswald:wght@500;600;700&display=swap" rel="stylesheet" />
  <link href="../assets/css/siswa.css" rel="stylesheet" />
</head>
<body>
<nav class="app-nav">
  <div class="container">
    <a class="brand" href="dashboard.php">SMK <span>Nusantara</span></a>
    <ul class="app-links">
      <li><a href="dashboard.php">Dashboard</a></li>
      <li><a href="biodata.php">Biodata</a></li>
      <li><a href="pendaftaran.php">Pendaftaran</a></li>
      <li><a href="upload_berkas.php">Dokumen</a></li>
      <li><a href="bukti_pendaftaran.php">Bukti</a></li>
    </ul>
    <div class="user-box">
      <span><?= e($_SESSION['usr_nama'] ?? 'Siswa') ?></span>
      <a class="btn-logout" href="../auth/logout.php">Logout</a>
    </div>
  </div>
</nav>

<main>
  <div class="container">
    <header class="page-header">
      <span class="eyebrow">Finalisasi Pendaftaran</span>
      <h1 class="page-title">Periksa & Kirim Pendaftaran</h1>
      <p class="page-sub">Pastikan seluruh data sudah benar. Setelah dikirim, data tidak dapat diubah sampai admin memproses pendaftaran.</p>
    </header>

    <?php if ($msgSuccess): ?><div class="alert-ok"><?= e($msgSuccess) ?></div><?php endif; ?>
    <?php if (!empty($errors)): ?>
      <div class="alert-app"><p>Terjadi kesalahan:</p><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <div class="alert-info-app">
      Nomor pendaftaran: <b><?= e($reg['pdt_no'] ?? '-') ?></b> · Jurusan: <b><?= e($reg['jrs_nama'] ?? '-') ?></b>
      · Tahun ajaran: <b><?= e($thn) ?></b>
    </div>

    <div class="card-app static">
      <h2 class="section-title">Checklist Kelengkapan</h2>
      <ul class="step-list">
        <?php foreach ($checks as $label => $ok): ?>
          <li>
            <span class="step-dot <?= $ok ? 'done' : '' ?>"></span>
            <div class="step-text"><?= e($label) ?><small><?= $ok ? 'Lengkap' : 'Belum lengkap' ?></small></div>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>

    <?php if (!$locked): ?>
      <form method="post" action="kirim_pendaftaran.php" class="mt-4">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div class="d-flex flex-wrap gap-3">
          <button type="submit" class="btn-red" <?= $allReady ? '' : 'disabled style="opacity:.5;cursor:not-allowed"' ?>>Kirim Pendaftaran</button>
          <a class="btn-ghost text-decoration-none" href="dashboard.php">Kembali</a>
        </div>
        <?php if (!$allReady): ?>
          <p class="form-text-app mt-3">Lengkapi semua item checklist sebelum mengirim pendaftaran.</p>
        <?php endif; ?>
      </form>
    <?php else: ?>
      <div class="alert-ok mt-4">Pendaftaran sudah dikirim. Status saat ini: <b><?= e($reg['pdt_status'] ?? 'menunggu') ?></b>.</div>
      <a class="btn-red text-decoration-none mt-2 d-inline-block" href="bukti_pendaftaran.php">Lihat Bukti Pendaftaran</a>
    <?php endif; ?>
  </div>
</main>

<footer class="app-footer">&copy; 2026 SMK Nusantara &mdash; Sistem PPDB Online</footer>
</body>
</html>

<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/student_helpers.php';
require_student();

$pdo = db();
$userId = (int) $_SESSION['usr_id'];
$thn = '2026/2027';

$stS = $pdo->prepare('SELECT s.*, u.usr_email FROM siswa s JOIN users u ON u.usr_id = s.usr_id WHERE s.usr_id = :uid LIMIT 1');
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

$submitted = $pdtId > 0 && sudah_dikirim($pdo, $pdtId);
$submittedAt = $pdtId > 0 ? waktu_dikirim($pdo, $pdtId) : null;

if ($pdtId <= 0 || !$submitted) {
    // Boleh lihat preview, tapi beri info bahwa bukti final setelah kirim.
    $previewOnly = true;
} else {
    $previewOnly = false;
}

$photoStmt = $pdo->prepare("SELECT brk_nama_file FROM berkas WHERE pdt_id = :pid AND brk_jenis = 'pas_foto' LIMIT 1");
$photoStmt->execute(['pid' => $pdtId]);
$photoFile = $photoStmt->fetchColumn() ?: null;
$photoUrl = null;
if ($photoFile) {
    $photoPath = __DIR__ . '/storage/dokumen/' . basename((string)$photoFile);
    if (is_file($photoPath)) {
        $photoUrl = 'storage/dokumen/' . rawurlencode(basename((string)$photoFile));
    }
}

$gender = ['L' => 'Laki-laki', 'P' => 'Perempuan'];
$birthDate = !empty($siswa['swa_tgl_lahir']) ? date('d-m-Y', strtotime((string)$siswa['swa_tgl_lahir'])) : '-';
$createdAt = !empty($reg['pdt_tgl_daftar']) ? date('d-m-Y H:i', strtotime((string)$reg['pdt_tgl_daftar'])) : '-';
$sentAt = $submittedAt ? date('d-m-Y H:i', strtotime($submittedAt)) : '-';
$statusLabel = $submitted ? 'Dikirim - Menunggu Verifikasi' : 'Draft / Belum Dikirim';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Bukti Pendaftaran — PPDB SMK Nusantara</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Oswald:wght@500;600;700&display=swap" rel="stylesheet" />
  <link href="../assets/css/siswa.css" rel="stylesheet" />
</head>
<body>
<nav class="app-nav no-print">
  <div class="container">
    <a class="brand" href="dashboard.php">SMK <span>Nusantara</span></a>
    <ul class="app-links">
      <li><a href="dashboard.php">Dashboard</a></li>
      <li><a href="biodata.php">Biodata</a></li>
      <li><a href="pendaftaran.php">Pendaftaran</a></li>
      <li><a href="upload_berkas.php">Dokumen</a></li>
      <li><a class="active" href="bukti_pendaftaran.php">Bukti</a></li>
    </ul>
    <div class="user-box">
      <span><?= e($_SESSION['usr_nama'] ?? 'Siswa') ?></span>
      <a class="btn-logout" href="../auth/logout.php">Logout</a>
    </div>
  </div>
</nav>

<main>
  <div class="container">
    <header class="page-header no-print">
      <span class="eyebrow">Bukti Pendaftaran</span>
      <h1 class="page-title">Bukti Pendaftaran</h1>
      <p class="page-sub">Cetak atau simpan sebagai PDF untuk arsip pendaftaran.</p>
    </header>

    <?php if ($previewOnly): ?>
      <div class="alert-info-app no-print">Bukti final tersedia setelah pendaftaran dikirim. Halaman ini menampilkan preview data saat ini.</div>
    <?php endif; ?>

    <div class="card-app static">
      <div class="d-flex flex-wrap gap-3 justify-content-end no-print mb-3">
        <button type="button" class="btn-ghost" onclick="window.print()">Cetak Bukti</button>
        <a class="btn-red text-decoration-none" href="dashboard.php">Kembali ke Dashboard</a>
      </div>

      <div class="receipt-wrap">
        <article class="receipt" id="receipt">
          <header class="receipt-head">
            <div>
              <div class="receipt-brand">SMK NUSANTARA</div>
              <div class="receipt-sub">Penerimaan Peserta Didik Baru · Tahun Ajaran <?= e($thn) ?></div>
            </div>
            <div style="text-align:right;font-size:12px;font-weight:700">PPDB ONLINE<br><span style="font-weight:400">BUKTI PENDAFTARAN</span></div>
          </header>

          <div class="receipt-body">
            <h2 class="receipt-title">BUKTI PENDAFTARAN</h2>
            <p class="receipt-desc">Penerimaan Peserta Didik Baru (PPDB) SMK Nusantara</p>

            <div class="receipt-number">
              <small>NOMOR PENDAFTARAN</small>
              <strong><?= e($reg['pdt_no'] ?? 'BELUM ADA') ?></strong>
            </div>

            <div class="receipt-grid">
              <div>
                <?php if ($photoUrl): ?>
                  <img class="receipt-photo" src="<?= e($photoUrl) ?>" alt="Foto calon peserta didik">
                <?php else: ?>
                  <div class="photo-placeholder">Foto pendaftar<br>belum diunggah</div>
                <?php endif; ?>
              </div>
              <div>
                <table class="receipt-table">
                  <tr><td>Nama lengkap</td><td>:</td><td><strong><?= e($siswa['swa_nama_lengkap'] ?? '-') ?></strong></td></tr>
                  <tr><td>NISN</td><td>:</td><td><?= e($siswa['swa_nisn'] ?? '-') ?></td></tr>
                  <tr><td>Jenis kelamin</td><td>:</td><td><?= e($gender[$siswa['swa_kelamin'] ?? ''] ?? '-') ?></td></tr>
                  <tr><td>Tempat, tanggal lahir</td><td>:</td><td><?= e($siswa['swa_tmpt_lahir'] ?? '-') ?>, <?= e($birthDate) ?></td></tr>
                  <tr><td>Asal sekolah</td><td>:</td><td><?= e($siswa['swa_asal_sekolah'] ?? '-') ?></td></tr>
                  <tr><td>Nomor HP</td><td>:</td><td><?= e($siswa['swa_no_hp'] ?? '-') ?></td></tr>
                  <tr><td>Email</td><td>:</td><td><?= e($siswa['usr_email'] ?? '-') ?></td></tr>
                </table>
              </div>
            </div>

            <section class="receipt-section">
              <h3>INFORMASI PENDAFTARAN</h3>
              <table class="receipt-table">
                <tr><td>Tahun ajaran</td><td>:</td><td><?= e($thn) ?></td></tr>
                <tr><td>Pilihan jurusan</td><td>:</td><td><strong><?= e($reg['jrs_nama'] ?? '-') ?><?= !empty($reg['jrs_kode'] ?? '') ? ' (' . e($reg['jrs_kode']) . ')' : '' ?></strong></td></tr>
                <tr><td>Tanggal pendaftaran</td><td>:</td><td><?= e($createdAt) ?></td></tr>
                <tr><td>Tanggal pengiriman</td><td>:</td><td><?= e($sentAt) ?></td></tr>
                <tr><td>Alamat</td><td>:</td><td><?= e($siswa['swa_alamat'] ?? '-') ?></td></tr>
              </table>
            </section>

            <div class="status-box">
              <div class="status-dot">&#10003;</div>
              <div><strong>STATUS: <?= e(strtoupper($statusLabel)) ?></strong><small><?= $submitted ? 'Data pendaftaran telah tercatat dalam sistem PPDB Online SMK Nusantara.' : 'Lengkapi dan kirim pendaftaran untuk memperoleh bukti final.' ?></small></div>
            </div>

            <p class="receipt-note"><strong>Catatan:</strong><br>
              1. Simpan bukti pendaftaran ini sebagai tanda registrasi.<br>
              2. Nomor pendaftaran digunakan untuk memantau proses seleksi.<br>
              3. Bukti ini bukan surat keputusan penerimaan siswa.
            </p>
          </div>
          <footer class="receipt-foot"><span>PPDB Online SMK Nusantara · <?= e($thn) ?></span><span>Dicetak pada: <?= e(date('d-m-Y H:i')) ?> WIB</span></footer>
        </article>
        <p class="muted no-print" style="font-size:12px;margin-top:12px">Untuk menyimpan PDF, gunakan dialog cetak browser dan pilih <b>Save as PDF</b>.</p>
      </div>
    </div>
  </div>
</main>

<footer class="app-footer no-print">&copy; 2026 SMK Nusantara &mdash; Sistem PPDB Online</footer>
</body>
</html>

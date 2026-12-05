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

$docCount = 0;
if ($pdtId > 0) {
    $d = $pdo->prepare('SELECT COUNT(*) FROM berkas WHERE pdt_id = :pid');
    $d->execute(['pid' => $pdtId]);
    $docCount = (int) $d->fetchColumn();
}

$profileComplete = $swaId > 0
    && !empty($siswa['swa_nama_lengkap']) && !empty($siswa['swa_no_hp'])
    && !empty($siswa['swa_tmpt_lahir']) && !empty($siswa['swa_tgl_lahir'])
    && !empty($siswa['swa_asal_sekolah']) && !empty($siswa['swa_alamat'])
    && !empty($siswa['swa_kelamin']);
$hasJurusan = $pdtId > 0 && !empty($reg['jrs_id']);
$hasDocs = $docCount >= 4;
$submitted = $pdtId > 0 && sudah_dikirim($pdo, $pdtId);

$percent = 0;
if ($profileComplete) $percent += 25;
if ($hasJurusan) $percent += 25;
if ($hasDocs) $percent += 25;
if ($submitted) $percent += 25;

$statusText = 'Draft';
$statusBadge = 'st-menunggu';
if ($submitted) {
    $statusText = 'Dikirim / ' . ($reg['pdt_status'] ?? 'menunggu');
    $statusBadge = match ($reg['pdt_status'] ?? 'menunggu') {
        'diverifikasi' => 'st-diverifikasi',
        'diterima' => 'st-diterima',
        'ditolak' => 'st-ditolak',
        default => 'st-menunggu',
    };
} elseif ($pdtId <= 0) {
    $statusText = 'Belum ada draft';
}

$jurusanDisplay = '-';
if (!empty($reg['jrs_nama'])) {
    $jurusanDisplay = $reg['jrs_nama'];
    if (!empty($reg['jrs_kode'])) $jurusanDisplay .= ' (' . $reg['jrs_kode'] . ')';
}

$msgSuccess = get_flash('success');
$msgError = get_flash('error');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Dashboard Siswa — PPDB SMK Nusantara</title>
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
      <li><a class="active" href="dashboard.php">Dashboard</a></li>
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
      <span class="eyebrow">Dashboard Siswa</span>
      <h1 class="page-title">Selamat datang, <?= e($_SESSION['usr_nama'] ?? 'Siswa') ?>!</h1>
      <p class="page-sub">Pantau status pendaftaran dan lengkapi langkah yang tersisa.</p>
    </header>

    <?php if ($msgSuccess): ?><div class="alert-ok"><?= e($msgSuccess) ?></div><?php endif; ?>
    <?php if ($msgError): ?><div class="alert-app"><p><?= e($msgError) ?></p></div><?php endif; ?>

    <div class="stat-bar">
      <div class="stat-item">
        <span class="stat-label">Nomor Pendaftaran</span>
        <span class="stat-value red"><?= e($reg['pdt_no'] ?? 'Belum ada') ?></span>
      </div>
      <div class="stat-item">
        <span class="stat-label">Status</span>
        <span class="badge-status <?= e($statusBadge) ?>"><?= e($statusText) ?></span>
      </div>
      <div class="stat-item">
        <span class="stat-label">Jurusan Pilihan</span>
        <span class="stat-value"><?= e($jurusanDisplay) ?></span>
      </div>
      <div class="stat-item">
        <span class="stat-label">Tahun Ajaran</span>
        <span class="stat-value"><?= e($thn) ?></span>
      </div>
    </div>

    <div class="row g-4">
      <div class="col-lg-7">
        <div class="card-app">
          <h2 class="card-title">Kelengkapan Pendaftaran</h2>
          <div class="d-flex justify-content-between align-items-end mb-2">
            <span class="stat-label">Progres</span>
            <span class="stat-value red"><?= (int)$percent ?>%</span>
          </div>
          <div class="progress-track mb-4" role="progressbar" aria-valuenow="<?= (int)$percent ?>" aria-valuemin="0" aria-valuemax="100">
            <div class="progress-fill" style="width: <?= (int)$percent ?>%"></div>
          </div>
          <ul class="step-list">
            <li>
              <span class="step-dot <?= $profileComplete ? 'done' : '' ?>"></span>
              <div class="step-text">Lengkapi biodata<small><?= $profileComplete ? 'Data biodata sudah lengkap.' : 'Isi biodata diri, alamat, dan asal sekolah.' ?></small></div>
            </li>
            <li>
              <span class="step-dot <?= $hasJurusan ? 'done' : '' ?>"></span>
              <div class="step-text">Pilih jurusan<small><?= $hasJurusan ? 'Jurusan sudah dipilih: ' . e($reg['jrs_nama'] ?? '-') . '.' : 'Pilih satu jurusan aktif.' ?></small></div>
            </li>
            <li>
              <span class="step-dot <?= $hasDocs ? 'done' : '' ?>"></span>
              <div class="step-text">Upload berkas<small><?= $hasDocs ? 'Semua berkas wajib sudah diunggah.' : 'Unggah pas foto, KK, akta kelahiran, dan rapor.' ?></small></div>
            </li>
            <li>
              <span class="step-dot <?= $submitted ? 'done' : '' ?>"></span>
              <div class="step-text">Kirim pendaftaran<small><?= $submitted ? 'Pendaftaran sudah dikirim.' : 'Kirim setelah semua data dan berkas lengkap.' ?></small></div>
            </li>
            <li>
              <span class="step-dot <?= $submitted ? 'done' : '' ?>"></span>
              <div class="step-text">Cetak bukti pendaftaran<small><?= $submitted ? 'Bukti pendaftaran siap dicetak.' : 'Tersedia setelah pendaftaran dikirim.' ?></small></div>
            </li>
          </ul>
        </div>
      </div>

      <div class="col-lg-5">
        <div class="card-app">
          <h2 class="card-title">Pengumuman</h2>
          <ul class="step-list">
            <li>
              <span class="step-dot done"></span>
              <div class="step-text">Pendaftaran dibuka<small>Pendaftaran siswa baru dibuka untuk tahun ajaran <?= e($thn) ?>.</small></div>
            </li>
            <li>
              <span class="step-dot"></span>
              <div class="step-text">Lengkapi berkas tepat waktu<small>Pastikan biodata, jurusan, dan berkas wajib lengkap sebelum pengiriman.</small></div>
            </li>
          </ul>
        </div>
      </div>
    </div>

    <section class="mb-4">
      <div class="schedule">
        <div class="label">Jadwal PPDB</div>
        <div class="item"><div class="name">Pendaftaran</div><div class="date">1 – 20 Juni 2026</div></div>
        <div class="item"><div class="name">Verifikasi</div><div class="date">22 – 25 Juni 2026</div></div>
        <div class="item"><div class="name">Seleksi</div><div class="date">27 Juni 2026</div></div>
        <div class="item"><div class="name">Pengumuman</div><div class="date">30 Juni 2026</div></div>
      </div>
    </section>

    <section class="row g-4 mb-4">
      <div class="col-6 col-lg-3"><a class="quick-link" href="biodata.php"><strong>Profil</strong><span>Perbarui biodata diri</span></a></div>
      <div class="col-6 col-lg-3"><a class="quick-link" href="pendaftaran.php"><strong>Pendaftaran</strong><span>Pilih jurusan</span></a></div>
      <div class="col-6 col-lg-3"><a class="quick-link" href="upload_berkas.php"><strong>Dokumen</strong><span>Unggah berkas wajib</span></a></div>
      <div class="col-6 col-lg-3"><a class="quick-link" href="bukti_pendaftaran.php"><strong>Bukti</strong><span>Lihat dan cetak bukti</span></a></div>
    </section>
  </div>
</main>

<footer class="app-footer">&copy; 2026 SMK Nusantara &mdash; Sistem PPDB Online</footer>
</body>
</html>

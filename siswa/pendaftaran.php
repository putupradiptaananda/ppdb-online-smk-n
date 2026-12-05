<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/student_helpers.php';
require_student();

$pdo = db();
$userId = (int) $_SESSION['usr_id'];
$thn = '2026/2027';

// Siswa
$stS = $pdo->prepare('SELECT * FROM siswa WHERE usr_id = :uid LIMIT 1');
$stS->execute(['uid' => $userId]);
$siswa = $stS->fetch() ?: [];
$swaId = (int) ($siswa['swa_id'] ?? 0);

// Pendaftaran aktif tahun ini
$stR = $pdo->prepare(
    'SELECT p.*, j.jrs_kode, j.jrs_nama, j.jrs_kuota, j.jrs_deskripsi
     FROM pendaftaran p
     JOIN jurusan j ON j.jrs_id = p.jrs_id
     WHERE p.swa_id = :sw AND p.pdt_thn_ajar = :thn
     LIMIT 1'
);
$stR->execute(['sw' => $swaId, 'thn' => $thn]);
$reg = $stR->fetch() ?: [];
$reg['pdt_id'] = (int) ($reg['pdt_id'] ?? 0);

// Jurusan aktif
$majors = $pdo->query('SELECT jrs_id, jrs_kode, jrs_nama, jrs_kuota, jrs_deskripsi FROM jurusan WHERE jrs_status = 1 ORDER BY jrs_nama')->fetchAll();

$hasBiodata = $swaId > 0
    && !empty($siswa['swa_nama_lengkap'])
    && !empty($siswa['swa_no_hp'])
    && !empty($siswa['swa_tmpt_lahir'])
    && !empty($siswa['swa_tgl_lahir'])
    && !empty($siswa['swa_asal_sekolah'])
    && !empty($siswa['swa_alamat'])
    && !empty($siswa['swa_kelamin']);

$submitted = $reg['pdt_id'] > 0 && sudah_dikirim($pdo, $reg['pdt_id']);
$locked = $submitted || in_array($reg['pdt_status'] ?? '', ['diverifikasi', 'diterima', 'ditolak'], true);

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($errors)) {
        // populated
    } elseif ($swaId <= 0) {
        $errors[] = 'Data siswa tidak ditemukan. Silakan login ulang.';
    } elseif (!$hasBiodata) {
        $errors[] = 'Lengkapi biodata terlebih dahulu sebelum memilih jurusan.';
    } elseif ($locked) {
        $errors[] = 'Pendaftaran sudah dikirim/diverifikasi sehingga pilihan jurusan tidak dapat diubah.';
    } else {
        $jrsId = (int) ($_POST['jurusan'] ?? 0);
        $chk = $pdo->prepare('SELECT jrs_id FROM jurusan WHERE jrs_id = :id AND jrs_status = 1 LIMIT 1');
        $chk->execute(['id' => $jrsId]);
        if (!$chk->fetch()) {
            $errors[] = 'Jurusan yang dipilih tidak valid atau tidak aktif.';
        } else {
            try {
                if ($reg['pdt_id'] > 0) {
                    $up = $pdo->prepare('UPDATE pendaftaran SET jrs_id = :jrs WHERE pdt_id = :pid AND swa_id = :sw');
                    $up->execute(['jrs' => $jrsId, 'pid' => $reg['pdt_id'], 'sw' => $swaId]);
                    flash('success', 'Pilihan jurusan berhasil diperbarui.');
                } else {
                    $pdtNo = 'PPDB-' . date('Y') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
                    $ins = $pdo->prepare(
                        'INSERT INTO pendaftaran (swa_id, jrs_id, pdt_no, pdt_thn_ajar, pdt_status)
                         VALUES (:sw, :jrs, :no, :thn, :st)'
                    );
                    $ins->execute(['sw' => $swaId, 'jrs' => $jrsId, 'no' => $pdtNo, 'thn' => $thn, 'st' => 'menunggu']);
                    flash('success', 'Draft pendaftaran berhasil dibuat. Nomor: ' . $pdtNo);
                }
                redirect('pendaftaran.php');
            } catch (Throwable $e) {
                error_log('Pendaftaran save error: ' . $e->getMessage());
                $errors[] = 'Gagal menyimpan pendaftaran. Coba lagi.';
            }
        }
    }
}

// Refresh reg after potential redirect not needed; on POST error fall through.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $msgSuccess = get_flash('success');
    $msgError = get_flash('error');
} else {
    $msgSuccess = get_flash('success');
    $msgError = get_flash('error');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Pendaftaran Jurusan — PPDB SMK Nusantara</title>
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
      <li><a class="active" href="pendaftaran.php">Pendaftaran</a></li>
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
      <span class="eyebrow">Pendaftaran</span>
      <h1 class="page-title">Pilih Jurusan</h1>
      <p class="page-sub">Satu pendaftaran per tahun ajaran <?= e($thn) ?>. Lengkapi biodata, pilih jurusan, lalu unggah berkas.</p>
    </header>

    <?php if ($msgSuccess): ?><div class="alert-ok"><?= e($msgSuccess) ?></div><?php endif; ?>
    <?php if ($msgError): ?><div class="alert-app"><p><?= e($msgError) ?></p></div><?php endif; ?>
    <?php if (!empty($errors)): ?>
      <div class="alert-app"><p>Terjadi kesalahan:</p><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <?php if (!$hasBiodata): ?>
      <div class="alert-info-app">Biodata belum lengkap. <a href="biodata.php" style="color:inherit;font-weight:700">Lengkapi biodata</a> sebelum memilih jurusan.</div>
    <?php endif; ?>

    <?php if ($reg['pdt_id'] > 0): ?>
      <div class="alert-info-app">
        Nomor pendaftaran: <b><?= e($reg['pdt_no']) ?></b> · Jurusan: <b><?= e($reg['jrs_nama'] ?? '-') ?></b>
        · Status: <b><?= e($submitted ? 'Dikirim / ' . ($reg['pdt_status'] ?? 'menunggu') : ($reg['pdt_status'] ?? 'menunggu')) ?></b>
      </div>
    <?php elseif ($hasBiodata): ?>
      <div class="alert-info-app">Belum ada draft pendaftaran. Pilih jurusan untuk membuat draft.</div>
    <?php endif; ?>

    <form method="post" action="pendaftaran.php" novalidate>
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <div class="card-app static">
        <h2 class="section-title">Jurusan <span class="req">*</span></h2>
        <div class="row g-3">
          <?php if (!$majors): ?>
            <div class="col-12"><div class="alert-info-app mb-0">Belum ada jurusan aktif. Tambahkan data jurusan di database terlebih dahulu.</div></div>
          <?php else: ?>
            <?php foreach ($majors as $m): $checked = ((int)($reg['jrs_id'] ?? 0) === (int)$m['jrs_id']); ?>
              <div class="col-md-6">
                <div class="radio-card">
                  <input type="radio" name="jurusan" id="jrs_<?= (int)$m['jrs_id'] ?>" value="<?= (int)$m['jrs_id'] ?>" <?= $checked ? 'checked' : '' ?> <?= ($locked || !$hasBiodata) ? 'disabled' : '' ?> required />
                  <label for="jrs_<?= (int)$m['jrs_id'] ?>">
                    <span class="rc-kode"><?= e($m['jrs_kode']) ?></span>
                    <div class="rc-title"><?= e($m['jrs_nama']) ?></div>
                    <div class="rc-meta">Kuota <?= (int) $m['jrs_kuota'] ?> siswa<?= !empty($m['jrs_deskripsi']) ? ' · ' . e($m['jrs_deskripsi']) : '' ?></div>
                  </label>
                </div>
              </div>
            <?php endforeach; ?>
            <?php if (!$locked && $hasBiodata): ?>
              <div class="col-12">
                <div class="form-actions">
                  <button type="submit" class="btn-red">Simpan Pilihan Jurusan</button>
                </div>
              </div>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      </div>
    </form>

    <div class="card-app static mt-4">
      <h2 class="section-title">Langkah Berikutnya</h2>
      <p class="form-text-app mb-3">Setelah jurusan dipilih, unggah berkas wajib lalu kirim pendaftaran dari halaman Kirim Pendaftaran.</p>
      <div class="d-flex flex-wrap gap-3">
        <a href="upload_berkas.php" class="btn-ghost text-decoration-none">Upload Berkas</a>
        <a href="kirim_pendaftaran.php" class="btn-red text-decoration-none">Kirim Pendaftaran</a>
      </div>
    </div>
  </div>
</main>

<footer class="app-footer">&copy; 2026 SMK Nusantara &mdash; Sistem PPDB Online</footer>
</body>
</html>

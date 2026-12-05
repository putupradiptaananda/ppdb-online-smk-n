<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/student_helpers.php';
require_student();

$pdo = db();
$userId = (int) $_SESSION['usr_id'];

// --- Fetch existing siswa data + user info ---
$stmt = $pdo->prepare('SELECT * FROM siswa WHERE usr_id = :uid LIMIT 1');
$stmt->execute(['uid' => $userId]);
$siswa = $stmt->fetch() ?: [];

// --- Default values from session (registration) ---
$defaultNama = $_SESSION['usr_nama'] ?? '';
$storedNisn = $siswa['swa_nisn'] ?? '';

// --- Process form submission ---
$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF check
    if (!verify_csrf($errors)) {
        // errors already populated by verify_csrf
    } else {
        // Collect & sanitize inputs (nama dan NISN berasal dari registrasi, tidak diubah di sini)
        $no_hp = trim($_POST['no_hp'] ?? '');
        $tmpt_lahir = trim($_POST['tmpt_lahir'] ?? '');
        $tgl_lahir = trim($_POST['tgl_lahir'] ?? '');
        $kelamin = trim($_POST['kelamin'] ?? '');
        $alamat = trim($_POST['alamat'] ?? '');
        $asal_sekolah = trim($_POST['asal_sekolah'] ?? '');

        // Validation
        if (!in_array($kelamin, ['L', 'P'], true)) {
            $errors[] = 'Jenis kelamin wajib dipilih.';
        }
        if ($no_hp === '') {
            $errors[] = 'Nomor HP wajib diisi.';
        }
        if ($tmpt_lahir === '') {
            $errors[] = 'Tempat lahir wajib diisi.';
        }
        if ($tgl_lahir === '') {
            $errors[] = 'Tanggal lahir wajib diisi.';
        }
        if ($asal_sekolah === '') {
            $errors[] = 'Asal sekolah wajib diisi.';
        }
        if ($alamat === '') {
            $errors[] = 'Alamat lengkap wajib diisi.';
        }

        // If no errors, update database (nama kolom mengikuti schema.sql)
        if (empty($errors)) {
            try {
                $sql = 'UPDATE siswa
                        SET swa_no_hp = :hp, swa_tmpt_lahir = :tmpt, swa_tgl_lahir = :tgl,
                            swa_kelamin = :kel, swa_alamat = :alamat, swa_asal_sekolah = :asalsekolah
                        WHERE usr_id = :uid';
                $st = $pdo->prepare($sql);
                $st->execute([
                    'hp' => $no_hp,
                    'tmpt' => $tmpt_lahir,
                    'tgl' => $tgl_lahir,
                    'kel' => $kelamin,
                    'alamat' => $alamat,
                    'asalsekolah' => $asal_sekolah,
                    'uid' => $userId,
                ]);
                flash('success', 'Profil siswa berhasil diperbarui.');
                redirect('biodata.php');
            } catch (Throwable $e) {
                error_log('Biodata update error: ' . $e->getMessage());
                $errors[] = 'Gagal menyimpan profil. Periksa konfigurasi database.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Biodata — PPDB SMK Nusantara</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Oswald:wght@500;600;700&display=swap" rel="stylesheet" />
  <link href="../assets/css/siswa.css" rel="stylesheet" />
</head>
<body>

  <!-- App Navbar -->
<nav class="app-nav">
  <div class="container">
    <a class="brand" href="dashboard.php">SMK <span>Nusantara</span></a>
    <ul class="app-links">
      <li><a href="dashboard.php">Dashboard</a></li>
      <li><a class="active" href="biodata.php">Biodata</a></li>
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

    <!-- Page Header -->
    <header class="page-header">
      <span class="eyebrow">Profil Siswa</span>
      <h1 class="page-title">Biodata Diri</h1>
      <p class="page-sub">Lengkapi seluruh data sebelum memilih jurusan.</p>
    </header>

    <!-- Info alert -->
    <?php if ($msg = get_flash('success')): ?>
      <div class="alert-ok"><?= e($msg) ?></div>
    <?php endif; ?>
    <?php if (!empty($errors)): ?>
      <div class="alert-app">
        <p>Terjadi kesalahan:</p>
        <ul>
          <?php foreach ($errors as $er): ?>
            <li><?= e($er) ?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <form method="post" action="biodata.php" novalidate>
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

      <div class="card-app static">
        <h2 class="section-title">Data Pribadi</h2>
        <div class="row g-3">
          <div class="col-md-6">
            <label for="nama" class="form-label">Nama Lengkap <span class="req">*</span></label>
            <input type="text" class="form-control" id="nama" name="nama"
                   value="<?= e($siswa['swa_nama_lengkap'] ?? $defaultNama) ?>"
                   readonly />
          </div>
          <div class="col-md-6">
            <label for="nisn" class="form-label">NISN</label>
            <input type="text" class="form-control" id="nisn" name="nisn"
                   value="<?= e($storedNisn) ?>" readonly />
            <small class="form-text-app">NISN berasal dari registrasi dan tidak dapat diubah.</small>
          </div>
          <div class="col-md-6">
            <label for="kelamin" class="form-label">Jenis Kelamin <span class="req">*</span></label>
            <select class="form-select" id="kelamin" name="kelamin" required>
              <option value="">Pilih jenis kelamin</option>
              <option value="L" <?= ($siswa['swa_kelamin'] ?? '') === 'L' ? 'selected' : '' ?>>
                Laki-laki
              </option>
              <option value="P" <?= ($siswa['swa_kelamin'] ?? '') === 'P' ? 'selected' : '' ?>>Perempuan</option>
            </select>
          </div>
          <div class="col-md-6">
            <label for="no_hp" class="form-label">No HP <span class="req">*</span></label>
            <input type="tel" class="form-control" id="no_hp" name="no_hp"
                   placeholder="08xxxxxxxxxx"
                   value="<?= e($siswa['swa_no_hp'] ?? '') ?>" required />
          </div>
          <div class="col-md-6">
            <label for="tmpt_lahir" class="form-label">Tempat Lahir</label>
            <input type="text" class="form-control" id="tmpt_lahir" name="tmpt_lahir"
                   placeholder="Contoh: Surabaya"
                   value="<?= e($siswa['swa_tmpt_lahir'] ?? '') ?>" />
          </div>
          <div class="col-md-6">
            <label for="tgl_lahir" class="form-label">Tanggal Lahir</label>
            <input type="date" class="form-control" id="tgl_lahir" name="tgl_lahir"
                   value="<?= e($siswa['swa_tgl_lahir'] ?? '') ?>" />
          </div>
        </div>
      </div>

      <div class="card-app static">
        <h2 class="section-title">Alamat &amp; Pendidikan</h2>
        <div class="row g-3">
          <div class="col-12">
            <label for="alamat" class="form-label">Alamat Lengkap</label>
            <textarea class="form-control" id="alamat" name="alamat" rows="3"
                      placeholder="Jalan, RT/RW, kelurahan, kecamatan, kota">
                <?= e($siswa['swa_alamat'] ?? '') ?>
            </textarea>
          </div>
          <div class="col-12">
            <label for="asal_sekolah" class="form-label">Asal Sekolah (SMP/MTs) <span class="req">*</span></label>
            <input type="text" class="form-control" id="asal_sekolah" name="asal_sekolah"
                   placeholder="Nama sekolah asal"
                   value="<?= e($siswa['swa_asal_sekolah'] ?? '') ?>" required />
          </div>
        </div>
      </div>

      <div class="d-flex flex-wrap gap-3 justify-content-end">
        <a href="dashboard.php" class="btn-ghost text-decoration-none">Batal</a>
        <button type="submit" class="btn-submit w-auto px-5">Simpan Biodata</button>
      </div>

    </form>

  </div>
</main>

<footer class="app-footer">
  &copy; 2026 SMK Nusantara &mdash; Sistem PPDB Online
</footer>

</body>
</html>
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

$types = [
    'pas_foto' => 'Pas Foto',
    'kartu_keluarga' => 'Kartu Keluarga',
    'akta_kelahiran' => 'Akta Kelahiran',
    'rapor' => 'Rapor Semester Terakhir',
];
$maxBytes = 2 * 1024 * 1024;

$docExisting = [];
$docStmt = $pdo->prepare('SELECT * FROM berkas WHERE pdt_id = :pid');
$docStmt->execute(['pid' => $pdtId]);
while ($row = $docStmt->fetch()) { $docExisting[$row['brk_jenis']] = $row; }

$uploadErrors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($uploadErrors)) {
    } elseif ($locked) {
        $uploadErrors[] = 'Dokumen tidak dapat diubah setelah pendaftaran dikirim/diverifikasi.';
    } else {
        $jenis = trim($_POST['jenis'] ?? '');
        if (!isset($types[$jenis])) {
            $uploadErrors[] = 'Jenis dokumen tidak valid.';
        } elseif (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
            $uploadErrors[] = 'Pilih file yang akan diunggah.';
        } else {
            $file = $_FILES['file'];
            $label = $types[$jenis];
            if ((int)$file['error'] !== UPLOAD_ERR_OK) {
                $codes = [
                    UPLOAD_ERR_INI_SIZE => 'Ukuran file melebihi batas konfigurasi PHP.',
                    UPLOAD_ERR_FORM_SIZE => 'Ukuran file melebihi batas formulir.',
                    UPLOAD_ERR_PARTIAL => 'File hanya terunggah sebagian. Coba lagi.',
                    UPLOAD_ERR_NO_FILE => 'Pilih file terlebih dahulu.',
                ];
                $uploadErrors[] = $codes[(int)$file['error']] ?? 'Upload file gagal.';
            } elseif (!is_uploaded_file($file['tmp_name'])) {
                $uploadErrors[] = 'Sumber file upload tidak valid.';
            } elseif ((int)$file['size'] <= 0 || (int)$file['size'] > $maxBytes) {
                $uploadErrors[] = 'Ukuran file harus lebih dari 0 dan maksimal 2 MB.';
            } else {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($file['tmp_name']);
                $allowed = $jenis === 'pas_foto'
                    ? ['image/jpeg' => 'jpg', 'image/png' => 'png']
                    : ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
                if (!is_string($mime) || !isset($allowed[$mime])) {
                    $uploadErrors[] = $jenis === 'pas_foto'
                        ? 'Pas foto harus berformat JPG atau PNG.'
                        : 'Dokumen harus berformat PDF, JPG, atau PNG.';
                } elseif ($jenis === 'pas_foto') {
                    $img = @getimagesize($file['tmp_name']);
                    if ($img === false || !in_array($img[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
                        $uploadErrors[] = 'File tidak terdeteksi sebagai gambar JPG/PNG yang valid.';
                    }
                }
                if (empty($uploadErrors)) {
                    $storedName = bin2hex(random_bytes(20)) . '.' . $allowed[$mime];
                    $uploadDir = __DIR__ . '/storage/dokumen';
                    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0750, true) && !is_dir($uploadDir)) {
                        $uploadErrors[] = 'Folder penyimpanan tidak dapat dibuat.';
                    } elseif (!is_writable($uploadDir)) {
                        $uploadErrors[] = 'Folder storage/dokumen tidak memiliki izin tulis.';
                    } else {
                        $destination = $uploadDir . DIRECTORY_SEPARATOR . $storedName;
                        $oldStmt = $pdo->prepare('SELECT brk_nama_file FROM berkas WHERE pdt_id = :pid AND brk_jenis = :jenis LIMIT 1');
                        $oldStmt->execute(['pid' => $pdtId, 'jenis' => $jenis]);
                        $oldName = $oldStmt->fetchColumn() ?: null;
                        try {
                            if (!move_uploaded_file($file['tmp_name'], $destination)) {
                                throw new RuntimeException('File gagal dipindahkan.');
                            }
                            $pdo->beginTransaction();
                            $save = $pdo->prepare(
                                'INSERT INTO berkas (pdt_id, brk_jenis, brk_nama_file, brk_ukuran_file, brk_tgl_up)
                                 VALUES (:pid, :jenis, :nama, :ukuran, NOW())
                                 ON DUPLICATE KEY UPDATE brk_nama_file = VALUES(brk_nama_file), brk_ukuran_file = VALUES(brk_ukuran_file), brk_tgl_up = NOW()'
                            );
                            $save->execute(['pid' => $pdtId, 'jenis' => $jenis, 'nama' => $storedName, 'ukuran' => (int)$file['size']]);
                            $pdo->commit();
                            if ($oldName && $oldName !== $storedName) {
                                $oldPath = $uploadDir . DIRECTORY_SEPARATOR . basename((string)$oldName);
                                if (is_file($oldPath)) { @unlink($oldPath); }
                            }
                            flash('success', $label . ' berhasil diunggah.');
                            redirect('upload_berkas.php');
                        } catch (Throwable $e) {
                            if ($pdo->inTransaction()) $pdo->rollBack();
                            if (is_file($destination)) { @unlink($destination); }
                            error_log('Upload error: ' . $e->getMessage());
                            $uploadErrors[] = 'File gagal disimpan. Pastikan tabel berkas memiliki unique key (pdt_id, brk_jenis) untuk replace.';
                        }
                    }
                }
            }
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
  <title>Upload Berkas — PPDB SMK Nusantara</title>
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
      <li><a class="active" href="upload_berkas.php">Dokumen</a></li>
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
      <span class="eyebrow">Dokumen Pendaftaran</span>
      <h1 class="page-title">Upload Berkas</h1>
      <p class="page-sub">Unggah berkas wajib satu per satu. Berkas dapat diganti sebelum pendaftaran dikirim.</p>
    </header>

    <div class="alert-info-app">Pas foto: JPG/PNG, maks. 2 MB. Dokumen lain: PDF/JPG/PNG, maks. 2 MB.</div>
    <?php if ($msgSuccess): ?><div class="alert-ok"><?= e($msgSuccess) ?></div><?php endif; ?>
    <?php if (!empty($uploadErrors)): ?>
      <div class="alert-app"><p>Terjadi kesalahan:</p><ul><?php foreach ($uploadErrors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>
    <?php if ($locked): ?>
      <div class="alert-app"><p>Pendaftaran sudah dikirim/diverifikasi. Penggantian dokumen dinonaktifkan.</p></div>
    <?php endif; ?>

    <div class="card-app static">
      <h2 class="section-title">Berkas Wajib</h2>
      <div class="row g-4">
        <?php foreach ($types as $key => $label):
          $doc = $docExisting[$key] ?? null;
          $accept = $key === 'pas_foto' ? '.jpg,.jpeg,.png,image/jpeg,image/png' : '.pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png';
        ?>
          <div class="col-lg-6">
            <form method="post" enctype="multipart/form-data" action="upload_berkas.php" class="h-100">
              <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
              <input type="hidden" name="jenis" value="<?= e($key) ?>">
              <label class="form-label"><?= e($label) ?> <span class="req">*</span></label>
              <div class="d-flex justify-content-between align-items-center mb-2">
                <?php if ($doc): ?>
                  <span class="upload-meta"><?= e($doc['brk_nama_file']) ?> · <?= number_format(((int)$doc['brk_ukuran_file']) / 1024, 1) ?> KB</span>
                  <span class="badge-status st-diterima">Terunggah</span>
                <?php else: ?>
                  <span class="upload-meta">Belum ada berkas</span>
                  <span class="badge-status st-menunggu">Belum</span>
                <?php endif; ?>
              </div>
              <input type="file" class="form-control mb-2" name="file" accept="<?= e($accept) ?>" <?= $locked ? 'disabled' : '' ?> />
              <p class="form-text-app mb-3"><?= $key === 'pas_foto' ? 'JPG/PNG, maks. 2 MB.' : 'PDF/JPG/PNG, maks. 2 MB.' ?></p>
              <button type="submit" class="btn-red" <?= $locked ? 'disabled' : '' ?>><?= $doc ? 'Ganti' : 'Upload' ?></button>
            </form>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="d-flex flex-wrap gap-3 justify-content-between align-items-center mt-4">
      <a href="pendaftaran.php" class="btn-ghost text-decoration-none">&larr; Kembali ke Pendaftaran</a>
      <a href="kirim_pendaftaran.php" class="btn-red text-decoration-none">Lanjut Kirim Pendaftaran</a>
    </div>
  </div>
</main>

<footer class="app-footer">&copy; 2026 SMK Nusantara &mdash; Sistem PPDB Online</footer>
</body>
</html>

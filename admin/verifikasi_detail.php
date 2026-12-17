<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/student_helpers.php';
require_admin();

$pdo = db();
$adminName = $_SESSION['usr_nama'] ?? 'Admin';
$adminId = (int)($_SESSION['usr_id'] ?? 0);
$allowedStatus = ['menunggu','diverifikasi','diterima','ditolak'];

$pdtId = isset($_GET['id']) ? (int)$_GET['id'] : (int)($_POST['pdt_id'] ?? 0);
if ($pdtId <= 0) {
    flash('error', 'ID pendaftaran tidak valid.');
    redirect('verifikasi.php');
}

// Handle POST (status update) before loading display data
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $errors = [];
    $newStatus = trim((string)($_POST['status'] ?? ''));
    $catatan = trim((string)($_POST['catatan'] ?? ''));
    $pdtIdPost = (int)($_POST['pdt_id'] ?? 0);

    if (!verify_csrf($errors)) {
        // errors populated
    } elseif ($pdtIdPost !== $pdtId) {
        $errors[] = 'ID pendaftaran tidak cocok.';
    } elseif (!in_array($newStatus, $allowedStatus, true)) {
        $errors[] = 'Status tidak valid.';
    } elseif ($newStatus === 'ditolak' && $catatan === '') {
        // LOCKED CONTRACT: "Minta perbaikan" is represented as ditolak + required corrective note.
        $errors[] = 'Catatan wajib diisi jika status Ditolak / Minta Perbaikan.';
    } else {
        $st = $pdo->prepare('SELECT pdt_id, pdt_status FROM pendaftaran WHERE pdt_id=:id LIMIT 1');
        $st->execute(['id'=>$pdtId]);
        $cur = $st->fetch();
        if (!$cur) {
            $errors[] = 'Data pendaftaran tidak ditemukan.';
        } else {
            $old = (string)$cur['pdt_status'];
            try {
                $pdo->beginTransaction();
                $up = $pdo->prepare('UPDATE pendaftaran SET pdt_status=:s, pdt_catatan=:c WHERE pdt_id=:id');
                $up->execute(['s'=>$newStatus, 'c'=>($catatan !== '' ? $catatan : null), 'id'=>$pdtId]);
                $ins = $pdo->prepare('INSERT INTO riwayat_status (pdt_id, admin_id, rs_status_sblm, rs_status_baru, rs_catatan, rs_tgl_ubah) VALUES (:pid,:aid,:old,:new,:cat,NOW())');
                $ins->execute(['pid'=>$pdtId,'aid'=>$adminId,'old'=>$old,'new'=>$newStatus,'cat'=>($catatan !== '' ? $catatan : null)]);
                $pdo->commit();
                flash('success', 'Status pendaftaran berhasil diperbarui.');
                redirect('verifikasi_detail.php?id=' . $pdtId);
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $errors[] = 'Gagal menyimpan verifikasi: ' . $e->getMessage();
            }
        }
    }
    if (!empty($errors)) {
        flash('error', implode(' ', $errors));
        redirect('verifikasi_detail.php?id=' . $pdtId);
    }
}

$st = $pdo->prepare(
    "SELECT p.*, s.swa_nisn, s.swa_nama_lengkap, s.swa_kelamin, s.swa_tmpt_lahir, s.swa_tgl_lahir, s.swa_alamat, s.swa_asal_sekolah, s.swa_no_hp,
            u.usr_email, u.usr_nama, j.jrs_kode, j.jrs_nama
     FROM pendaftaran p
     JOIN siswa s ON s.swa_id=p.swa_id
     JOIN users u ON u.usr_id=s.usr_id
     JOIN jurusan j ON j.jrs_id=p.jrs_id
     WHERE p.pdt_id=:id LIMIT 1"
);
$st->execute(['id'=>$pdtId]);
$reg = $st->fetch();
if (!$reg) {
    flash('error', 'Data pendaftaran tidak ditemukan.');
    redirect('verifikasi.php');
}

$berkas = $pdo->prepare('SELECT * FROM berkas WHERE pdt_id=:pid ORDER BY brk_jenis ASC, brk_id ASC');
$berkas->execute(['pid'=>$pdtId]);
$berkasRows = $berkas->fetchAll();

$hist = $pdo->prepare('SELECT rs.*, u.usr_nama AS admin_nama FROM riwayat_status rs LEFT JOIN users u ON u.usr_id=rs.admin_id WHERE rs.pdt_id=:pid ORDER BY rs.rs_tgl_ubah DESC, rs.rs_id DESC');
$hist->execute(['pid'=>$pdtId]);
$history = $hist->fetchAll();

function badge_class(string $status): string {
    return match($status) {
        'menunggu' => 'st-menunggu', 'diverifikasi' => 'st-diverifikasi', 'diterima' => 'st-diterima', 'ditolak' => 'st-ditolak', default => 'st-menunggu'
    };
}
$flashOk = get_flash('success'); $flashErr = get_flash('error');
$submittedAt = waktu_dikirim($pdo, $pdtId);
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Detail Verifikasi — PPDB SMK Nusantara</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Oswald:wght@500;600;700&display=swap" rel="stylesheet" />
  <link href="../assets/css/siswa.css" rel="stylesheet" />
  <link href="../assets/css/admin.css" rel="stylesheet" />
</head>
<body>
  <nav class="app-nav">
    <div class="container">
      <a class="brand" href="dashboard.php">SMK <span>Nusantara</span></a>
      <ul class="app-links">
        <li><a href="dashboard.php">Dashboard</a></li>
        <li><a href="pengguna.php">Pengguna</a></li>
        <li><a class="active" href="verifikasi.php">Verifikasi</a></li>
        <li><a href="jurusan.php">Jurusan</a></li>
        <li><a href="laporan.php">Laporan</a></li>
      </ul>
      <div class="user-box">
        <span><?= e($adminName) ?></span>
        <a class="btn-logout" href="../auth/logout.php">Logout</a>
      </div>
    </div>
  </nav>

  <main><div class="container">
      <a class="back-link" href="verifikasi.php">&larr; Kembali ke daftar verifikasi</a>

      <?php if ($flashOk): ?><div class="flash-app ok" role="status"><?= e($flashOk) ?></div><?php endif; ?>
      <?php if ($flashErr): ?><div class="flash-app error" role="alert"><?= e($flashErr) ?></div><?php endif; ?>

      <header class="page-header">
        <span class="eyebrow">Admin Panel / Verifikasi</span>
        <h1 class="page-title mb-2">Detail Pendaftaran</h1>
        <p class="page-sub mb-0">Periksa biodata, berkas, lalu tetapkan status pendaftaran.</p>
      </header>

      <section class="panel mb-4">
        <div class="panel-head d-flex flex-wrap justify-content-between align-items-start gap-3">
          <div>
            <h2><?= e($reg['swa_nama_lengkap']) ?></h2>
            <p><?= e($reg['pdt_no']) ?> &middot; NISN <?= e($reg['swa_nisn']) ?></p>
          </div>
          <span class="badge-status <?= e(badge_class($reg['pdt_status'])) ?>"><?= e(ucfirst($reg['pdt_status'])) ?></span>
        </div>
        <dl class="summary">
          <div class="summary-item"><dt>Email</dt><dd><?= e($reg['usr_email']) ?></dd></div>
          <div class="summary-item"><dt>No. HP</dt><dd><?= e($reg['swa_no_hp'] ?? '-') ?></dd></div>
          <div class="summary-item"><dt>Asal Sekolah</dt><dd><?= e($reg['swa_asal_sekolah'] ?? '-') ?></dd></div>
          <div class="summary-item"><dt>Jurusan Pilihan</dt><dd><?= e($reg['jrs_nama']) ?> (<?= e($reg['jrs_kode']) ?>)</dd></div>
          <div class="summary-item"><dt>Tanggal Daftar</dt><dd><?= e(date('d-m-Y H:i', strtotime((string)$reg['pdt_tgl_daftar']))) ?></dd></div>
          <div class="summary-item"><dt>Tanggal Kirim</dt><dd><?= $submittedAt ? e(date('d-m-Y H:i', strtotime($submittedAt))) : '<span class="muted">Belum tercatat</span>' ?></dd></div>
          <div class="summary-item"><dt>Jenis Kelamin</dt><dd><?= e(($reg['swa_kelamin'] ?? '') === 'L' ? 'Laki-laki' : (($reg['swa_kelamin'] ?? '') === 'P' ? 'Perempuan' : '-')) ?></dd></div>
          <div class="summary-item"><dt>TTL</dt><dd><?= e(($reg['swa_tmpt_lahir'] ?? '-') . ', ' . (!empty($reg['swa_tgl_lahir']) ? date('d-m-Y', strtotime((string)$reg['swa_tgl_lahir'])) : '-')) ?></dd></div>
          <div class="summary-item"><dt>Alamat</dt><dd><?= e($reg['swa_alamat'] ?? '-') ?></dd></div>
        </dl>
      </section>

      <div class="row g-4 mb-4">
        <div class="col-12">
          <section class="panel">
            <div class="panel-head"><h2>Berkas Pendaftaran</h2><p>Lihat berkas yang diunggah siswa. Gunakan endpoint lihat_berkas (bukan path storage langsung).</p></div>
            <div class="tbl-wrap">
              <table class="tbl">
                <thead><tr><th>Jenis Berkas</th><th>Nama File</th><th>Ukuran</th><th>Tanggal Upload</th><th>Aksi</th></tr></thead>
                <tbody>
                  <?php foreach ($berkasRows as $b): ?>
                    <tr>
                      <td><?= e(ucwords(str_replace('_',' ', (string)$b['brk_jenis']))) ?></td>
                      <td class="muted"><?= e($b['brk_nama_file']) ?></td>
                      <td class="muted"><?= number_format(((int)$b['brk_ukuran_file'])/1024, 1) ?> KB</td>
                      <td class="muted"><?= e(date('d-m-Y H:i', strtotime((string)$b['brk_tgl_up']))) ?></td>
                      <td>
                        <div class="action-group">
                          <a class="btn-sm-app red" href="lihat_berkas.php?id=<?= (int)$b['brk_id'] ?>" target="_blank" rel="noopener">Lihat</a>
                          <a class="btn-sm-app" href="lihat_berkas.php?id=<?= (int)$b['brk_id'] ?>&amp;unduh=1">Unduh</a>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <?php if (empty($berkasRows)): ?><div class="empty-state mt-3">Belum ada berkas yang diunggah.</div><?php endif; ?>
          </section>
        </div>
      </div>

      <div class="row g-4 mb-4">
        <div class="col-lg-7">
          <section class="panel">
            <div class="panel-head"><h2>Keputusan Verifikasi</h2><p>Pilih status baru dan tambahkan catatan jika diperlukan.</p></div>
            <form method="post" action="verifikasi_detail.php?id=<?= (int)$pdtId ?>" novalidate>
              <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
              <input type="hidden" name="pdt_id" value="<?= (int)$pdtId ?>" />
              <fieldset class="mb-4">
                <legend class="form-label mb-2">Status Baru <span class="req">*</span></legend>
                <!-- LOCKED CONTRACT: "Ditolak / Minta Perbaikan" = status 'ditolak' + REQUIRED corrective catatan. -->
                <div class="option-list">
                  <?php
                    $opts = [
                      'diverifikasi' => ['Diverifikasi','Berkas sudah diperiksa, menunggu keputusan akhir.'],
                      'diterima' => ['Diterima','Siswa dinyatakan diterima di jurusan pilihan.'],
                      'ditolak' => ['Ditolak / Minta Perbaikan','Pendaftaran tidak memenuhi syarat atau perlu perbaikan. Isi catatan wajib (jelaskan alasan/perbaikan yang diminta).'],
                    ];
                    foreach ($opts as $val => [$title,$desc]):
                  ?>
                  <div class="radio-card">
                    <input type="radio" name="status" id="st_<?= e($val) ?>" value="<?= e($val) ?>" <?= $reg['pdt_status']===$val ? 'checked' : '' ?> />
                    <label for="st_<?= e($val) ?>">
                      <span class="rc-title"><?= e($title) ?></span>
                      <div class="rc-meta"><?= e($desc) ?></div>
                    </label>
                  </div>
                  <?php endforeach; ?>
                </div>
              </fieldset>
              <div class="mb-4">
                <label for="catatan" class="form-label">Catatan Admin <span class="req">*</span> <span class="muted" style="font-weight:400;text-transform:none;letter-spacing:0">(wajib jika Ditolak / Minta Perbaikan)</span></label>
                <textarea class="form-control" id="catatan" name="catatan" rows="3" placeholder="Contoh: Pas foto tidak sesuai ketentuan. Mohon unggah ulang pas foto berlatar merah."><?= e((string)($reg['pdt_catatan'] ?? '')) ?></textarea>
                <p class="form-text-app">Catatan disimpan ke pendaftaran/riwayat_status dan ditampilkan pada alur status/bukti siswa.</p>
              </div>
              <button type="submit" class="btn-submit w-auto px-5">Simpan Verifikasi</button>
            </form>
          </section>
        </div>

        <div class="col-lg-5">
          <section class="panel">
            <div class="panel-head"><h2>Riwayat Status</h2><p>Perubahan status dari riwayat_status.</p></div>
            <?php foreach ($history as $h): ?>
              <div class="act-item">
                <div class="act-time"><?= e(date('d-m-Y H:i', strtotime((string)$h['rs_tgl_ubah']))) ?></div>
                <div>
                  <div class="act-main">
                    <?php if (!empty($h['rs_status_sblm'])): ?><span class="badge-status <?= e(badge_class((string)$h['rs_status_sblm'])) ?>"><?= e(ucfirst((string)$h['rs_status_sblm'])) ?></span> &rarr; <?php endif; ?>
                    <span class="badge-status <?= e(badge_class((string)$h['rs_status_baru'])) ?>"><?= e(ucfirst((string)$h['rs_status_baru'])) ?></span>
                  </div>
                  <div class="act-note"><?= e((string)($h['rs_catatan'] ?? '')) ?><?= !empty($h['admin_nama']) ? ' · oleh ' . e($h['admin_nama']) : '' ?></div>
                </div>
              </div>
            <?php endforeach; ?>
            <?php if (empty($history)): ?><div class="empty-state mt-3">Belum ada riwayat status.</div><?php endif; ?>
          </section>
        </div>
      </div>
  </div></main>
  <footer class="app-footer">&copy; 2026 SMK Nusantara &mdash; Sistem PPDB Online</footer>
</body>
</html>

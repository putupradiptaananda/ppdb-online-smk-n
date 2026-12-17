<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/student_helpers.php';
require_admin();

$pdo = db();
$adminName = $_SESSION['usr_nama'] ?? 'Admin';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($errors)) {
        // handled below
    } elseif (isset($_POST['jrs_toggle'])) {
        $jrsId = (int)($_POST['jrs_id'] ?? 0);
        $toggle = (string)$_POST['jrs_toggle'];
        if ($jrsId <= 0 || !in_array($toggle, ['aktifkan','nonaktifkan'], true)) {
            $errors[] = 'Permintaan toggle jurusan tidak valid.';
        } else {
            $newStatus = $toggle === 'aktifkan' ? 1 : 0;
            $up = $pdo->prepare('UPDATE jurusan SET jrs_status=:s WHERE jrs_id=:id');
            $up->execute(['s'=>$newStatus,'id'=>$jrsId]);
            flash('success', $newStatus === 1 ? 'Jurusan berhasil diaktifkan.' : 'Jurusan berhasil dinonaktifkan.');
            redirect('jurusan.php');
        }
    } else {
        $mode = trim((string)($_POST['jrs_mode'] ?? 'tambah'));
        $jrsId = (int)($_POST['jrs_id'] ?? 0);
        $kode = strtoupper(trim((string)($_POST['jrs_kode'] ?? '')));
        $nama = trim((string)($_POST['jrs_nama'] ?? ''));
        $kuota = (int)($_POST['jrs_kuota'] ?? -1);
        $status = (string)($_POST['jrs_status'] ?? '1');
        $deskripsi = trim((string)($_POST['jrs_deskripsi'] ?? ''));

        if ($kode === '' || strlen($kode) > 10) $errors[] = 'Kode jurusan wajib diisi (maks. 10 karakter).';
        if ($nama === '' || strlen($nama) < 3) $errors[] = 'Nama jurusan minimal 3 karakter.';
        if ($kuota < 0) $errors[] = 'Kuota tidak boleh negatif.';
        if (!in_array($status, ['0','1'], true)) $errors[] = 'Status jurusan tidak valid.';

        if (empty($errors)) {
            if ($mode === 'edit' && $jrsId > 0) {
                $st = $pdo->prepare('SELECT jrs_id FROM jurusan WHERE jrs_kode=:k AND jrs_id<>:id LIMIT 1');
                $st->execute(['k'=>$kode,'id'=>$jrsId]);
            } else {
                $st = $pdo->prepare('SELECT jrs_id FROM jurusan WHERE jrs_kode=:k LIMIT 1');
                $st->execute(['k'=>$kode]);
            }
            if ($st->fetch()) $errors[] = 'Kode jurusan sudah digunakan.';
        }

        if (empty($errors)) {
            if ($mode === 'edit' && $jrsId > 0) {
                $up = $pdo->prepare('UPDATE jurusan SET jrs_kode=:k, jrs_nama=:n, jrs_kuota=:q, jrs_deskripsi=:d, jrs_status=:s WHERE jrs_id=:id');
                $up->execute(['k'=>$kode,'n'=>$nama,'q'=>$kuota,'d'=>$deskripsi,'s'=>(int)$status,'id'=>$jrsId]);
                flash('success', 'Jurusan berhasil diperbarui.');
            } else {
                $ins = $pdo->prepare('INSERT INTO jurusan (jrs_kode, jrs_nama, jrs_kuota, jrs_deskripsi, jrs_status) VALUES (:k,:n,:q,:d,:s)');
                $ins->execute(['k'=>$kode,'n'=>$nama,'q'=>$kuota,'d'=>$deskripsi,'s'=>(int)$status]);
                flash('success', 'Jurusan berhasil ditambahkan.');
            }
            redirect('jurusan.php');
        }
    }

    if (!empty($errors)) {
        flash('error', implode(' ', $errors));
        redirect('jurusan.php');
    }
}

$rows = $pdo->query('SELECT j.*, (SELECT COUNT(*) FROM pendaftaran p WHERE p.jrs_id=j.jrs_id) AS dipakai FROM jurusan j ORDER BY j.jrs_status DESC, j.jrs_nama ASC')->fetchAll();
$flashOk = get_flash('success'); $flashErr = get_flash('error');
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Kelola Jurusan — PPDB SMK Nusantara</title>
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
        <li><a href="verifikasi.php">Verifikasi</a></li>
        <li><a class="active" href="jurusan.php">Jurusan</a></li>
        <li><a href="laporan.php">Laporan</a></li>
      </ul>
      <div class="user-box">
        <span><?= e($adminName) ?></span>
        <a class="btn-logout" href="../auth/logout.php">Logout</a>
      </div>
    </div>
  </nav>

  <main><div class="container">
      <?php if ($flashOk): ?><div class="flash-app ok" role="status"><?= e($flashOk) ?></div><?php endif; ?>
      <?php if ($flashErr): ?><div class="flash-app error" role="alert"><?= e($flashErr) ?></div><?php endif; ?>

      <header class="page-header d-flex flex-wrap justify-content-between align-items-end gap-3">
        <div>
          <span class="eyebrow">Admin Panel</span>
          <h1 class="page-title mb-0">Kelola Jurusan</h1>
          <p class="page-sub">Jurusan yang aktif akan tampil pada pilihan pendaftaran siswa.</p>
        </div>
        <button type="button" class="btn-solid-app" id="btnTambahJurusan" data-bs-toggle="modal" data-bs-target="#modalJurusan">Tambah Jurusan</button>
      </header>

      <div class="flash-app info">Jurusan yang sudah dipakai pada pendaftaran tidak boleh dihapus. Nonaktifkan jurusan agar tidak muncul di pendaftaran siswa.</div>

      <section class="panel mb-4">
        <div class="tbl-wrap">
          <table class="tbl">
            <thead><tr><th>Kode</th><th>Nama Jurusan</th><th>Kuota</th><th>Dipakai</th><th>Status</th><th>Deskripsi</th><th>Aksi</th></tr></thead>
            <tbody>
              <?php foreach ($rows as $j): $aktif = (int)$j['jrs_status'] === 1; ?>
                <tr>
                  <td><?= e($j['jrs_kode']) ?></td>
                  <td><?= e($j['jrs_nama']) ?></td>
                  <td class="muted"><?= (int)$j['jrs_kuota'] ?></td>
                  <td class="muted"><?= (int)$j['dipakai'] ?></td>
                  <td><span class="badge-status <?= $aktif ? 'st-diterima' : 'st-nonaktif' ?>"><?= $aktif ? 'Aktif' : 'Nonaktif' ?></span></td>
                  <td class="muted"><?= e($j['jrs_deskripsi']) ?></td>
                  <td class="action-group">
                    <button type="button" class="btn-sm-app" data-bs-toggle="modal" data-bs-target="#modalJurusan" data-mode="edit" data-id="<?= (int)$j['jrs_id'] ?>" data-kode="<?= e($j['jrs_kode']) ?>" data-nama="<?= e($j['jrs_nama']) ?>" data-kuota="<?= (int)$j['jrs_kuota'] ?>" data-status="<?= (int)$j['jrs_status'] ?>" data-deskripsi="<?= e($j['jrs_deskripsi']) ?>">Edit</button>
                    <form method="post" action="jurusan.php" class="d-inline">
                      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
                      <input type="hidden" name="jrs_id" value="<?= (int)$j['jrs_id'] ?>" />
                      <input type="hidden" name="jrs_toggle" value="<?= $aktif ? 'nonaktifkan' : 'aktifkan' ?>" />
                      <button type="submit" class="btn-sm-app <?= $aktif ? '' : 'red' ?>"><?= $aktif ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php if (empty($rows)): ?><div class="empty-state mt-3">Belum ada jurusan. Tambahkan jurusan pertama.</div><?php endif; ?>
      </section>
  </div></main>

  <div class="modal fade" id="modalJurusan" tabindex="-1" aria-labelledby="modalJurusanTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
      <form method="post" action="jurusan.php" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
        <input type="hidden" name="jrs_id" value="" />
        <input type="hidden" name="jrs_mode" value="tambah" />
        <div class="modal-header">
          <h2 class="modal-title" id="modalJurusanTitle">Tambah Jurusan</h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-md-4"><label for="j_kode" class="form-label">Kode <span class="req">*</span></label><input type="text" class="form-control text-uppercase" id="j_kode" name="jrs_kode" maxlength="10" required /></div>
            <div class="col-md-8"><label for="j_nama" class="form-label">Nama Jurusan <span class="req">*</span></label><input type="text" class="form-control" id="j_nama" name="jrs_nama" required /></div>
            <div class="col-md-6"><label for="j_kuota" class="form-label">Kuota <span class="req">*</span></label><input type="number" class="form-control" id="j_kuota" name="jrs_kuota" min="0" required /></div>
            <div class="col-md-6"><label for="j_status" class="form-label">Status <span class="req">*</span></label><select class="form-select" id="j_status" name="jrs_status" required><option value="1">Aktif</option><option value="0">Nonaktif</option></select></div>
            <div class="col-12"><label for="j_deskripsi" class="form-label">Deskripsi Singkat</label><textarea class="form-control" id="j_deskripsi" name="jrs_deskripsi" rows="3"></textarea></div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-outline-app" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn-solid-app">Simpan</button>
        </div>
      </form>
    </div></div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    var jurusanModal = document.getElementById('modalJurusan');
    document.getElementById('btnTambahJurusan').addEventListener('click', function () {
      jurusanModal.querySelector('#modalJurusanTitle').textContent = 'Tambah Jurusan';
      document.querySelector('#modalJurusan input[name="jrs_mode"]').value = 'tambah';
      document.querySelector('#modalJurusan input[name="jrs_id"]').value = '';
      document.getElementById('j_kode').value = '';
      document.getElementById('j_nama').value = '';
      document.getElementById('j_kuota').value = '';
      document.getElementById('j_status').value = '1';
      document.getElementById('j_deskripsi').value = '';
    });
    jurusanModal.addEventListener('show.bs.modal', function (event) {
      var btn = event.relatedTarget; if (!btn || btn.getAttribute('data-mode') !== 'edit') return;
      jurusanModal.querySelector('#modalJurusanTitle').textContent = 'Edit Jurusan';
      document.querySelector('#modalJurusan input[name="jrs_mode"]').value = 'edit';
      document.querySelector('#modalJurusan input[name="jrs_id"]').value = btn.getAttribute('data-id') || '';
      document.getElementById('j_kode').value = btn.getAttribute('data-kode') || '';
      document.getElementById('j_nama').value = btn.getAttribute('data-nama') || '';
      document.getElementById('j_kuota').value = btn.getAttribute('data-kuota') || '';
      document.getElementById('j_status').value = btn.getAttribute('data-status') || '1';
      document.getElementById('j_deskripsi').value = btn.getAttribute('data-deskripsi') || '';
    });
  </script>
</body>
</html>

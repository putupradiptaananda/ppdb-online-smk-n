<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/student_helpers.php';
require_admin();

$pdo = db();
$adminName = $_SESSION['usr_nama'] ?? 'Admin';

$status = trim((string)($_GET['status'] ?? ''));
$q = trim((string)($_GET['q'] ?? ''));
$sort = trim((string)($_GET['sort'] ?? 'terbaru'));
$allowedStatus = ['menunggu','diverifikasi','diterima','ditolak'];
$where = [];
$params = [];
if (in_array($status, $allowedStatus, true)) { $where[] = 'p.pdt_status = :status'; $params['status'] = $status; }
if ($q !== '') {
    $where[] = '(p.pdt_no LIKE :q OR s.swa_nama_lengkap LIKE :q OR s.swa_nisn LIKE :q)';
    $params['q'] = "%$q%";
}
$order = 'p.pdt_tgl_daftar DESC';
if ($sort === 'terlama') $order = 'p.pdt_tgl_daftar ASC';
if ($sort === 'nama') $order = 's.swa_nama_lengkap ASC';

$sql = "SELECT p.pdt_id, p.pdt_no, s.swa_nama_lengkap, s.swa_nisn, j.jrs_kode, j.jrs_nama, p.pdt_tgl_daftar, p.pdt_status,
        (SELECT COUNT(*) FROM berkas b WHERE b.pdt_id=p.pdt_id) AS jml_berkas
        FROM pendaftaran p
        JOIN siswa s ON s.swa_id=p.swa_id
        JOIN jurusan j ON j.jrs_id=p.jrs_id";
if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
$sql .= ' ORDER BY ' . $order;
$st = $pdo->prepare($sql); $st->execute($params); $rows = $st->fetchAll();

function badge_class(string $status): string {
    return match($status) {
        'menunggu' => 'st-menunggu',
        'diverifikasi' => 'st-diverifikasi',
        'diterima' => 'st-diterima',
        'ditolak' => 'st-ditolak',
        default => 'st-menunggu',
    };
}
$flashOk = get_flash('success'); $flashErr = get_flash('error');
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Verifikasi Pendaftaran — PPDB SMK Nusantara</title>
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
      <?php if ($flashOk): ?><div class="flash-app ok" role="status"><?= e($flashOk) ?></div><?php endif; ?>
      <?php if ($flashErr): ?><div class="flash-app error" role="alert"><?= e($flashErr) ?></div><?php endif; ?>

      <header class="page-header">
        <span class="eyebrow">Admin Panel</span>
        <h1 class="page-title">Verifikasi Pendaftaran</h1>
        <p class="page-sub">Periksa data, berkas, dan ubah status pendaftaran calon siswa.</p>
      </header>

      <form class="toolbar row g-3 align-items-end" method="get" action="verifikasi.php">
        <div class="col-lg-4">
          <label for="q" class="form-label">Cari</label>
          <input type="search" class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="No. pendaftaran, nama, atau NISN" />
        </div>
        <div class="col-lg-3">
          <label for="status" class="form-label">Status</label>
          <select class="form-select" id="status" name="status">
            <option value="" <?= $status===''?'selected':'' ?>>Semua</option>
            <?php foreach ($allowedStatus as $s): ?>
              <option value="<?= e($s) ?>" <?= $status===$s?'selected':'' ?>><?= e(ucfirst($s)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-lg-3">
          <label for="sort" class="form-label">Urutkan</label>
          <select class="form-select" id="sort" name="sort">
            <option value="terbaru" <?= $sort==='terbaru'?'selected':'' ?>>Terbaru</option>
            <option value="terlama" <?= $sort==='terlama'?'selected':'' ?>>Terlama</option>
            <option value="nama" <?= $sort==='nama'?'selected':'' ?>>Nama A-Z</option>
          </select>
        </div>
        <div class="col-lg-2 d-flex gap-2 justify-content-end">
          <a class="btn-outline-app" href="verifikasi.php">Reset</a>
          <button type="submit" class="btn-solid-app">Terapkan</button>
        </div>
      </form>

      <section class="panel mb-4">
        <div class="tbl-wrap">
          <table class="tbl">
            <thead><tr><th>No. Pendaftaran</th><th>Nama Siswa</th><th>NISN</th><th>Jurusan</th><th>Tanggal</th><th>Berkas</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
              <?php foreach ($rows as $r): $bc = (int)$r['jml_berkas']; ?>
                <tr>
                  <td><?= e($r['pdt_no']) ?></td>
                  <td><?= e($r['swa_nama_lengkap']) ?></td>
                  <td class="muted"><?= e($r['swa_nisn']) ?></td>
                  <td><?= e($r['jrs_kode']) ?> <span class="muted">· <?= e($r['jrs_nama']) ?></span></td>
                  <td class="muted"><?= e(date('d-m-Y H:i', strtotime((string)$r['pdt_tgl_daftar']))) ?></td>
                  <td><span class="muted"><?= $bc ?>/4</span></td>
                  <td><span class="badge-status <?= e(badge_class($r['pdt_status'])) ?>"><?= e(ucfirst($r['pdt_status'])) ?></span></td>
                  <td><a class="btn-sm-app red" href="verifikasi_detail.php?id=<?= (int)$r['pdt_id'] ?>">Tinjau</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="tbl-foot"><span>Menampilkan <?= count($rows) ?> data</span></div>
        <?php if (empty($rows)): ?><div class="empty-state mt-3">Belum ada pendaftaran masuk.</div><?php endif; ?>
      </section>
  </div></main>
  <footer class="app-footer">&copy; 2026 SMK Nusantara &mdash; Sistem PPDB Online</footer>
</body>
</html>

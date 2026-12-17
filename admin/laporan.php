<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/student_helpers.php';
require_admin();
$pdo = db();
$adminName = $_SESSION['usr_nama'] ?? 'Admin';

$counts = $pdo->query("SELECT pdt_status, COUNT(*) c FROM pendaftaran GROUP BY pdt_status")->fetchAll();
$byStatus = ['menunggu'=>0,'diverifikasi'=>0,'diterima'=>0,'ditolak'=>0];
foreach ($counts as $r) { if (isset($byStatus[$r['pdt_status']])) $byStatus[$r['pdt_status']] = (int)$r['c']; }
$total = array_sum($byStatus);
$byJurusan = $pdo->query("SELECT j.jrs_kode, j.jrs_nama, j.jrs_kuota, j.jrs_status,
    COUNT(p.pdt_id) AS total,
    SUM(CASE WHEN p.pdt_status='menunggu' THEN 1 ELSE 0 END) AS menunggu,
    SUM(CASE WHEN p.pdt_status='diverifikasi' THEN 1 ELSE 0 END) AS diverifikasi,
    SUM(CASE WHEN p.pdt_status='diterima' THEN 1 ELSE 0 END) AS diterima,
    SUM(CASE WHEN p.pdt_status='ditolak' THEN 1 ELSE 0 END) AS ditolak
  FROM jurusan j
  LEFT JOIN pendaftaran p ON p.jrs_id = j.jrs_id
  GROUP BY j.jrs_id, j.jrs_kode, j.jrs_nama, j.jrs_kuota, j.jrs_status
  ORDER BY j.jrs_nama ASC")->fetchAll();
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Laporan PPDB — PPDB SMK Nusantara</title>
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
        <li><a href="jurusan.php">Jurusan</a></li>
        <li><a class="active" href="laporan.php">Laporan</a></li>
      </ul>
      <div class="user-box">
        <span><?= e($adminName) ?></span>
        <a class="btn-logout" href="../auth/logout.php">Logout</a>
      </div>
    </div>
  </nav>

  <main><div class="container">
      <header class="page-header d-flex flex-wrap justify-content-between align-items-end gap-3">
        <div>
          <span class="eyebrow">Admin Panel</span>
          <h1 class="page-title mb-0">Laporan PPDB</h1>
          <p class="page-sub">Ringkasan pendaftaran per status dan per jurusan (tahun ajaran 2026/2027).</p>
        </div>
        <div>
          <a class="btn-solid-app" href="cetak_daftar_pendaftar.php?print=1" target="_blank" rel="noopener">Cetak Daftar Pendaftar (PDF)</a>
        </div>
      </header>

      <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3"><div class="stat-card"><span class="label">Total</span><div class="value"><?= $total ?></div><div class="meta">Semua pendaftaran</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card accent-yellow"><span class="label">Menunggu</span><div class="value"><?= $byStatus['menunggu'] ?></div><div class="meta">Perlu verifikasi</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card accent-green"><span class="label">Diterima</span><div class="value"><?= $byStatus['diterima'] ?></div><div class="meta">Lulus seleksi</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card"><span class="label">Ditolak</span><div class="value"><?= $byStatus['ditolak'] ?></div><div class="meta">Tidak lolos / perbaikan</div></div></div>
      </div>

      <section class="panel mb-4">
        <div class="panel-head"><h2>Rekap Per Jurusan</h2><p>Jumlah pendaftar berdasarkan jurusan pilihan.</p></div>
        <div class="tbl-wrap">
          <table class="tbl">
            <thead><tr><th>Kode</th><th>Jurusan</th><th>Kuota</th><th>Status</th><th>Total</th><th>Menunggu</th><th>Diverifikasi</th><th>Diterima</th><th>Ditolak</th></tr></thead>
            <tbody>
              <?php foreach ($byJurusan as $j): ?>
                <tr>
                  <td><?= e($j['jrs_kode']) ?></td>
                  <td><?= e($j['jrs_nama']) ?></td>
                  <td class="muted"><?= (int)$j['jrs_kuota'] ?></td>
                  <td><span class="badge-status <?= ((int)$j['jrs_status']===1)?'st-diterima':'st-nonaktif' ?>"><?= ((int)$j['jrs_status']===1)?'Aktif':'Nonaktif' ?></span></td>
                  <td><?= (int)$j['total'] ?></td>
                  <td class="muted"><?= (int)$j['menunggu'] ?></td>
                  <td class="muted"><?= (int)$j['diverifikasi'] ?></td>
                  <td class="muted"><?= (int)$j['diterima'] ?></td>
                  <td class="muted"><?= (int)$j['ditolak'] ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php if (empty($byJurusan)): ?><div class="empty-state mt-3">Belum ada data jurusan.</div><?php endif; ?>
      </section>

      <div class="flash-app info mb-0">
        <p class="mb-1">Daftar pendaftar (NISN, Nama, Jurusan, No HP) tersedia di halaman cetak khusus. Di dialog cetak, pilih <strong>Save as PDF</strong> untuk menyimpan sebagai PDF.</p>
        <a class="btn-sm-app" href="cetak_daftar_pendaftar.php?print=1" target="_blank" rel="noopener">Buka &amp; Cetak Daftar Pendaftar</a>
      </div>
  </div></main>
  <footer class="app-footer">&copy; 2026 SMK Nusantara &mdash; Sistem PPDB Online</footer>
</body>
</html>

<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/student_helpers.php';
require_admin();
$pdo = db();
$adminName = $_SESSION['usr_nama'] ?? 'Admin';

$rows = $pdo->query(
    "SELECT s.swa_nisn, s.swa_nama_lengkap, j.jrs_nama, s.swa_no_hp
     FROM pendaftaran p
     JOIN siswa s ON s.swa_id = p.swa_id
     JOIN jurusan j ON j.jrs_id = p.jrs_id
     ORDER BY s.swa_nama_lengkap ASC, j.jrs_nama ASC"
)->fetchAll();
$flashErr = get_flash('error');
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Daftar Pendaftar — PPDB SMK Nusantara</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Oswald:wght@500;600;700&display=swap" rel="stylesheet" />
  <link href="../assets/css/siswa.css" rel="stylesheet" />
  <link href="../assets/css/admin.css" rel="stylesheet" />
  <style>
    @page { size: A4 portrait; margin: 14mm; }
    @media print {
      body { background: #fff !important; color: #111 !important; }
      .app-nav, .app-footer, .no-print { display: none !important; }
      .panel, .stat-card { background: #fff !important; border: 1px solid #999 !important; box-shadow: none !important; transform: none !important; }
      .tbl th, .tbl td { border-bottom: 1px solid #999 !important; color: #111 !important; padding: .55rem .6rem; }
      .tbl thead { display: table-header-group; }
      .badge-status { color: #111 !important; background: #fff !important; border-color: #555 !important; }
      h1, h2, .eyebrow, .page-title { color: #111 !important; }
      .muted { color: #444 !important; }
      .print-meta { display: block !important; color: #444 !important; font-size: .85rem; margin-top: .25rem; }
    }
    .print-meta { display: none; }
  </style>
</head>
<body>
  <nav class="app-nav no-print">
    <div class="container">
      <a class="brand" href="dashboard.php">SMK <span>Nusantara</span></a>
      <ul class="app-links">
        <li><a href="dashboard.php">Dashboard</a></li>
        <li><a href="pengguna.php">Pengguna</a></li>
        <li><a href="verifikasi.php">Verifikasi</a></li>
        <li><a href="jurusan.php">Jurusan</a></li>
        <li><a href="laporan.php">Laporan</a></li>
      </ul>
      <div class="user-box">
        <span><?= e($adminName) ?></span>
        <a class="btn-logout" href="../auth/logout.php">Logout</a>
      </div>
    </div>
  </nav>

  <main>
    <div class="container">
      <header class="page-header mb-4 d-flex flex-wrap justify-content-between align-items-end gap-3">
        <div>
          <span class="eyebrow">Admin Panel</span>
          <h1 class="page-title mb-1">Daftar Pendaftar</h1>
          <p class="page-sub">Daftar calon siswa yang telah mendaftar (tahun ajaran 2026/2027).</p>
          <p class="print-meta">Dicetak oleh: <?= e($adminName) ?> &middot; Tanggal cetak: <?= e(date('d-m-Y H:i')) ?> WIB</p>
        </div>
        <button type="button" class="btn-solid-app no-print" onclick="window.print()">Cetak Daftar</button>
      </header>

      <?php if ($flashErr): ?>
        <div class="flash-app error no-print" role="alert"><?= e($flashErr) ?></div>
      <?php endif; ?>

      <section class="panel mb-4">
        <div class="tbl-wrap">
          <table class="tbl">
            <thead>
              <tr><th>No</th><th>NISN</th><th>Nama</th><th>Jurusan</th><th>No. HP</th></tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $i => $p): ?>
                <tr>
                  <td class="muted"><?= $i + 1 ?></td>
                  <td class="muted"><?= e($p['swa_nisn']) ?></td>
                  <td><?= e($p['swa_nama_lengkap']) ?></td>
                  <td><?= e($p['jrs_nama']) ?></td>
                  <td class="muted"><?= e($p['swa_no_hp'] ?? '-') ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="tbl-foot"><span>Total: <?= count($rows) ?> pendaftar</span></div>
        <?php if (empty($rows)): ?><div class="empty-state mt-3">Belum ada data pendaftar.</div><?php endif; ?>
      </section>
    </div>
  </main>

  <footer class="app-footer no-print">&copy; 2026 SMK Nusantara &mdash; Sistem PPDB Online</footer>
</body>
</html>

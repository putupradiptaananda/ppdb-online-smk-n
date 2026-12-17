<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/student_helpers.php';
require_admin();

$pdo = db();
$adminName = $_SESSION['usr_nama'] ?? 'Admin';

// Stats
$stats = [
  'total_pendaftar' => 0,
  'menunggu' => 0,
  'diverifikasi' => 0,
  'diterima' => 0,
  'ditolak' => 0,
  'total_siswa' => 0,
  'total_berkas' => 0,
];
$stats['total_pendaftar'] = (int)$pdo->query('SELECT COUNT(*) FROM pendaftaran')->fetchColumn();
$stats['total_siswa'] = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE usr_role='siswa'")->fetchColumn();
$stats['total_berkas'] = (int)$pdo->query('SELECT COUNT(*) FROM berkas')->fetchColumn();
$stStatus = $pdo->query("SELECT pdt_status, COUNT(*) c FROM pendaftaran GROUP BY pdt_status");
foreach ($stStatus->fetchAll() as $row) {
    $k = $row['pdt_status'];
    if (isset($stats[$k])) $stats[$k] = (int)$row['c'];
}

$recent = $pdo->query(
    "SELECT p.pdt_id, p.pdt_no, s.swa_nama_lengkap, s.swa_nisn, j.jrs_nama, j.jrs_kode, p.pdt_tgl_daftar, p.pdt_status
     FROM pendaftaran p
     JOIN siswa s ON s.swa_id = p.swa_id
     JOIN jurusan j ON j.jrs_id = p.jrs_id
     ORDER BY p.pdt_tgl_daftar DESC
     LIMIT 8"
)->fetchAll();

$activity = $pdo->query(
    "SELECT rs.rs_tgl_ubah, p.pdt_no, s.swa_nama_lengkap, rs.rs_status_sblm, rs.rs_status_baru, rs.rs_catatan, u.usr_nama AS admin_nama
     FROM riwayat_status rs
     JOIN pendaftaran p ON p.pdt_id = rs.pdt_id
     JOIN siswa s ON s.swa_id = p.swa_id
     LEFT JOIN users u ON u.usr_id = rs.admin_id
     ORDER BY rs.rs_tgl_ubah DESC, rs.rs_id DESC
     LIMIT 8"
)->fetchAll();

function badge_class(string $status): string {
    return match($status) {
        'menunggu' => 'st-menunggu',
        'diverifikasi' => 'st-diverifikasi',
        'diterima' => 'st-diterima',
        'ditolak' => 'st-ditolak',
        default => 'st-menunggu',
    };
}
$flashOk = get_flash('success');
$flashErr = get_flash('error');
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Dashboard Admin — PPDB SMK Nusantara</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Oswald:wght@500;600;700&display=swap" rel="stylesheet" />
  <link href="../assets/css/siswa.css" rel="stylesheet" />
  <link href="../assets/css/admin.css" rel="stylesheet" />
  <style>
    /* Admin-only additions. Tokens come from siswa.css and admin.css. */
    .stat-card { background: var(--bg-card); border: 1px solid var(--border-card-light); border-radius: 2px; padding: 1.25rem 1.4rem; height: 100%; position: relative; }
    .stat-card::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 3px; background: var(--accent-red); }
    .stat-card.accent-green::before { background: #8bf4a9; }
    .stat-card.accent-yellow::before { background: #e0b44c; }
    .stat-card .label { display:block; font-family:var(--font-heading); font-size:1rem; font-weight:600; letter-spacing:1px; text-transform:uppercase; color:var(--text-muted-light); margin-bottom:.5rem; }
    .stat-card .value { font-family:var(--font-heading); font-size:2.4rem; font-weight:700; color:var(--text-light); line-height:1; margin-bottom:.4rem; }
    .stat-card .meta { font-size:.85rem; color:var(--text-muted); }
    .panel { background:var(--bg-card); border:1px solid var(--border-card-light); border-radius:2px; padding:1.5rem; height:100%; }
    .panel-head { margin-bottom:1.25rem; padding-bottom:1rem; border-bottom:1px solid var(--border-card-light); }
    .panel-head h2 { font-family:var(--font-heading); font-size:1.3rem; font-weight:700; letter-spacing:1px; text-transform:uppercase; color:var(--text-light); margin:0 0 .25rem 0; }
    .panel-head p { margin:0; font-size:.88rem; color:var(--text-muted-light); }
    .dist-row { margin-bottom:1rem; }
    .dist-row:last-child { margin-bottom:0; }
    .dist-top { display:flex; justify-content:space-between; font-size:.88rem; margin-bottom:.35rem; }
    .dist-top span:first-child { color:var(--text-light); }
    .dist-count { color:var(--text-muted-light); font-variant-numeric: tabular-nums; }
    .bar-track { height:6px; background:var(--bg-dark); border:1px solid var(--border-card-light); border-radius:2px; overflow:hidden; }
    .bar-fill { height:100%; border-radius:2px; }
    .bar-menunggu { background:#e0b44c; } .bar-diverifikasi{background:#8fb3d9;} .bar-diterima{background:#8bf4a9;} .bar-ditolak{background:#ff8b94;}
    .tbl-wrap { overflow-x:auto; }
    .tbl { width:100%; border-collapse:collapse; font-size:.9rem; min-width:760px; }
    .tbl th, .tbl td { padding:.85rem .9rem; text-align:left; vertical-align:middle; border-bottom:1px solid var(--border-card-light); }
    .tbl th { font-family:var(--font-heading); font-size:.85rem; font-weight:600; letter-spacing:1px; text-transform:uppercase; color:var(--text-muted-light); white-space:nowrap; }
    .tbl td { color:var(--text-light); } .tbl tbody tr:hover { background:rgba(255,255,255,0.02); } .tbl .muted{ color:var(--text-muted-light); }
    .act-item { display:flex; gap:1rem; padding:.9rem 0; border-bottom:1px solid var(--border-card-light); font-size:.9rem; }
    .act-item:last-child { border-bottom:0; padding-bottom:0; }
    .act-time { flex:0 0 150px; color:var(--text-muted); font-size:.82rem; padding-top:.15rem; white-space:nowrap; }
    .act-main { color:var(--text-light); }
    .act-note { color:var(--text-muted-light); font-size:.84rem; margin-top:.2rem; }
    .qa-link { display:block; background:var(--bg-dark); border:1px solid var(--border-card-light); border-radius:2px; padding:1rem 1.1rem; text-decoration:none; transition:all .2s ease; height:100%; }
    .qa-link:hover { border-color:var(--accent-red); }
    .qa-link strong { display:block; font-family:var(--font-heading); font-size:1.05rem; font-weight:600; letter-spacing:.5px; color:var(--text-light); margin-bottom:.2rem; }
    .qa-link span { font-size:.82rem; color:var(--text-muted-light); }
  </style>
</head>
<body>
  <nav class="app-nav">
    <div class="container">
      <a class="brand" href="dashboard.php">SMK <span>Nusantara</span></a>
      <ul class="app-links">
        <li><a class="active" href="dashboard.php">Dashboard</a></li>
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
      <header class="page-header">
        <span class="eyebrow">Admin Panel</span>
        <h1 class="page-title">Dashboard Admin</h1>
        <p class="page-sub">Ringkasan data PPDB SMK Nusantara tahun ajaran 2026/2027.</p>
      </header>

      <?php if ($flashOk): ?><div class="flash-app ok" role="status"><?= e($flashOk) ?></div><?php endif; ?>
      <?php if ($flashErr): ?><div class="flash-app error" role="alert"><?= e($flashErr) ?></div><?php endif; ?>

      <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3"><div class="stat-card"><span class="label">Total Pendaftar</span><div class="value"><?= (int)$stats['total_pendaftar'] ?></div><div class="meta">Tahun ajaran 2026/2027</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card accent-yellow"><span class="label">Menunggu Verifikasi</span><div class="value"><?= (int)$stats['menunggu'] ?></div><div class="meta">Perlu tindakan admin</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card accent-green"><span class="label">Terverifikasi / Diterima</span><div class="value"><?= (int)$stats['diverifikasi'] + (int)$stats['diterima'] ?></div><div class="meta">Lolos verifikasi / diterima</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card"><span class="label">Total Akun Siswa</span><div class="value"><?= (int)$stats['total_siswa'] ?></div><div class="meta">Akun terdaftar</div></div></div>
      </div>
      <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3"><div class="stat-card"><span class="label">Diterima</span><div class="value"><?= (int)$stats['diterima'] ?></div><div class="meta">Sudah diterima</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card"><span class="label">Ditolak</span><div class="value"><?= (int)$stats['ditolak'] ?></div><div class="meta">Tidak memenuhi syarat</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card"><span class="label">Berkas Masuk</span><div class="value"><?= (int)$stats['total_berkas'] ?></div><div class="meta">File terunggah</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card accent-yellow"><span class="label">Perlu Review</span><div class="value"><?= (int)$stats['menunggu'] ?></div><div class="meta">Status menunggu</div></div></div>
      </div>

      <div class="row g-4 mb-4">
        <div class="col-lg-4">
          <section class="panel">
            <div class="panel-head"><h2>Status Pendaftaran</h2><p>Distribusi status tahun ajaran 2026/2027.</p></div>
            <?php $max = max(1, (int)$stats['total_pendaftar']); foreach (['menunggu'=>'Menunggu','diverifikasi'=>'Diverifikasi','diterima'=>'Diterima','ditolak'=>'Ditolak'] as $k=>$label): $count=(int)$stats[$k]; $pct=round(($count/$max)*100); ?>
              <div class="dist-row">
                <div class="dist-top"><span><?= e($label) ?></span><span class="dist-count"><?= $count ?></span></div>
                <div class="bar-track" role="img" aria-label="<?= e($label) ?>: <?= $count ?>"><div class="bar-fill bar-<?= e($k) ?>" style="width: <?= $pct ?>%;"></div></div>
              </div>
            <?php endforeach; ?>
          </section>
        </div>
        <div class="col-lg-8">
          <section class="panel">
            <div class="panel-head"><h2>Pendaftaran Terbaru / Perlu Verifikasi</h2><p>Daftar pendaftaran terbaru yang menunggu tindakan admin.</p></div>
            <div class="tbl-wrap">
              <table class="tbl">
                <thead><tr><th scope="col">No. Pendaftaran</th><th scope="col">Nama Siswa</th><th scope="col">NISN</th><th scope="col">Jurusan</th><th scope="col">Tanggal Daftar</th><th scope="col">Status</th><th scope="col">Aksi</th></tr></thead>
                <tbody>
                  <?php foreach ($recent as $r): ?>
                    <tr>
                      <td><?= e($r['pdt_no']) ?></td>
                      <td><?= e($r['swa_nama_lengkap']) ?></td>
                      <td class="muted"><?= e($r['swa_nisn']) ?></td>
                      <td><?= e($r['jrs_kode']) ?> <span class="muted">· <?= e($r['jrs_nama']) ?></span></td>
                      <td class="muted"><?= e(date('d-m-Y H:i', strtotime((string)$r['pdt_tgl_daftar']))) ?></td>
                      <td><span class="badge-status <?= e(badge_class($r['pdt_status'])) ?>"><?= e(ucfirst($r['pdt_status'])) ?></span></td>
                      <td><a class="btn-sm-app red" href="verifikasi_detail.php?id=<?= (int)$r['pdt_id'] ?>">Tinjau</a></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <?php if (empty($recent)): ?><div class="empty-state mt-3">Belum ada pendaftaran masuk.</div><?php endif; ?>
          </section>
        </div>
      </div>

      <div class="row g-4 mb-4">
        <div class="col-lg-8">
          <section class="panel">
            <div class="panel-head"><h2>Aktivitas Terbaru</h2><p>Riwayat perubahan status pendaftaran.</p></div>
            <?php foreach ($activity as $a): ?>
              <div class="act-item">
                <div class="act-time"><?= e(date('d-m-Y H:i', strtotime((string)$a['rs_tgl_ubah']))) ?></div>
                <div>
                  <div class="act-main"><strong><?= e($a['pdt_no']) ?></strong> · <?= e($a['swa_nama_lengkap']) ?></div>
                  <div class="act-main">
                    <?php if (!empty($a['rs_status_sblm'])): ?><span class="badge-status <?= e(badge_class((string)$a['rs_status_sblm'])) ?>"><?= e(ucfirst((string)$a['rs_status_sblm'])) ?></span> &rarr; <?php endif; ?>
                    <span class="badge-status <?= e(badge_class((string)$a['rs_status_baru'])) ?>"><?= e(ucfirst((string)$a['rs_status_baru'])) ?></span>
                  </div>
                  <div class="act-note"><?= e((string)($a['rs_catatan'] ?? '')) ?><?= !empty($a['admin_nama']) ? ' · oleh ' . e($a['admin_nama']) : '' ?></div>
                </div>
              </div>
            <?php endforeach; ?>
            <?php if (empty($activity)): ?><div class="empty-state mt-3">Belum ada aktivitas.</div><?php endif; ?>
          </section>
        </div>
        <div class="col-lg-4">
          <section class="panel">
            <div class="panel-head"><h2>Aksi Cepat</h2><p>Menu pengelolaan PPDB.</p></div>
            <div class="row g-3">
              <div class="col-6 col-lg-12"><a class="qa-link" href="pengguna.php"><strong>Kelola Pengguna</strong><span>Akun admin dan siswa</span></a></div>
              <div class="col-6 col-lg-12"><a class="qa-link" href="verifikasi.php"><strong>Verifikasi Pendaftaran</strong><span>Tinjau berkas dan ubah status</span></a></div>
              <div class="col-6 col-lg-12"><a class="qa-link" href="jurusan.php"><strong>Kelola Jurusan</strong><span>Kuota dan status jurusan</span></a></div>
              <div class="col-6 col-lg-12"><a class="qa-link" href="laporan.php"><strong>Rekap / Laporan</strong><span>Ringkasan data pendaftaran</span></a></div>
            </div>
          </section>
        </div>
      </div>
    </div>
  </main>
  <footer class="app-footer">&copy; 2026 SMK Nusantara &mdash; Sistem PPDB Online</footer>
</body>
</html>

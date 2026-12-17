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
     ORDER BY s.swa_nama_lengkap ASC, s.swa_nisn ASC"
)->fetchAll();
$total = count($rows);
$tanggalCetak = date('d-m-Y H:i');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Daftar Pendaftar - PPDB SMK Nusantara</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Oswald:wght@500;600;700&display=swap" rel="stylesheet" />
  <style>
    :root { --ink:#111; --muted:#555; --line:#333; --bg:#f3f4f6; }
    * { box-sizing: border-box; }
    body { margin:0; font-family:"DM Sans",sans-serif; color:var(--ink); background:var(--bg); }
    .screen-bar {
      position: sticky; top:0; z-index:10; display:flex; gap:12px; align-items:center; justify-content:space-between;
      padding:12px 20px; background:#141b21; color:#f5f5f5; border-bottom:1px solid #53607c;
    }
    .screen-bar a { color:#d6d6d6; text-decoration:none; font-size:14px; }
    .screen-bar a:hover { color:#fff; }
    .screen-bar .right { display:flex; gap:10px; align-items:center; flex-wrap:wrap; }
    .btn-print {
      appearance:none; border:1px solid #c9333b; background:#c9333b; color:#fff; padding:10px 16px;
      font:700 13px/1 "DM Sans",sans-serif; letter-spacing:.3px; cursor:pointer; border-radius:2px;
    }
    .btn-print:hover { background:#fff; color:#c9333b; }
    .hint { font-size:12px; color:#b8c0cc; }
    .page {
      max-width: 1120px; margin: 20px auto; background:#fff; padding: 18mm 14mm;
      border:1px solid #d7d7d7;
    }
    .school-name { font-family:"Oswald",sans-serif; font-size:24px; font-weight:700; letter-spacing:.5px; margin:0; color:#111; }
    .school-sub { font-size:13px; color:#222; margin:4px 0 0; }
    .report-title { font-family:"Oswald",sans-serif; font-size:28px; font-weight:700; letter-spacing:1px; margin:18px 0 4px; text-transform:uppercase; color:#111; }
    .meta { font-size:12px; color:var(--muted); margin:0 0 14px; }
    .meta strong { color:#222; }

    /* Use separate borders (not collapse) to avoid missing vertical lines in print */
    table { width:100%; border-collapse:separate; border-spacing:0; table-layout:fixed; border-top:1px solid var(--line); border-left:1px solid var(--line); }
    th, td {
      border-right:1px solid var(--line); border-bottom:1px solid var(--line);
      padding:8px 10px; font-size:12px; vertical-align:top; color:#111;
      word-wrap:break-word; overflow-wrap:break-word;
    }
    th { background:#efefef; font-weight:700; text-transform:uppercase; letter-spacing:.4px; font-size:11px; text-align:left; }
    tbody tr:nth-child(even) td { background:#fafafa; }
    .col-no { width:6%; text-align:center; }
    .col-nisn { width:16%; }
    .col-nama { width:30%; }
    .col-jurusan { width:28%; }
    .col-hp { width:20%; }
    .total { margin-top:10px; font-size:12px; color:#222; }
    .foot { margin-top:18px; font-size:11px; color:var(--muted); display:flex; justify-content:space-between; gap:12px; }
    .empty { padding:18px; border:1px solid #999; color:#444; font-size:13px; margin-top:12px; }

    @page { size: A4 landscape; margin: 12mm; }
    @media print {
      html, body { background:#fff !important; -webkit-print-color-adjust:exact; print-color-adjust:exact; }
      .screen-bar { display:none !important; }
      .page { max-width:none !important; width:auto !important; margin:0 !important; padding:0 !important; border:none !important; box-shadow:none !important; }
      table { width:100% !important; border-top:1px solid #000 !important; border-left:1px solid #000 !important; }
      th, td { border-right:1px solid #000 !important; border-bottom:1px solid #000 !important; color:#000 !important; }
      th { background:#efefef !important; }
      tbody tr:nth-child(even) td { background:#fafafa !important; }
      thead { display:table-header-group; }
      tfoot { display:table-footer-group; }
      tr { page-break-inside:avoid; }
    }
  </style>
</head>
<body>
  <div class="screen-bar">
    <a href="laporan.php">&larr; Kembali ke Laporan</a>
    <div class="right">
      <span class="hint">Untuk menyimpan PDF: klik Cetak, lalu pilih "Save as PDF".</span>
      <button type="button" class="btn-print" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>
  </div>

  <div class="page">
    <header>
      <p class="school-name">SMK NUSANTARA</p>
      <p class="school-sub">Penerimaan Peserta Didik Baru &mdash; Tahun Ajaran 2026/2027</p>
      <h1 class="report-title">Daftar Pendaftar</h1>
      <p class="meta"><strong>Dicetak oleh:</strong> <?= e($adminName) ?> &nbsp;|&nbsp; <strong>Tanggal cetak:</strong> <?= e($tanggalCetak) ?> WIB &nbsp;|&nbsp; <strong>Total:</strong> <?= $total ?> pendaftar</p>
    </header>

    <?php if (empty($rows)): ?>
      <div class="empty">Belum ada data pendaftar.</div>
    <?php else: ?>
      <table>
        <thead>
          <tr>
            <th class="col-no">No</th>
            <th class="col-nisn">NISN</th>
            <th class="col-nama">Nama</th>
            <th class="col-jurusan">Jurusan</th>
            <th class="col-hp">No HP</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $i => $row): ?>
            <tr>
              <td class="col-no"><?= $i + 1 ?></td>
              <td><?= e((string)$row['swa_nisn']) ?></td>
              <td><?= e((string)$row['swa_nama_lengkap']) ?></td>
              <td><?= e((string)$row['jrs_nama']) ?></td>
              <td><?= e((string)($row['swa_no_hp'] ?? '-')) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <div class="foot">
        <span>PPDB SMK Nusantara 2026/2027</span>
        <span>Dokumen daftar pendaftar</span>
      </div>
    <?php endif; ?>
  </div>

  <script>
    // Auto-open print dialog when opened with ?print=1
    if (new URLSearchParams(window.location.search).get('print') === '1') {
      window.addEventListener('load', function () { window.print(); });
    }
  </script>
</body>
</html>

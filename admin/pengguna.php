<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/student_helpers.php';
require_admin();

$pdo = db();
$adminName = $_SESSION['usr_nama'] ?? 'Admin';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['confirm_action'] ?? ($_POST['mode'] ?? '');
    if (!verify_csrf($errors)) {
        // fall through
    } elseif ($action === 'hapus') {
        $usrId = (int)($_POST['usr_id'] ?? 0);
        if ($usrId <= 0) {
            $errors[] = 'ID pengguna tidak valid.';
        } elseif ($usrId === (int)($_SESSION['usr_id'] ?? 0)) {
            $errors[] = 'Akun admin yang sedang login tidak dapat dihapus.';
        } else {
            // Prevent delete if user has siswa/pendaftaran history
            $st = $pdo->prepare('SELECT usr_role FROM users WHERE usr_id=:id LIMIT 1');
            $st->execute(['id'=>$usrId]);
            $target = $st->fetch();
            if (!$target) {
                $errors[] = 'Pengguna tidak ditemukan.';
            } else {
                $hasHistory = false;
                if ($target['usr_role'] === 'siswa') {
                    $chk = $pdo->prepare('SELECT 1 FROM siswa s JOIN pendaftaran p ON p.swa_id=s.swa_id WHERE s.usr_id=:id LIMIT 1');
                    $chk->execute(['id'=>$usrId]);
                    $hasHistory = (bool)$chk->fetchColumn();
                } else {
                    // admin: block if referenced in riwayat_status
                    $chk = $pdo->prepare('SELECT 1 FROM riwayat_status WHERE admin_id=:id LIMIT 1');
                    $chk->execute(['id'=>$usrId]);
                    $hasHistory = (bool)$chk->fetchColumn();
                }
                if ($hasHistory) {
                    $errors[] = 'Akun memiliki riwayat pendaftaran/aktivitas dan tidak dapat dihapus permanen.';
                } else {
                    $del = $pdo->prepare('DELETE FROM users WHERE usr_id=:id');
                    $del->execute(['id'=>$usrId]);
                    flash('success', 'Pengguna berhasil dihapus.');
                    redirect('pengguna.php');
                }
            }
        }
    } else {
        $mode = $_POST['mode'] ?? 'tambah';
        $usrId = (int)($_POST['usr_id'] ?? 0);
        $nama = trim((string)($_POST['nama'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $role = (string)($_POST['role'] ?? 'siswa');

        if ($nama === '' || strlen($nama) < 3) $errors[] = 'Nama minimal 3 karakter.';
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email tidak valid.';
        if (!in_array($role, ['admin','siswa'], true)) $errors[] = 'Role tidak valid.';
        if ($mode === 'tambah' && strlen($password) < 8) $errors[] = 'Password minimal 8 karakter untuk pengguna baru.';
        if ($mode === 'edit' && $password !== '' && strlen($password) < 8) $errors[] = 'Password baru minimal 8 karakter.';

        // unique email
        if (empty($errors)) {
            if ($mode === 'edit' && $usrId > 0) {
                $st = $pdo->prepare('SELECT usr_id FROM users WHERE usr_email=:e AND usr_id<>:id LIMIT 1');
                $st->execute(['e'=>$email,'id'=>$usrId]);
            } else {
                $st = $pdo->prepare('SELECT usr_id FROM users WHERE usr_email=:e LIMIT 1');
                $st->execute(['e'=>$email]);
            }
            if ($st->fetch()) $errors[] = 'Email sudah digunakan oleh akun lain.';
        }

        if (empty($errors)) {
            try {
                if ($mode === 'edit' && $usrId > 0) {
                    if ($password !== '') {
                        $hash = password_hash($password, PASSWORD_DEFAULT);
                        $up = $pdo->prepare('UPDATE users SET usr_nama=:n, usr_email=:e, usr_pass=:p, usr_role=:r WHERE usr_id=:id');
                        $up->execute(['n'=>$nama,'e'=>$email,'p'=>$hash,'r'=>$role,'id'=>$usrId]);
                    } else {
                        $up = $pdo->prepare('UPDATE users SET usr_nama=:n, usr_email=:e, usr_role=:r WHERE usr_id=:id');
                        $up->execute(['n'=>$nama,'e'=>$email,'r'=>$role,'id'=>$usrId]);
                    }
                    flash('success', 'Pengguna berhasil diperbarui.');
                } else {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $pdo->beginTransaction();
                    $ins = $pdo->prepare('INSERT INTO users (usr_nama, usr_email, usr_pass, usr_role) VALUES (:n,:e,:p,:r)');
                    $ins->execute(['n'=>$nama,'e'=>$email,'p'=>$hash,'r'=>$role]);
                    $newId = (int)$pdo->lastInsertId();
                    if ($role === 'siswa') {
                        // Create minimal siswa row so account is usable; admin can complete biodata later / student completes on login.
                        // Use placeholder unique NISN based on user id to satisfy NOT NULL+UNIQUE schema.
                        $nisn = str_pad((string)$newId, 10, '0', STR_PAD_LEFT);
                        $insS = $pdo->prepare("INSERT INTO siswa (usr_id, swa_nisn, swa_nama_lengkap, swa_kelamin, swa_no_hp) VALUES (:uid,:nisn,:nama,'L','-')");
                        $insS->execute(['uid'=>$newId,'nisn'=>$nisn,'nama'=>$nama]);
                    }
                    $pdo->commit();
                    flash('success', 'Pengguna berhasil ditambahkan.');
                }
                redirect('pengguna.php');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $errors[] = 'Gagal menyimpan pengguna: ' . $e->getMessage();
            }
        }
    }
    if (!empty($errors)) {
        flash('error', implode(' ', $errors));
        redirect('pengguna.php');
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$role = trim((string)($_GET['role'] ?? ''));
$where = [];
$params = [];
if ($q !== '') { $where[] = '(usr_nama LIKE :q OR usr_email LIKE :q)'; $params['q'] = "%$q%"; }
if (in_array($role, ['admin','siswa'], true)) { $where[] = 'usr_role = :role'; $params['role'] = $role; }
$sql = 'SELECT usr_id, usr_nama, usr_email, usr_role, usr_created_at FROM users';
if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
$sql .= ' ORDER BY usr_id DESC';
$st = $pdo->prepare($sql); $st->execute($params); $users = $st->fetchAll();
$flashOk = get_flash('success'); $flashErr = get_flash('error');
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Manajemen Pengguna — PPDB SMK Nusantara</title>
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
        <li><a class="active" href="pengguna.php">Pengguna</a></li>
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

  <main><div class="container">
      <?php if ($flashOk): ?><div class="flash-app ok" role="status"><?= e($flashOk) ?></div><?php endif; ?>
      <?php if ($flashErr): ?><div class="flash-app error" role="alert"><?= e($flashErr) ?></div><?php endif; ?>

      <header class="page-header d-flex flex-wrap justify-content-between align-items-end gap-3">
        <div>
          <span class="eyebrow">Admin Panel</span>
          <h1 class="page-title mb-0">Manajemen Pengguna</h1>
          <p class="page-sub">Kelola akun admin dan siswa.</p>
        </div>
        <button type="button" class="btn-solid-app" id="btnTambahUser" data-bs-toggle="modal" data-bs-target="#modalUser">Tambah Pengguna</button>
      </header>

      <form class="toolbar row g-3 align-items-end" method="get" action="pengguna.php">
        <div class="col-lg-6">
          <label for="q" class="form-label">Cari</label>
          <input type="search" class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="Nama atau email" />
        </div>
        <div class="col-lg-3">
          <label for="role" class="form-label">Role</label>
          <select class="form-select" id="role" name="role">
            <option value="" <?= $role===''?'selected':'' ?>>Semua</option>
            <option value="admin" <?= $role==='admin'?'selected':'' ?>>Admin</option>
            <option value="siswa" <?= $role==='siswa'?'selected':'' ?>>Siswa</option>
          </select>
        </div>
        <div class="col-lg-3 d-flex gap-2 justify-content-end">
          <a class="btn-outline-app" href="pengguna.php">Reset</a>
          <button type="submit" class="btn-solid-app">Terapkan</button>
        </div>
      </form>

      <section class="panel mb-4">
        <div class="tbl-wrap">
          <table class="tbl">
            <thead><tr><th>ID</th><th>Nama</th><th>Email</th><th>Role</th><th>Tanggal Dibuat</th><th>Aksi</th></tr></thead>
            <tbody>
              <?php foreach ($users as $u): ?>
              <tr>
                <td class="muted"><?= (int)$u['usr_id'] ?></td>
                <td><?= e($u['usr_nama']) ?></td>
                <td class="muted"><?= e($u['usr_email']) ?></td>
                <td><span class="badge-role <?= $u['usr_role']==='admin'?'admin':'' ?>"><?= e(ucfirst($u['usr_role'])) ?></span></td>
                <td class="muted"><?= e(date('d-m-Y H:i', strtotime((string)$u['usr_created_at']))) ?></td>
                <td class="action-group">
                  <button type="button" class="btn-sm-app" data-bs-toggle="modal" data-bs-target="#modalUser" data-mode="edit" data-id="<?= (int)$u['usr_id'] ?>" data-nama="<?= e($u['usr_nama']) ?>" data-email="<?= e($u['usr_email']) ?>" data-role="<?= e($u['usr_role']) ?>">Edit</button>
                  <?php if ((int)$u['usr_id'] !== (int)($_SESSION['usr_id'] ?? 0)): ?>
                  <button type="button" class="btn-sm-app red" data-bs-toggle="modal" data-bs-target="#modalConfirm" data-action="hapus" data-id="<?= (int)$u['usr_id'] ?>" data-name="<?= e($u['usr_nama']) ?>">Hapus</button>
                  <?php endif; ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="tbl-foot"><span>Menampilkan <?= count($users) ?> pengguna</span></div>
        <?php if (empty($users)): ?><div class="empty-state mt-3">Belum ada pengguna.</div><?php endif; ?>
      </section>
  </div></main>

  <div class="modal fade" id="modalUser" tabindex="-1" aria-labelledby="modalUserTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
      <form method="post" action="pengguna.php" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
        <input type="hidden" name="usr_id" id="u_id" value="" />
        <input type="hidden" name="mode" id="u_mode" value="tambah" />
        <div class="modal-header">
          <h2 class="modal-title" id="modalUserTitle">Tambah Pengguna</h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3"><label for="u_nama" class="form-label">Nama <span class="req">*</span></label><input type="text" class="form-control" id="u_nama" name="nama" required /></div>
          <div class="mb-3"><label for="u_email" class="form-label">Email <span class="req">*</span></label><input type="email" class="form-control" id="u_email" name="email" required /></div>
          <div class="mb-3"><label for="u_password" class="form-label" id="u_password_label">Password <span class="req" id="u_password_req">*</span></label><input type="password" class="form-control" id="u_password" name="password" autocomplete="new-password" /><p class="form-text-app" id="u_password_help">Minimal 8 karakter. Wajib diisi saat tambah pengguna.</p></div>
          <div class="mb-2"><label for="u_role" class="form-label">Role <span class="req">*</span></label><select class="form-select" id="u_role" name="role" required><option value="siswa">Siswa</option><option value="admin">Admin</option></select></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-outline-app" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn-solid-app">Simpan</button>
        </div>
      </form>
    </div></div>
  </div>

  <div class="modal fade" id="modalConfirm" tabindex="-1" aria-labelledby="modalConfirmTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title" id="modalConfirmTitle">Hapus Pengguna</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <p class="mb-3" id="modalConfirm-message">Anda akan menghapus akun ini.</p>
        <div class="flash-app error mb-0">Akun yang memiliki riwayat pendaftaran/aktivitas tidak dapat dihapus permanen.</div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-outline-app" data-bs-dismiss="modal">Batal</button>
        <form method="post" action="pengguna.php" class="d-inline">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
          <input type="hidden" name="usr_id" id="confirm_usr_id" value="" />
          <input type="hidden" name="confirm_action" id="confirm_action" value="hapus" />
          <button type="submit" class="btn-solid-app">Hapus</button>
        </form>
      </div>
    </div></div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    document.getElementById('modalConfirm').addEventListener('show.bs.modal', function (event) {
      var btn = event.relatedTarget; if (!btn) return;
      document.getElementById('confirm_usr_id').value = btn.getAttribute('data-id') || '';
      document.getElementById('confirm_action').value = 'hapus';
      document.getElementById('modalConfirm-message').innerHTML = 'Anda akan menghapus akun <strong>' + (btn.getAttribute('data-name') || 'pengguna ini') + '</strong>.';
    });
    var userModal = document.getElementById('modalUser');
    document.getElementById('btnTambahUser').addEventListener('click', function () {
      userModal.querySelector('#modalUserTitle').textContent = 'Tambah Pengguna';
      document.getElementById('u_mode').value = 'tambah';
      document.getElementById('u_id').value = '';
      document.getElementById('u_nama').value = '';
      document.getElementById('u_email').value = '';
      document.getElementById('u_password').value = '';
      document.getElementById('u_password').required = true;
      document.getElementById('u_password_req').style.display = '';
      document.getElementById('u_password_help').textContent = 'Minimal 8 karakter. Wajib diisi saat tambah pengguna.';
      document.getElementById('u_role').value = 'siswa';
    });
    userModal.addEventListener('show.bs.modal', function (event) {
      var btn = event.relatedTarget; if (!btn || btn.getAttribute('data-mode') !== 'edit') return;
      userModal.querySelector('#modalUserTitle').textContent = 'Edit Pengguna';
      document.getElementById('u_mode').value = 'edit';
      document.getElementById('u_id').value = btn.getAttribute('data-id') || '';
      document.getElementById('u_nama').value = btn.getAttribute('data-nama') || '';
      document.getElementById('u_email').value = btn.getAttribute('data-email') || '';
      document.getElementById('u_role').value = btn.getAttribute('data-role') || 'siswa';
      document.getElementById('u_password').value = '';
      document.getElementById('u_password').required = false;
      document.getElementById('u_password_req').style.display = 'none';
      document.getElementById('u_password_help').textContent = 'Minimal 8 karakter. Kosongkan jika tidak ingin mengubah password.';
    });
  </script>
</body>
</html>

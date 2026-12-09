<?php
/**
 * register.php - Halaman registrasi anggota Rumah Literasi
 *
 * Alur:
 *  1. Pengunjung mengisi nama lengkap, username, email, password, dan konfirmasi password.
 *  2. Server memvalidasi semua input dan memastikan username/email belum dipakai.
 *  3. Password disimpan dengan password_hash(), data masuk ke tabel `anggota`.
 *  4. Berhasil -> diarahkan ke login.php.
 */
require_once "config/koneksi.php";
require_once "config/auth.php";

mulai_sesi();

// Yang sudah login tidak perlu mendaftar lagi
if (sudah_login()) {
    header('Location: ' . tujuan_peran($_SESSION['pengguna']['peran']));
    exit;
}

/* =====================================================
   A. MENCARI OBJEK KONEKSI MYSQLI DARI config/koneksi.php
===================================================== */
$db = null;
foreach (['koneksi', 'conn', 'con', 'db', 'mysqli', 'link'] as $namaVar) {
    if (isset($$namaVar) && $$namaVar instanceof mysqli) {
        $db = $$namaVar;
        break;
    }
}

/* =====================================================
   B. FUNGSI BANTU
===================================================== */

// Daftar kolom sebuah tabel: huruf kecil => detail kolom
function ambil_kolom(mysqli $db, string $tabel): array
{
    $hasil = [];
    try {
        $q = $db->query("SHOW COLUMNS FROM `$tabel`");
        while ($q && ($b = $q->fetch_assoc())) {
            $hasil[strtolower($b['Field'])] = $b;
        }
    } catch (Throwable $e) {
        // tabel tidak ada -> daftar kosong
    }
    return $hasil;
}

// Memilih nama kolom pertama yang ada dari beberapa kemungkinan nama
function pilih_kolom(array $kolom, array $kandidat): ?string
{
    foreach ($kandidat as $k) {
        if (isset($kolom[$k])) {
            return $kolom[$k]['Field'];
        }
    }
    return null;
}

// Apakah nilai sudah dipakai di tabel tertentu? (username / email)
function sudah_dipakai(mysqli $db, string $tabel, string $kolom, string $nilai): bool
{
    try {
        $stmt = $db->prepare("SELECT 1 FROM `$tabel` WHERE `$kolom` = ? LIMIT 1");
        $stmt->bind_param('s', $nilai);
        $stmt->execute();
        $ada = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $ada;
    } catch (Throwable $e) {
        return false;
    }
}

// Nilai awal untuk kolom lain yang wajib diisi (NOT NULL tanpa default) tetapi tidak ada di form
function nilai_otomatis(array $info, string $nama)
{
    $tipe = strtolower($info['Type']);
    $nama = strtolower($nama);

    // Kolom status: anggota baru langsung aktif
    if ($nama === 'status') {
        if (preg_match_all("/'([^']*)'/", $tipe, $m)) {
            foreach (['aktif', 'active', '1'] as $pilihan) {
                if (in_array($pilihan, $m[1], true)) { return $pilihan; }
            }
            return $m[1][0];
        }
        return strpos($tipe, 'int') !== false ? 1 : 'aktif';
    }

    if (strpos($tipe, 'enum') === 0 && preg_match("/'([^']*)'/", $tipe, $m)) { return $m[1]; }
    if (strpos($tipe, 'datetime') === 0 || strpos($tipe, 'timestamp') === 0)  { return date('Y-m-d H:i:s'); }
    if (strpos($tipe, 'date') === 0)  { return date('Y-m-d'); }
    if (strpos($tipe, 'time') === 0)  { return date('H:i:s'); }
    if (strpos($tipe, 'year') === 0)  { return date('Y'); }
    if (preg_match('/int|decimal|float|double|bit/', $tipe)) { return 0; }
    return '';
}

// Cek apakah kolom password cukup panjang untuk menyimpan hash (minimal 60 karakter)
function kolom_muat_hash(array $infoKolom): bool
{
    $tipe = strtolower($infoKolom['Type']);
    if (strpos($tipe, 'text') !== false) {
        return true;
    }
    return preg_match('/\((\d+)\)/', $tipe, $m) && (int) $m[1] >= 60;
}

// Menampilkan teks dengan aman di HTML
function e(string $teks): string
{
    return htmlspecialchars($teks, ENT_QUOTES, 'UTF-8');
}

/* =====================================================
   C. PROSES FORM REGISTRASI
===================================================== */
$galat    = '';                     // pesan umum (gagal)
$err      = [];                     // pesan per kolom isian
$nilai    = ['nama' => '', 'username' => '', 'email' => ''];

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nilai['nama']     = trim(preg_replace('/\s+/', ' ', $_POST['nama'] ?? ''));
    $nilai['username'] = trim($_POST['username'] ?? '');
    $nilai['email']    = strtolower(trim($_POST['email'] ?? ''));
    $password          = $_POST['password'] ?? '';
    $konfirmasi        = $_POST['konfirmasi'] ?? '';

    // Kolom tersembunyi "website" hanya diisi oleh bot -> pura-pura berhasil
    if (($_POST['website'] ?? '') !== '') {
        header('Location: login.php?pesan=daftar');
        exit;
    }

    if (!$db) {
        $galat = 'Koneksi database tidak ditemukan. Pastikan config/koneksi.php membuat objek mysqli (misalnya $koneksi).';

    } elseif (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $galat = 'Sesi formulir sudah habis. Muat ulang halaman lalu coba lagi.';

    } else {

        /* ---- 1. Validasi isian ---- */
        if ($nilai['nama'] === '') {
            $err['nama'] = 'Nama lengkap wajib diisi.';
        } elseif (!preg_match('/^.{3,100}$/us', $nilai['nama'])) {
            $err['nama'] = 'Nama lengkap harus 3 sampai 100 karakter.';
        } elseif (!preg_match("/^[\p{L}\s.'-]+$/u", $nilai['nama'])) {
            $err['nama'] = 'Nama hanya boleh berisi huruf, spasi, titik, apostrof, dan tanda hubung.';
        }

        if ($nilai['username'] === '') {
            $err['username'] = 'Username wajib diisi.';
        } elseif (!preg_match('/^[A-Za-z0-9_.]{4,30}$/', $nilai['username'])) {
            $err['username'] = 'Username 4 sampai 30 karakter: huruf, angka, titik, atau garis bawah.';
        }

        if ($nilai['email'] === '') {
            $err['email'] = 'Email wajib diisi.';
        } elseif (!filter_var($nilai['email'], FILTER_VALIDATE_EMAIL) || strlen($nilai['email']) > 100) {
            $err['email'] = 'Format email belum benar.';
        }

        if ($password === '') {
            $err['password'] = 'Password wajib diisi.';
        } elseif (strlen($password) < 8) {
            $err['password'] = 'Password minimal 8 karakter.';
        } elseif (strlen($password) > 72) {
            $err['password'] = 'Password maksimal 72 karakter.';
        }

        if ($konfirmasi === '') {
            $err['konfirmasi'] = 'Konfirmasi password wajib diisi.';
        } elseif ($password !== $konfirmasi) {
            $err['konfirmasi'] = 'Konfirmasi password tidak sama.';
        }

        /* ---- 2. Cocokkan dengan struktur tabel anggota ---- */
        if (!$err) {
            $kolom = ambil_kolom($db, 'anggota');

            $kNama  = pilih_kolom($kolom, ['nama_lengkap', 'nama', 'nama_anggota']);
            $kUser  = pilih_kolom($kolom, ['username']);
            $kEmail = pilih_kolom($kolom, ['email']);
            $kPass  = pilih_kolom($kolom, ['password', 'pass', 'kata_sandi']);

            if (!$kolom) {
                $galat = 'Tabel anggota tidak ditemukan di database.';
            } elseif (!$kPass || (!$kUser && !$kEmail)) {
                $galat = 'Tabel anggota harus punya kolom password dan minimal username atau email.';
            } elseif (!kolom_muat_hash($kolom[strtolower($kPass)])) {
                $galat = 'Kolom password di tabel anggota terlalu pendek untuk menyimpan hash. Ubah menjadi VARCHAR(255).';
            }
        }

        /* ---- 3. Username dan email tidak boleh sudah dipakai ---- */
        if (!$err && !$galat) {
            // Dicek juga di tabel admin agar tidak ada akun kembar saat login
            $kolomAdmin = ambil_kolom($db, 'admin');
            $kAdminUser  = pilih_kolom($kolomAdmin, ['username']);
            $kAdminEmail = pilih_kolom($kolomAdmin, ['email']);

            if ($kUser && (sudah_dipakai($db, 'anggota', $kUser, $nilai['username'])
                || ($kAdminUser && sudah_dipakai($db, 'admin', $kAdminUser, $nilai['username'])))) {
                $err['username'] = 'Username ini sudah digunakan. Coba username lain.';
            }

            if ($kEmail && (sudah_dipakai($db, 'anggota', $kEmail, $nilai['email'])
                || ($kAdminEmail && sudah_dipakai($db, 'admin', $kAdminEmail, $nilai['email'])))) {
                $err['email'] = 'Email ini sudah terdaftar. Silakan login.';
            }
        }

        /* ---- 4. Simpan ke database ---- */
        if (!$err && !$galat) {
            $isi = [];
            if ($kNama)  { $isi[$kNama]  = $nilai['nama']; }
            if ($kUser)  { $isi[$kUser]  = $nilai['username']; }
            if ($kEmail) { $isi[$kEmail] = $nilai['email']; }
            $isi[$kPass] = password_hash($password, PASSWORD_DEFAULT);

            // Kolom lain yang wajib diisi tapi tidak ada di form (mis. status, tanggal daftar)
            foreach ($kolom as $kunci => $info) {
                if (isset($isi[$info['Field']])) { continue; }
                $otomatis = stripos($info['Extra'], 'auto_increment') !== false
                         || stripos($info['Extra'], 'generated') !== false;
                $wajib    = $info['Null'] === 'NO' && $info['Default'] === null;
                $kolomStatus = ($kunci === 'status');

                if ($otomatis) { continue; }
                if ($wajib || ($kolomStatus && $info['Default'] === null)) {
                    $isi[$info['Field']] = nilai_otomatis($info, $kunci);
                }
            }

            try {
                $daftarKolom = '`' . implode('`, `', array_keys($isi)) . '`';
                $tanda       = implode(', ', array_fill(0, count($isi), '?'));
                $nilaiSql    = array_map('strval', array_values($isi));

                $stmt = $db->prepare("INSERT INTO `anggota` ($daftarKolom) VALUES ($tanda)");
                $stmt->bind_param(str_repeat('s', count($nilaiSql)), ...$nilaiSql);
                $stmt->execute();
                $stmt->close();

                unset($_SESSION['csrf']);
                header('Location: login.php?pesan=daftar');
                exit;

            } catch (mysqli_sql_exception $ex) {
                if ($ex->getCode() === 1062) {
                    // Terdaftar bersamaan oleh orang lain (duplikat)
                    $galat = 'Username atau email sudah digunakan. Coba yang lain.';
                } else {
                    $galat = 'Pendaftaran gagal disimpan. Detail: ' . $ex->getMessage();
                }
            }
        }

        if ($err && !$galat) {
            $galat = 'Pendaftaran belum berhasil. Periksa isian yang bertanda merah.';
        }
    }
}

// Menampilkan pesan error di bawah kolom isian
function pesan_kolom(array $err, string $kunci): string
{
    return isset($err[$kunci])
        ? '<p class="galat-kolom" id="err-' . $kunci . '">' . e($err[$kunci]) . '</p>'
        : '';
}

// Atribut aksesibilitas untuk kolom yang bermasalah
function atribut_kolom(array $err, string $kunci): string
{
    return isset($err[$kunci]) ? ' aria-invalid="true" aria-describedby="err-' . $kunci . '"' : '';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Anggota | Rumah Literasi</title>
    <link rel="icon" type="image/png" href="assets/logo-emblem.png">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600;9..144,700&family=Nunito+Sans:wght@400;600;700&display=swap" rel="stylesheet">

    <style>
        /* ---------- 1. Variabel (sama dengan halaman lain) ---------- */
        :root {
            --hijau: #1f4d3a;
            --hijau-gelap: #153628;
            --hijau-muda: #e3eee7;
            --emas: #e2b45a;
            --krem: #faf7ef;
            --putih: #ffffff;
            --garis: #d9ded9;
            --teks: #26332d;
            --teks-lembut: #5b6a62;
            --merah: #a63d2f;
            --merah-muda: #fbecea;

            --font-judul: "Fraunces", Georgia, "Times New Roman", serif;
            --font-isi: "Nunito Sans", "Segoe UI", Arial, sans-serif;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: var(--font-isi);
            color: var(--teks);
            background: var(--krem);
            line-height: 1.6;
            -webkit-font-smoothing: antialiased;
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        /* Lengkung emas dekoratif, mengulang bentuk lingkaran di logo */
        body::before, body::after {
            content: "";
            position: fixed;
            border-radius: 50%;
            border: 3px solid var(--emas);
            opacity: .35;
            pointer-events: none;
        }
        body::before { width: 460px; height: 460px; left: -240px; bottom: -200px; }
        body::after  { width: 300px; height: 300px; right: -150px; top: -120px; border-width: 2px; }

        a:focus-visible, button:focus-visible, input:focus-visible {
            outline: 3px solid rgba(226, 180, 90, .6);
            outline-offset: 2px;
        }

        .halaman {
            position: relative;
            z-index: 1;
            display: flex;
            justify-content: center;
            padding: 40px 20px 56px;
        }

        /* ---------- 2. Kartu registrasi ---------- */
        .kartu {
            width: 100%;
            max-width: 640px;
            background: var(--putih);
            border-radius: 22px;
            overflow: hidden;
            box-shadow: 0 28px 60px -30px rgba(21, 54, 40, .5);
        }

        .kartu-atas {
            background: var(--hijau);
            border-bottom: 4px solid var(--emas);
            padding: 28px 24px;
            display: flex;
            justify-content: center;
        }

        .kartu-atas img { width: 250px; max-width: 100%; height: auto; display: block; }

        .kartu-isi { padding: 36px 40px 34px; }

        .kartu-isi h1 {
            font-family: var(--font-judul);
            font-size: clamp(26px, 3.4vw, 32px);
            line-height: 1.2;
            color: var(--hijau);
            margin-bottom: 8px;
        }

        .deskripsi { color: var(--teks-lembut); margin-bottom: 26px; }

        /* ---------- 3. Pesan ---------- */
        .pesan {
            padding: 12px 14px;
            border-radius: 10px;
            font-size: 15px;
            margin-bottom: 22px;
            background: var(--merah-muda);
            color: var(--merah);
            border: 1px solid #efc9c3;
        }

        /* ---------- 4. Formulir ---------- */
        .baris {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0 18px;
        }

        .bidang { margin-bottom: 18px; }

        label {
            display: block;
            font-weight: 700;
            font-size: 15px;
            margin-bottom: 6px;
        }

        .input-wrap { position: relative; }

        input[type="text"], input[type="email"], input[type="password"] {
            width: 100%;
            padding: 13px 14px;
            font: inherit;
            color: var(--teks);
            background: var(--putih);
            border: 1.5px solid var(--garis);
            border-radius: 10px;
            transition: border-color .2s, box-shadow .2s;
        }

        input:hover { border-color: #b8c2bb; }

        input:focus {
            outline: none;
            border-color: var(--hijau);
            box-shadow: 0 0 0 4px rgba(226, 180, 90, .3);
        }

        input[aria-invalid="true"] { border-color: var(--merah); background: #fffafa; }

        .input-wrap input { padding-right: 52px; }

        .lihat {
            position: absolute;
            top: 50%;
            right: 6px;
            transform: translateY(-50%);
            width: 40px;
            height: 40px;
            display: grid;
            place-items: center;
            background: none;
            border: none;
            border-radius: 8px;
            color: var(--teks-lembut);
            cursor: pointer;
        }

        .lihat:hover { color: var(--hijau); background: var(--hijau-muda); }
        .lihat svg { width: 22px; height: 22px; }

        .galat-kolom { color: var(--merah); font-size: 14px; margin-top: 6px; }

        /* Petunjuk di bawah kolom (diperbarui JavaScript saat mengetik) */
        .petunjuk { font-size: 14px; margin-top: 6px; color: var(--teks-lembut); min-height: 21px; }
        .petunjuk.ok { color: var(--hijau); font-weight: 600; }
        .petunjuk.salah { color: var(--merah); }

        /* Kolom jebakan bot: disembunyikan dari pengguna */
        .jebakan { position: absolute; left: -9999px; width: 1px; height: 1px; overflow: hidden; }

        .btn-daftar {
            width: 100%;
            margin-top: 6px;
            padding: 14px;
            font: inherit;
            font-weight: 700;
            font-size: 16px;
            color: var(--putih);
            background: var(--hijau);
            border: none;
            border-radius: 10px;
            cursor: pointer;
            transition: background .2s, transform .15s, box-shadow .2s;
        }

        .btn-daftar:hover { background: var(--hijau-gelap); box-shadow: 0 8px 18px rgba(31, 77, 58, .28); transform: translateY(-1px); }
        .btn-daftar:disabled { opacity: .7; cursor: wait; transform: none; box-shadow: none; }

        .tautan {
            margin-top: 24px;
            padding-top: 20px;
            border-top: 1px solid var(--garis);
            display: flex;
            flex-direction: column;
            gap: 10px;
            font-size: 15px;
            color: var(--teks-lembut);
        }

        .tautan a { color: var(--hijau); font-weight: 700; text-decoration: none; }
        .tautan a:hover { text-decoration: underline; text-decoration-color: var(--emas); text-underline-offset: 4px; text-decoration-thickness: 2px; }

        /* ---------- 5. Animasi ringan ---------- */
        @media (prefers-reduced-motion: no-preference) {
            .kartu { animation: masuk .6s ease both; }
            @keyframes masuk { from { opacity: 0; transform: translateY(16px); } to { opacity: 1; transform: none; } }

            .pesan { animation: getar .4s ease; }
            @keyframes getar {
                20% { transform: translateX(-6px); }
                40% { transform: translateX(5px); }
                60% { transform: translateX(-3px); }
                80% { transform: translateX(2px); }
            }
        }

        /* ---------- 6. Responsif ---------- */
        @media (max-width: 640px) {
            .halaman { padding: 0 0 40px; }
            .kartu { border-radius: 0 0 22px 22px; box-shadow: none; }
            .kartu-isi { padding: 28px 20px 28px; }
            .baris { grid-template-columns: 1fr; }
            .kartu-atas img { width: 210px; }
        }
    </style>
</head>
<body>

<!-- Ikon mata (dipakai ulang oleh dua tombol lihat password) -->
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
    <symbol id="i-buka" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></symbol>
    <symbol id="i-tutup" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.9 17.9A10.1 10.1 0 0 1 12 19c-6.4 0-10-7-10-7a17.9 17.9 0 0 1 4.1-5M9.9 5.2A9.7 9.7 0 0 1 12 5c6.4 0 10 7 10 7a17.8 17.8 0 0 1-2.2 3.2M1 1l22 22"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></symbol>
</svg>

<div class="halaman">
    <main class="kartu">

        <div class="kartu-atas">
            <a href="index.php" aria-label="Ke halaman utama Rumah Literasi">
                <img src="assets/logo-rumah-literasi.png" alt="Rumah Literasi">
            </a>
        </div>

        <div class="kartu-isi">
            <h1>Daftar Anggota</h1>
            <p class="deskripsi">Buat akun untuk mencari dan meminjam buku di perpustakaan digital.</p>

            <?php if ($galat): ?>
                <div class="pesan" role="alert"><?= e($galat) ?></div>
            <?php endif; ?>

            <form method="post" action="register.php" id="formDaftar" novalidate>
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">

                <!-- Jebakan bot, jangan dihapus -->
                <div class="jebakan" aria-hidden="true">
                    <label for="website">Jangan diisi</label>
                    <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
                </div>

                <div class="bidang">
                    <label for="nama">Nama lengkap</label>
                    <input type="text" id="nama" name="nama" value="<?= e($nilai['nama']) ?>"
                           autocomplete="name" maxlength="100" required autofocus<?= atribut_kolom($err, 'nama') ?>>
                    <?= pesan_kolom($err, 'nama') ?>
                </div>

                <div class="baris">
                    <div class="bidang">
                        <label for="username">Username</label>
                        <input type="text" id="username" name="username" value="<?= e($nilai['username']) ?>"
                               autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="30" required<?= atribut_kolom($err, 'username') ?>>
                        <?= pesan_kolom($err, 'username') ?>
                    </div>

                    <div class="bidang">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" value="<?= e($nilai['email']) ?>"
                               autocomplete="email" autocapitalize="none" spellcheck="false" maxlength="100" required<?= atribut_kolom($err, 'email') ?>>
                        <?= pesan_kolom($err, 'email') ?>
                    </div>
                </div>

                <div class="baris">
                    <div class="bidang">
                        <label for="password">Password</label>
                        <div class="input-wrap">
                            <input type="password" id="password" name="password"
                                   autocomplete="new-password" maxlength="72" required<?= atribut_kolom($err, 'password') ?>>
                            <button type="button" class="lihat" data-target="password"
                                    aria-label="Tampilkan password" aria-pressed="false">
                                <svg><use href="#i-buka"/></svg>
                            </button>
                        </div>
                        <?= pesan_kolom($err, 'password') ?>
                        <p class="petunjuk" id="petunjukPass">Minimal 8 karakter.</p>
                    </div>

                    <div class="bidang">
                        <label for="konfirmasi">Konfirmasi password</label>
                        <div class="input-wrap">
                            <input type="password" id="konfirmasi" name="konfirmasi"
                                   autocomplete="new-password" maxlength="72" required<?= atribut_kolom($err, 'konfirmasi') ?>>
                            <button type="button" class="lihat" data-target="konfirmasi"
                                    aria-label="Tampilkan konfirmasi password" aria-pressed="false">
                                <svg><use href="#i-buka"/></svg>
                            </button>
                        </div>
                        <?= pesan_kolom($err, 'konfirmasi') ?>
                        <p class="petunjuk" id="petunjukKonf" aria-live="polite"></p>
                    </div>
                </div>

                <button type="submit" class="btn-daftar" id="tombolDaftar">Daftar Sekarang</button>
            </form>

            <div class="tautan">
                <span>Sudah punya akun? <a href="login.php">Kembali ke halaman login</a></span>
                <a href="index.php">&larr; Kembali ke halaman utama</a>
            </div>
        </div>

    </main>
</div>

<script>
    var form = document.getElementById('formDaftar');
    var tombolDaftar = document.getElementById('tombolDaftar');
    var inputPass = document.getElementById('password');
    var inputKonf = document.getElementById('konfirmasi');
    var petunjukPass = document.getElementById('petunjukPass');
    var petunjukKonf = document.getElementById('petunjukKonf');

    // 1. Tampilkan / sembunyikan password (berlaku untuk kedua kolom)
    document.querySelectorAll('.lihat').forEach(function (tombol) {
        tombol.addEventListener('click', function () {
            var input = document.getElementById(tombol.dataset.target);
            var tampil = input.type === 'password';
            input.type = tampil ? 'text' : 'password';
            tombol.setAttribute('aria-pressed', tampil);
            tombol.querySelector('use').setAttribute('href', tampil ? '#i-tutup' : '#i-buka');
            tombol.setAttribute('aria-label',
                (tampil ? 'Sembunyikan ' : 'Tampilkan ') + (tombol.dataset.target === 'password' ? 'password' : 'konfirmasi password'));
        });
    });

    // 2. Petunjuk langsung saat mengetik
    function periksaPassword() {
        var panjang = inputPass.value.length;
        if (panjang === 0) {
            petunjukPass.className = 'petunjuk';
            petunjukPass.textContent = 'Minimal 8 karakter.';
        } else if (panjang < 8) {
            petunjukPass.className = 'petunjuk salah';
            petunjukPass.textContent = 'Kurang ' + (8 - panjang) + ' karakter lagi.';
        } else {
            petunjukPass.className = 'petunjuk ok';
            petunjukPass.textContent = 'Panjang password sudah cukup.';
        }
    }

    function periksaKonfirmasi() {
        if (inputKonf.value === '') {
            petunjukKonf.className = 'petunjuk';
            petunjukKonf.textContent = '';
        } else if (inputKonf.value === inputPass.value) {
            petunjukKonf.className = 'petunjuk ok';
            petunjukKonf.textContent = 'Password sama.';
        } else {
            petunjukKonf.className = 'petunjuk salah';
            petunjukKonf.textContent = 'Password belum sama.';
        }
    }

    inputPass.addEventListener('input', function () { periksaPassword(); periksaKonfirmasi(); });
    inputKonf.addEventListener('input', periksaKonfirmasi);

    // 3. Cegah klik ganda saat data dikirim
    //    (pemeriksaan lengkap tetap dilakukan server, JavaScript hanya membantu pengguna)
    form.addEventListener('submit', function (e) {
        var kosong = ['nama', 'username', 'email', 'password', 'konfirmasi'].filter(function (id) {
            return !form[id].value.trim();
        });

        if (kosong.length) {
            e.preventDefault();
            form[kosong[0]].focus();
            return;
        }

        tombolDaftar.disabled = true;
        tombolDaftar.textContent = 'Mendaftarkan...';
    });

    // 4. Pulihkan tombol jika pengguna menekan Back di browser
    window.addEventListener('pageshow', function () {
        tombolDaftar.disabled = false;
        tombolDaftar.textContent = 'Daftar Sekarang';
    });
</script>

</body>
</html>
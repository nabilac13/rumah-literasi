<?php
/**
 * login.php - Halaman login Rumah Literasi
 *
 * Alur:
 *  1. Pengguna mengisi username/email + password.
 *  2. Sistem mencari akun di tabel `admin`, lalu di tabel `anggota`.
 *  3. Password diperiksa dengan password_verify().
 *  4. Jika cocok, data disimpan di SESSION dan pengguna diarahkan sesuai perannya.
 */
require_once "config/koneksi.php";
require_once "config/auth.php";

mulai_sesi();

// Jika sudah login, tidak perlu melihat halaman login lagi
if (sudah_login()) {
    header('Location: ' . tujuan_peran($_SESSION['pengguna']['peran']));
    exit;
}

/* =====================================================
   A. MENCARI OBJEK KONEKSI MYSQLI DARI config/koneksi.php
   (mendukung nama variabel yang umum dipakai)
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

// Mencari akun berdasarkan username atau email
function cari_akun(mysqli $db, string $tabel, array $kolom, string $identitas): ?array
{
    $kolomLogin = [];
    foreach (['username', 'email'] as $k) {
        if (isset($kolom[$k])) {
            $kolomLogin[] = $kolom[$k]['Field'];
        }
    }
    if (!$kolomLogin) {
        return null;
    }

    // Nama kolom berasal dari database sendiri (bukan input pengguna), nilai tetap lewat prepared statement
    $where = implode(' OR ', array_map(function ($k) { return "`$k` = ?"; }, $kolomLogin));
    $stmt  = $db->prepare("SELECT * FROM `$tabel` WHERE $where LIMIT 1");
    $nilai = array_fill(0, count($kolomLogin), $identitas);
    $stmt->bind_param(str_repeat('s', count($nilai)), ...$nilai);
    $stmt->execute();
    $baris = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $baris ?: null;
}

// Memeriksa password. Mendukung hash modern, dan password lama (teks biasa / MD5)
// yang akan otomatis diubah menjadi password_hash() setelah login berhasil.
function cek_password(string $input, string $tersimpan, bool &$perluHashUlang): bool
{
    $perluHashUlang = false;

    if (password_get_info($tersimpan)['algo'] !== null) {
        return password_verify($input, $tersimpan);          // sudah password_hash()
    }

    if (preg_match('/^[a-f0-9]{32}$/i', $tersimpan)) {
        $cocok = hash_equals(strtolower($tersimpan), md5($input));   // MD5 lama
    } else {
        $cocok = hash_equals($tersimpan, $input);                    // teks biasa
    }

    $perluHashUlang = $cocok;
    return $cocok;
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

/* =====================================================
   C. PROSES FORM LOGIN
===================================================== */
$galat     = '';
$info      = '';
$identitas = '';

// Pesan dari halaman lain (daftar berhasil, logout, dsb.)
$pesanGet = [
    'daftar' => 'Pendaftaran berhasil. Silakan login.',
    'logout' => 'Kamu sudah keluar dari akun.',
    'login'  => 'Silakan login terlebih dahulu.',
];
if (isset($_GET['pesan'], $pesanGet[$_GET['pesan']])) {
    $info = $pesanGet[$_GET['pesan']];
}

// Token CSRF: memastikan form benar-benar dikirim dari halaman ini
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $identitas = trim($_POST['identitas'] ?? '');
    $password  = $_POST['password'] ?? '';
    $token     = $_POST['csrf'] ?? '';
    $sekarang  = time();

    if (!$db) {
        $galat = 'Koneksi database tidak ditemukan. Pastikan config/koneksi.php membuat objek mysqli (misalnya $koneksi).';

    } elseif (!hash_equals($_SESSION['csrf'], $token)) {
        $galat = 'Sesi formulir sudah habis. Muat ulang halaman lalu coba lagi.';

    } elseif (($_SESSION['kunci_sampai'] ?? 0) > $sekarang) {
        $galat = 'Terlalu banyak percobaan. Coba lagi dalam ' . ($_SESSION['kunci_sampai'] - $sekarang) . ' detik.';

    } elseif ($identitas === '' || $password === '') {
        $galat = 'Username atau email dan password wajib diisi.';

    } else {
        $berhasil  = false;
        $nonaktif  = false;

        // Cek tabel admin dulu, lalu anggota
        foreach (['admin' => 'admin', 'anggota' => 'anggota'] as $tabel => $peran) {

            $kolom = ambil_kolom($db, $tabel);
            if (!$kolom) {
                continue;
            }

            $kolomPass = pilih_kolom($kolom, ['password', 'pass', 'kata_sandi']);
            $kolomId   = null;
            foreach ($kolom as $detail) {
                if ($detail['Key'] === 'PRI') { $kolomId = $detail['Field']; break; }
            }
            if (!$kolomPass) {
                continue;
            }

            $akun = cari_akun($db, $tabel, $kolom, $identitas);
            if (!$akun) {
                continue;
            }

            $perluHashUlang = false;
            if (!cek_password($password, (string) $akun[$kolomPass], $perluHashUlang)) {
                continue;
            }

            // Akun anggota yang dinonaktifkan tidak boleh masuk
            $kolomStatus = pilih_kolom($kolom, ['status']);
            if ($peran === 'anggota' && $kolomStatus) {
                $s = strtolower(trim((string) $akun[$kolomStatus]));
                if (in_array($s, ['nonaktif', 'non-aktif', 'tidak aktif', 'blokir', 'diblokir', 'ditolak', 'pending', 'menunggu'], true)) {
                    $nonaktif = true;
                    continue;
                }
            }

            // Password lama diubah ke password_hash() agar lebih aman
            if ($perluHashUlang && $kolomId && kolom_muat_hash($kolom[strtolower($kolomPass)])) {
                $hashBaru = password_hash($password, PASSWORD_DEFAULT);
                $up = $db->prepare("UPDATE `$tabel` SET `$kolomPass` = ? WHERE `$kolomId` = ?");
                $idNilai = (string) $akun[$kolomId];
                $up->bind_param('ss', $hashBaru, $idNilai);
                $up->execute();
                $up->close();
            }

            // Simpan data login ke SESSION
            $kolomNama = pilih_kolom($kolom, ['nama_lengkap', 'nama', 'nama_admin', 'nama_anggota', 'username']);
            session_regenerate_id(true);
            $_SESSION['pengguna'] = [
                'id'    => $kolomId ? $akun[$kolomId] : null,
                'nama'  => $kolomNama ? $akun[$kolomNama] : $identitas,
                'peran' => $peran,
            ];
            unset($_SESSION['gagal'], $_SESSION['kunci_sampai']);

            header('Location: ' . tujuan_peran($peran));
            exit;
        }

        // Sampai sini berarti login gagal
        $_SESSION['gagal'] = ($_SESSION['gagal'] ?? 0) + 1;
        if ($_SESSION['gagal'] >= 5) {
            $_SESSION['kunci_sampai'] = $sekarang + 60;
            $_SESSION['gagal'] = 0;
        }

        $galat = $nonaktif
            ? 'Akun kamu belum aktif. Hubungi petugas perpustakaan.'
            : 'Username/email atau password salah.';
    }
}

// Fungsi singkat untuk menampilkan teks dengan aman di HTML
function e(string $teks): string
{
    return htmlspecialchars($teks, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | Rumah Literasi</title>
    <link rel="icon" type="image/png" href="assets/logo-emblem.png">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600;9..144,700&family=Nunito+Sans:wght@400;600;700&display=swap" rel="stylesheet">

    <style>
        /* ---------- 1. Variabel (sama dengan halaman utama) ---------- */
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
            line-height: 1.6;
            -webkit-font-smoothing: antialiased;
        }

        a:focus-visible, button:focus-visible, input:focus-visible {
            outline: 3px solid rgba(226, 180, 90, .6);
            outline-offset: 2px;
        }

        /* ---------- 2. Tata letak dua kolom ---------- */
        .halaman {
            display: grid;
            grid-template-columns: 5fr 6fr;
            min-height: 100vh;
        }

        /* Sisi kiri: hijau tua dengan logo */
        .sisi {
            position: relative;
            background: var(--hijau);
            color: var(--putih);
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: flex-start;
            padding: 56px 8%;
            overflow: hidden;
        }

        /* Lengkung emas, mengulang bentuk lingkaran di logo */
        .sisi::before {
            content: "";
            position: absolute;
            width: 520px;
            height: 520px;
            right: -220px;
            bottom: -220px;
            border-radius: 50%;
            border: 3px solid var(--emas);
            opacity: .45;
        }

        .sisi::after {
            content: "";
            position: absolute;
            width: 360px;
            height: 360px;
            right: -140px;
            bottom: -140px;
            border-radius: 50%;
            border: 1px solid rgba(255, 255, 255, .25);
        }

        .sisi img { width: min(100%, 380px); height: auto; display: block; position: relative; z-index: 1; }

        .sisi p {
            position: relative;
            z-index: 1;
            margin-top: 22px;
            max-width: 34ch;
            font-size: 18px;
            color: rgba(255, 255, 255, .88);
            padding-left: 16px;
            border-left: 3px solid var(--emas);
        }

        /* Sisi kanan: formulir */
        .sisi-form {
            background: var(--krem);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px 24px;
        }

        .kotak {
            width: 100%;
            max-width: 420px;
        }

        .kotak h1 {
            font-family: var(--font-judul);
            font-size: clamp(28px, 3.4vw, 36px);
            line-height: 1.15;
            color: var(--hijau);
            margin-bottom: 8px;
        }

        .kotak > .deskripsi { color: var(--teks-lembut); margin-bottom: 26px; }

        /* ---------- 3. Pesan ---------- */
        .pesan {
            display: flex;
            gap: 10px;
            align-items: flex-start;
            padding: 12px 14px;
            border-radius: 10px;
            font-size: 15px;
            margin-bottom: 20px;
        }

        .pesan.galat { background: var(--merah-muda); color: var(--merah); border: 1px solid #efc9c3; }
        .pesan.info  { background: var(--hijau-muda); color: var(--hijau); border: 1px solid #c3d9ca; }

        /* ---------- 4. Formulir ---------- */
        .bidang { margin-bottom: 18px; }

        label {
            display: block;
            font-weight: 700;
            font-size: 15px;
            margin-bottom: 6px;
        }

        .input-wrap { position: relative; }

        input[type="text"], input[type="password"] {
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

        #password { padding-right: 52px; }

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
        .lihat .mata-tutup { display: none; }
        .lihat[aria-pressed="true"] .mata-buka { display: none; }
        .lihat[aria-pressed="true"] .mata-tutup { display: block; }

        .btn-login {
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

        .btn-login:hover { background: var(--hijau-gelap); box-shadow: 0 8px 18px rgba(31, 77, 58, .28); transform: translateY(-1px); }
        .btn-login:disabled { opacity: .7; cursor: wait; transform: none; box-shadow: none; }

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
            .kotak { animation: masuk .6s ease both; }
            @keyframes masuk { from { opacity: 0; transform: translateY(16px); } to { opacity: 1; transform: none; } }

            .pesan.galat { animation: getar .4s ease; }
            @keyframes getar {
                20% { transform: translateX(-6px); }
                40% { transform: translateX(5px); }
                60% { transform: translateX(-3px); }
                80% { transform: translateX(2px); }
            }
        }

        /* ---------- 6. Responsif ---------- */
        @media (max-width: 860px) {
            .halaman { grid-template-columns: 1fr; }

            .sisi { padding: 28px 24px; align-items: center; }
            .sisi img { width: 210px; }
            .sisi p { display: none; }
            .sisi::before { width: 300px; height: 300px; right: -140px; bottom: -170px; }
            .sisi::after { display: none; }

            .sisi-form { padding: 32px 20px 48px; align-items: flex-start; }
        }
    </style>
</head>
<body>

<div class="halaman">

    <!-- Sisi kiri: logo -->
    <aside class="sisi">
        <img src="assets/logo-rumah-literasi.png" alt="Rumah Literasi">
        <p>Cari, pinjam, dan kembalikan buku sekolah dari mana saja.</p>
    </aside>

    <!-- Sisi kanan: formulir login -->
    <main class="sisi-form">
        <div class="kotak">
            <h1>Login Rumah Literasi</h1>
            <p class="deskripsi">Masuk untuk mengakses perpustakaan digital.</p>

            <?php if ($galat): ?>
                <div class="pesan galat" role="alert"><?= e($galat) ?></div>
            <?php elseif ($info): ?>
                <div class="pesan info" role="status"><?= e($info) ?></div>
            <?php endif; ?>

            <form method="post" action="login.php" id="formLogin" novalidate>
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">

                <div class="bidang">
                    <label for="identitas">Username atau email</label>
                    <input type="text" id="identitas" name="identitas"
                           value="<?= e($identitas) ?>"
                           autocomplete="username" autocapitalize="none" spellcheck="false"
                           required autofocus>
                </div>

                <div class="bidang">
                    <label for="password">Password</label>
                    <div class="input-wrap">
                        <input type="password" id="password" name="password"
                               autocomplete="current-password" required>
                        <button type="button" class="lihat" id="tombolLihat"
                                aria-label="Tampilkan password" aria-pressed="false" aria-controls="password">
                            <svg class="mata-buka" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="mata-tutup" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.9 17.9A10.1 10.1 0 0 1 12 19c-6.4 0-10-7-10-7a17.9 17.9 0 0 1 4.1-5M9.9 5.2A9.7 9.7 0 0 1 12 5c6.4 0 10 7 10 7a17.8 17.8 0 0 1-2.2 3.2M1 1l22 22"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn-login" id="tombolLogin">Login</button>
            </form>

            <div class="tautan">
                <span>Belum punya akun? <a href="register.php">Daftar sekarang</a></span>
                <a href="index.php">&larr; Kembali ke halaman utama</a>
            </div>
        </div>
    </main>

</div>

<script>
    var form = document.getElementById('formLogin');
    var tombolLogin = document.getElementById('tombolLogin');
    var inputPassword = document.getElementById('password');
    var tombolLihat = document.getElementById('tombolLihat');

    // 1. Tampilkan / sembunyikan password
    tombolLihat.addEventListener('click', function () {
        var tampil = inputPassword.type === 'password';
        inputPassword.type = tampil ? 'text' : 'password';
        tombolLihat.setAttribute('aria-pressed', tampil);
        tombolLihat.setAttribute('aria-label', tampil ? 'Sembunyikan password' : 'Tampilkan password');
    });

    // 2. Cegah klik ganda saat login diproses
    form.addEventListener('submit', function (e) {
        if (!form.identitas.value.trim() || !inputPassword.value) {
            e.preventDefault();
            (form.identitas.value.trim() ? inputPassword : form.identitas).focus();
            return;
        }
        tombolLogin.disabled = true;
        tombolLogin.textContent = 'Memproses...';
    });

    // 3. Pulihkan tombol jika pengguna menekan Back di browser
    window.addEventListener('pageshow', function () {
        tombolLogin.disabled = false;
        tombolLogin.textContent = 'Login';
    });
</script>

</body>
</html>
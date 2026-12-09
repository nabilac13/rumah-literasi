<?php
/**
 * config/auth.php
 * Fungsi bantu untuk sesi login dan hak akses.
 * Dipakai oleh login.php, logout.php, dan nanti oleh semua halaman dashboard.
 *
 * Contoh pemakaian di halaman yang butuh login:
 *     require_once "../config/auth.php";
 *     wajib_login('admin');      // hanya admin
 *     wajib_login('anggota');    // hanya anggota
 *     wajib_login();             // siapa saja yang sudah login
 */

// Alamat folder project di browser (sesuaikan jika nama foldernya berbeda)
define('BASE_URL', '/rumah-literasi/');

// Halaman tujuan setelah login berhasil (ubah di sini jika nama filenya berbeda)
function tujuan_peran(string $peran): string
{
    return $peran === 'admin'
        ? BASE_URL . 'admin/dashboard.php'
        : BASE_URL . 'anggota/dashboard.php';
}

// Memulai sesi dengan pengaturan cookie yang lebih aman
function mulai_sesi(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => 0,          // berakhir saat browser ditutup
            'path'     => '/',
            'httponly' => true,       // tidak bisa dibaca JavaScript
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

// Data pengguna yang sedang login (atau null jika belum login)
function pengguna_saat_ini(): ?array
{
    mulai_sesi();
    return $_SESSION['pengguna'] ?? null;
}

function sudah_login(): bool
{
    return pengguna_saat_ini() !== null;
}

// Menjaga halaman: belum login -> ke login.php, salah peran -> ke dashboard miliknya
function wajib_login(?string $peran = null): void
{
    $pengguna = pengguna_saat_ini();

    // Cegah browser menyimpan halaman terlindungi (tombol Back setelah logout)
    header('Cache-Control: no-store, no-cache, must-revalidate');

    if ($pengguna === null) {
        header('Location: ' . BASE_URL . 'login.php?pesan=login');
        exit;
    }

    if ($peran !== null && $pengguna['peran'] !== $peran) {
        header('Location: ' . tujuan_peran($pengguna['peran']));
        exit;
    }
}
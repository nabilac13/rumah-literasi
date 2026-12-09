<?php
// Halaman utama Rumah Literasi
// File koneksi dipanggil agar siap dipakai ketika fitur database ditambahkan.
require_once "config/koneksi.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rumah Literasi | Perpustakaan Digital Sekolah</title>
    <meta name="description" content="Rumah Literasi adalah aplikasi perpustakaan digital sekolah untuk mencari, meminjam, dan mengembalikan buku.">
    <link rel="icon" type="image/png" href="assets/logo-emblem.png">

    <!-- Font: Fraunces untuk judul, Nunito Sans untuk isi. Jika offline, otomatis pakai Georgia / Segoe UI. -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600;9..144,700&family=Nunito+Sans:wght@400;600;700&display=swap" rel="stylesheet">

    <style>
        /* =========================================
           1. VARIABEL WARNA & FONT
           Ubah warna cukup di sini.
        ========================================= */
        :root {
            --hijau: #1f4d3a;          /* hijau tua utama */
            --hijau-gelap: #153628;
            --hijau-muda: #e3eee7;     /* hijau sangat muda untuk latar ikon */
            --putih: #ffffff;
            --abu: #f3f5f4;            /* abu-abu muda */
            --abu-garis: #dfe4e1;
            --teks: #26332d;
            --teks-lembut: #5b6a62;

            --font-judul: "Fraunces", Georgia, "Times New Roman", serif;
            --font-isi: "Nunito Sans", "Segoe UI", Arial, sans-serif;
        }

        /* =========================================
           2. PENGATURAN DASAR
        ========================================= */
        * { margin: 0; padding: 0; box-sizing: border-box; }

        html { scroll-behavior: smooth; }

        body {
            font-family: var(--font-isi);
            background: var(--putih);
            color: var(--teks);
            line-height: 1.7;
            -webkit-font-smoothing: antialiased;
        }

        a:focus-visible, button:focus-visible {
            outline: 3px solid #7fb89b;
            outline-offset: 3px;
        }

        .wadah {
            width: min(1120px, 100% - 40px);
            margin-inline: auto;
        }

        /* =========================================
           3. NAVBAR
        ========================================= */
        header {
            background: var(--hijau);
            color: var(--putih);
            position: sticky;
            top: 0;
            z-index: 50;
            transition: box-shadow .25s;
        }

        header.bergulir { box-shadow: 0 6px 20px rgba(0, 0, 0, .18); }

        .navbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            min-height: 72px;
            gap: 20px;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            color: var(--putih);
            text-decoration: none;
        }

        .brand img { height: 46px; width: auto; display: block; }

        .brand span {
            font-family: var(--font-judul);
            font-weight: 700;
            font-size: 22px;
        }

        nav ul {
            list-style: none;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        nav a {
            display: block;
            color: var(--putih);
            text-decoration: none;
            font-weight: 600;
            padding: 8px 16px;
            border-radius: 8px;
            transition: background .2s;
        }

        nav a:hover { background: rgba(255, 255, 255, .14); }

        nav a.aktif { background: rgba(255, 255, 255, .18); }

        /* Daftar Anggota dibuat putih agar menonjol */
        nav a.tombol-daftar {
            background: var(--putih);
            color: var(--hijau);
            margin-left: 8px;
        }

        nav a.tombol-daftar:hover { background: var(--abu); }

        .menu-toggle {
            display: none;
            align-items: center;
            justify-content: center;
            width: 44px;
            height: 44px;
            background: none;
            color: var(--putih);
            border: 1px solid rgba(255, 255, 255, .45);
            border-radius: 8px;
            cursor: pointer;
        }

        .menu-toggle svg { width: 22px; height: 22px; }

        /* =========================================
           4. HERO
        ========================================= */
        .hero {
            background: var(--abu);
            padding: 84px 0 96px;
            overflow: hidden;
        }

        .hero-grid {
            display: grid;
            grid-template-columns: 1.05fr .95fr;
            gap: 56px;
            align-items: center;
        }

        .hero h1 {
            font-family: var(--font-judul);
            font-size: clamp(34px, 5vw, 54px);
            line-height: 1.12;
            color: var(--hijau);
            margin-bottom: 20px;
        }

        .hero p {
            font-size: 18px;
            color: var(--teks-lembut);
            max-width: 52ch;
        }

        .aksi {
            display: flex;
            flex-wrap: wrap;
            gap: 14px;
            margin-top: 32px;
        }

        .btn {
            display: inline-block;
            padding: 14px 28px;
            border-radius: 10px;
            font-weight: 700;
            text-decoration: none;
            border: 2px solid transparent;
            transition: transform .2s, background .2s, box-shadow .2s;
        }

        .btn:hover { transform: translateY(-2px); }

        .btn-utama { background: var(--hijau); color: var(--putih); }
        .btn-utama:hover { background: var(--hijau-gelap); box-shadow: 0 8px 18px rgba(31, 77, 58, .28); }

        .btn-garis { border-color: var(--hijau); color: var(--hijau); }
        .btn-garis:hover { background: var(--putih); }

        /* --- Contoh tampilan aplikasi (ilustrasi hero) --- */
        .peragaan {
            position: relative;
            padding: 0 0 28px 28px;
        }

        .peragaan::before {
            content: "";
            position: absolute;
            inset: 28px 0 0 56px;
            background: var(--hijau);
            border-radius: 28px;
        }

        .app {
            position: relative;
            background: var(--putih);
            border-radius: 20px;
            padding: 22px;
            box-shadow: 0 24px 50px -22px rgba(21, 54, 40, .45);
        }

        .app-judul {
            font-family: var(--font-judul);
            font-weight: 700;
            color: var(--hijau);
            font-size: 18px;
            margin-bottom: 14px;
        }

        .app-cari {
            display: flex;
            align-items: center;
            gap: 10px;
            background: var(--abu);
            border-radius: 10px;
            padding: 11px 14px;
            color: var(--teks-lembut);
            font-size: 15px;
            margin-bottom: 14px;
        }

        .app-cari svg { width: 18px; height: 18px; flex-shrink: 0; }

        .app-buku {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 12px 0;
            border-top: 1px solid var(--abu-garis);
        }

        .sampul {
            width: 36px;
            height: 48px;
            border-radius: 4px 6px 6px 4px;
            flex-shrink: 0;
            box-shadow: inset 4px 0 0 rgba(0, 0, 0, .18);
        }

        .app-buku div { flex: 1; min-width: 0; line-height: 1.35; }
        .app-buku strong { display: block; font-size: 15px; color: var(--teks); }
        .app-buku small { color: var(--teks-lembut); font-size: 13px; }

        .status {
            font-size: 12px;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 99px;
            white-space: nowrap;
        }

        .status.ada { background: var(--hijau-muda); color: var(--hijau); }
        .status.pinjam { background: #eceeed; color: #6a7570; }

        /* =========================================
           5. FITUR UTAMA
        ========================================= */
        .judul-bagian { max-width: 620px; margin-bottom: 44px; }

        .judul-bagian h2 {
            font-family: var(--font-judul);
            font-size: clamp(26px, 3.4vw, 36px);
            line-height: 1.2;
            color: var(--hijau);
            margin-bottom: 10px;
        }

        .judul-bagian p { color: var(--teks-lembut); }

        .fitur { padding: 88px 0; }

        .fitur-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 22px;
        }

        .kartu {
            background: var(--putih);
            border: 1px solid var(--abu-garis);
            border-radius: 16px;
            padding: 28px 24px;
            transition: transform .25s, box-shadow .25s, border-color .25s;
        }

        .kartu:hover {
            transform: translateY(-5px);
            border-color: #b9cfc2;
            box-shadow: 0 16px 30px -18px rgba(31, 77, 58, .45);
        }

        .ikon {
            width: 52px;
            height: 52px;
            display: grid;
            place-items: center;
            border-radius: 14px;
            background: var(--hijau-muda);
            color: var(--hijau);
            margin-bottom: 18px;
        }

        .ikon svg { width: 26px; height: 26px; }

        .kartu h3 {
            font-family: var(--font-judul);
            font-size: 19px;
            color: var(--hijau);
            margin-bottom: 8px;
        }

        .kartu p { font-size: 15.5px; color: var(--teks-lembut); line-height: 1.65; }

        /* =========================================
           6. TENTANG
        ========================================= */
        .tentang { background: var(--abu); padding: 88px 0; }

        .tentang-grid {
            display: grid;
            grid-template-columns: 1.1fr .9fr;
            gap: 56px;
            align-items: center;
        }

        .tentang h2 {
            font-family: var(--font-judul);
            font-size: clamp(26px, 3.4vw, 36px);
            line-height: 1.2;
            color: var(--hijau);
            margin-bottom: 16px;
        }

        .tentang p { color: var(--teks-lembut); max-width: 58ch; }
        .tentang p + p { margin-top: 14px; }

        .panel-logo {
            background: var(--hijau);
            border-radius: 24px;
            padding: 44px 32px;
            display: grid;
            place-items: center;
        }

        .panel-logo img { width: min(100%, 360px); height: auto; display: block; }

        /* =========================================
           7. FOOTER
        ========================================= */
        footer {
            background: var(--hijau);
            color: var(--putih);
            padding: 34px 0;
        }

        .footer-isi {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
        }

        .footer-isi .brand img { height: 38px; }
        .footer-isi .brand span { font-size: 19px; }
        .footer-isi p { font-size: 14px; opacity: .85; }

        /* =========================================
           8. ANIMASI RINGAN
           Hanya aktif bila pengguna tidak mematikan animasi di perangkatnya.
        ========================================= */
        @media (prefers-reduced-motion: no-preference) {

            /* Contoh tampilan aplikasi melayang pelan */
            .app { animation: melayang 6s ease-in-out infinite; }

            @keyframes melayang {
                0%, 100% { transform: translateY(0); }
                50%      { transform: translateY(-8px); }
            }

            /* Elemen muncul halus saat digulir ke layar (class "js" dipasang oleh JavaScript) */
            .js .muncul {
                opacity: 0;
                transform: translateY(18px);
                transition: opacity .6s ease, transform .6s ease;
                transition-delay: var(--tunda, 0s);
            }

            .js .muncul.terlihat {
                opacity: 1;
                transform: none;
            }
        }

        /* =========================================
           9. RESPONSIF
        ========================================= */
        @media (max-width: 1000px) {
            .fitur-grid { grid-template-columns: repeat(2, 1fr); }
        }

        @media (max-width: 860px) {
            .hero { padding: 48px 0 64px; }
            .hero-grid, .tentang-grid { grid-template-columns: 1fr; gap: 44px; }
            .fitur, .tentang { padding: 60px 0; }

            .menu-toggle { display: inline-flex; }
            .navbar { flex-wrap: wrap; padding: 10px 0; }
            nav { width: 100%; order: 3; }

            nav ul {
                display: none;
                flex-direction: column;
                align-items: stretch;
                gap: 4px;
                padding: 8px 0 14px;
            }

            nav ul.buka { display: flex; }
            nav a.tombol-daftar { margin: 6px 0 0; text-align: center; }
        }

        @media (max-width: 560px) {
            .fitur-grid { grid-template-columns: 1fr; }
            .brand img { height: 40px; }
            .brand span { font-size: 19px; }
            .btn { width: 100%; text-align: center; }
            .peragaan { padding-left: 14px; }
            .peragaan::before { left: 28px; }
        }
    </style>
</head>
<body>

    <!-- ================= NAVBAR ================= -->
    <header id="navbar">
        <div class="wadah navbar">
            <a href="index.php" class="brand" aria-label="Rumah Literasi, ke beranda">
                <img src="assets/logo-emblem.png" alt="">
                <span>Rumah Literasi</span>
            </a>

            <button class="menu-toggle" id="menuToggle" aria-label="Buka menu" aria-expanded="false" aria-controls="menuUtama">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
            </button>

            <nav aria-label="Menu utama">
                <ul id="menuUtama">
                    <li><a href="index.php" class="aktif">Beranda</a></li>
                    <li><a href="login.php">Login</a></li>
                    <li><a href="register.php" class="tombol-daftar">Daftar Anggota</a></li>
                </ul>
            </nav>
        </div>
    </header>

    <main>

        <!-- ================= HERO ================= -->
        <section class="hero">
            <div class="wadah hero-grid">
                <div class="muncul">
                    <h1>Selamat Datang di Rumah Literasi</h1>
                    <p>
                        Rumah Literasi merupakan aplikasi perpustakaan sekolah digital
                        untuk memudahkan pencarian, peminjaman, dan pengembalian buku.
                    </p>
                    <div class="aksi">
                        <a href="login.php" class="btn btn-utama">Mulai Sekarang</a>
                        <a href="#fitur" class="btn btn-garis">Lihat Fitur</a>
                    </div>
                </div>

                <!-- Contoh tampilan aplikasi (hanya ilustrasi, bukan data asli) -->
                <div class="peragaan muncul" style="--tunda:.15s" aria-hidden="true">
                    <div class="app">
                        <div class="app-judul">Katalog Buku</div>

                        <div class="app-cari">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                            Cari judul, penulis, atau kategori
                        </div>

                        <div class="app-buku">
                            <span class="sampul" style="background:#1f4d3a"></span>
                            <div><strong>Laskar Pelangi</strong><small>Andrea Hirata</small></div>
                            <span class="status ada">Tersedia</span>
                        </div>
                        <div class="app-buku">
                            <span class="sampul" style="background:#6f9a84"></span>
                            <div><strong>Biologi Kelas XI</strong><small>Buku Pelajaran</small></div>
                            <span class="status ada">Tersedia</span>
                        </div>
                        <div class="app-buku">
                            <span class="sampul" style="background:#8a948f"></span>
                            <div><strong>Bumi Manusia</strong><small>Pramoedya Ananta Toer</small></div>
                            <span class="status pinjam">Dipinjam</span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- ================= FITUR UTAMA ================= -->
        <section class="fitur" id="fitur">
            <div class="wadah">
                <div class="judul-bagian muncul">
                    <h2>Semua kebutuhan perpustakaan, dalam satu tempat</h2>
                    <p>Dari mencari buku sampai mengembalikannya, semua bisa dilakukan lewat Rumah Literasi.</p>
                </div>

                <div class="fitur-grid">

                    <article class="kartu muncul">
                        <div class="ikon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                        </div>
                        <h3>Pencarian Buku</h3>
                        <p>Temukan buku berdasarkan judul, penulis, atau kategori tanpa menyusuri rak satu per satu.</p>
                    </article>

                    <article class="kartu muncul" style="--tunda:.1s">
                        <div class="ikon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5a2 2 0 0 1 2-2h12v15H6a2 2 0 0 0-2 2z"/><path d="M4 20a2 2 0 0 0 2 2h12v-4"/><path d="M12 7v6m-3-3 3 3 3-3"/></svg>
                        </div>
                        <h3>Peminjaman Buku</h3>
                        <p>Ajukan peminjaman dari akunmu dan lihat daftar buku yang sedang kamu pinjam.</p>
                    </article>

                    <article class="kartu muncul" style="--tunda:.2s">
                        <div class="ikon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 14 4 9l5-5"/><path d="M4 9h10a6 6 0 0 1 0 12h-3"/></svg>
                        </div>
                        <h3>Pengembalian Buku</h3>
                        <p>Catat pengembalian dengan mudah dan pantau tanggal batas agar tidak terlambat.</p>
                    </article>

                    <article class="kartu muncul" style="--tunda:.3s">
                        <div class="ikon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4v16"/><path d="M9 4v16"/><path d="m14 5.5 4.2-1 3 14.5-4.2 1z"/></svg>
                        </div>
                        <h3>Informasi Koleksi Buku</h3>
                        <p>Lihat detail buku dan status ketersediaannya sebelum datang ke perpustakaan.</p>
                    </article>

                </div>
            </div>
        </section>

        <!-- ================= TENTANG ================= -->
        <section class="tentang" id="tentang">
            <div class="wadah tentang-grid">
                <div class="muncul">
                    <h2>Tentang Rumah Literasi</h2>
                    <p>
                        Rumah Literasi adalah platform perpustakaan digital sekolah yang
                        membantu siswa mengakses informasi buku dengan lebih mudah.
                    </p>
                    <p>
                        Dengan sistem ini, siswa dapat mencari, meminjam, dan mengembalikan
                        buku dari laptop maupun HP, sehingga kegiatan membaca di sekolah
                        menjadi lebih teratur dan menyenangkan.
                    </p>
                </div>

                <div class="panel-logo muncul" style="--tunda:.15s">
                    <img src="assets/logo-rumah-literasi.png" alt="Logo Rumah Literasi">
                </div>
            </div>
        </section>

    </main>

    <!-- ================= FOOTER ================= -->
    <footer>
        <div class="wadah footer-isi">
            <a href="index.php" class="brand" aria-label="Rumah Literasi">
                <img src="assets/logo-emblem.png" alt="">
                <span>Rumah Literasi</span>
            </a>
            <p>&copy; 2026 Rumah Literasi</p>
        </div>
    </footer>

    <script>
        // Tandai bahwa JavaScript aktif (agar animasi "muncul" tidak menyembunyikan konten jika JS mati)
        document.documentElement.classList.add('js');

        // 1. Menu hamburger untuk layar kecil
        var tombolMenu = document.getElementById('menuToggle');
        var menu = document.getElementById('menuUtama');

        tombolMenu.addEventListener('click', function () {
            var terbuka = menu.classList.toggle('buka');
            tombolMenu.setAttribute('aria-expanded', terbuka);
            tombolMenu.setAttribute('aria-label', terbuka ? 'Tutup menu' : 'Buka menu');
        });

        // 2. Bayangan navbar muncul saat halaman digulir
        var navbar = document.getElementById('navbar');
        window.addEventListener('scroll', function () {
            navbar.classList.toggle('bergulir', window.scrollY > 10);
        }, { passive: true });

        // 3. Elemen muncul halus saat terlihat di layar
        var elemen = document.querySelectorAll('.muncul');

        if ('IntersectionObserver' in window) {
            var pengamat = new IntersectionObserver(function (daftar) {
                daftar.forEach(function (item) {
                    if (item.isIntersecting) {
                        item.target.classList.add('terlihat');
                        pengamat.unobserve(item.target);
                    }
                });
            }, { threshold: 0.15 });

            elemen.forEach(function (el) { pengamat.observe(el); });
        } else {
            elemen.forEach(function (el) { el.classList.add('terlihat'); });
        }
    </script>

</body>
</html>
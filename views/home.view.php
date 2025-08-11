<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Web Perantara - Agregator Konten Multimedia Premium</title>
    <meta name="description" content="Web Perantara adalah aplikasi aggregator konten multimedia premium dengan UI/UX terbaik">
    <link rel="stylesheet" href="style.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🌐</text></svg>">
</head>
<body>
    <div class="app-container">
        <header class="app-header">
            <div class="logo">
                <h1>Web Perantara</h1>
                <span class="tagline">Agregator Konten Premium</span>
            </div>
            <nav class="main-nav">
                <ul>
                    <li><a href="#" class="active" data-category="all">Semua</a></li>
                    <li><a href="#" data-category="Video">Video</a></li>
                    <li><a href="#" data-category="Komik/Buku">Komik/Buku</a></li>
                    <li><a href="#" data-category="Galeri">Galeri</a></li>
                    <li><a href="#" data-category="Streaming">Streaming</a></li>
                </ul>
            </nav>
            <div class="search-container">
                <input type="text" id="search-input" placeholder="Cari konten...">
                <button id="search-button">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="11" cy="11" r="8"></circle>
                        <path d="m21 21-4.35-4.35"></path>
                    </svg>
                </button>
            </div>
        </header>

        <main class="app-main">
            <section class="add-site-section">
                <h2>Tambah Situs Baru</h2>
                <?php if (!empty($message)): ?>
                    <div class="message <?php echo strpos($message, 'Error') !== false || strpos($message, 'tidak valid') !== false ? 'error' : 'success'; ?>">
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>
                <form method="post" action="" class="add-site-form">
                    <div class="form-group">
                        <label for="url">URL/Domain Situs</label>
                        <input type="text" id="url" name="url" value="<?php echo htmlspecialchars($url); ?>" placeholder="https://contoh.com" required>
                    </div>
                    <div class="form-group">
                        <label for="category">Kategori</label>
                        <select id="category" name="category" required>
                            <option value="">Pilih Kategori</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo ($category === $cat) ? 'selected' : ''; ?>><?php echo htmlspecialchars($cat); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" name="add_site" class="btn-primary">Tambah Situs</button>
                </form>
            </section>

            <section class="sites-management">
                <h2>Situs Aktif</h2>
                <?php if (empty($active_sites)): ?>
                    <div class="no-sites">
                        <svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="10"></circle>
                            <line x1="12" y1="8" x2="12" y2="12"></line>
                            <line x1="12" y1="16" x2="12.01" y2="16"></line>
                        </svg>
                        <p>Belum ada situs aktif. Tambahkan situs untuk mulai mengagregasi konten.</p>
                    </div>
                <?php else: ?>
                    <div class="sites-grid">
                        <?php foreach ($active_sites as $site): ?>
                            <div class="site-card">
                                <div class="site-info">
                                    <h3><?php echo htmlspecialchars($site['name']); ?></h3>
                                    <p><?php echo htmlspecialchars($site['url']); ?></p>
                                    <span class="category-badge"><?php echo htmlspecialchars($site['category']); ?></span>
                                </div>
                                <form method="post" action="">
                                    <input type="hidden" name="site_id" value="<?php echo $site['id']; ?>">
                                    <input type="hidden" name="is_active" value="<?php echo $site['is_active']; ?>">
                                    <button type="submit" name="toggle_site" class="btn-stop">Berhenti</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($inactive_sites)): ?>
                    <h2 class="mt-5">Situs Nonaktif</h2>
                    <div class="sites-grid">
                        <?php foreach ($inactive_sites as $site): ?>
                            <div class="site-card inactive">
                                <div class="site-info">
                                    <h3><?php echo htmlspecialchars($site['name']); ?></h3>
                                    <p><?php echo htmlspecialchars($site['url']); ?></p>
                                    <span class="category-badge"><?php echo htmlspecialchars($site['category']); ?></span>
                                </div>
                                <form method="post" action="">
                                    <input type="hidden" name="site_id" value="<?php echo $site['id']; ?>">
                                    <input type="hidden" name="is_active" value="<?php echo $site['is_active']; ?>">
                                    <button type="submit" name="toggle_site" class="btn-activate">Aktifkan</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <section class="content-section">
                <div class="content-header">
                    <h2>Konten Teragregasi</h2>
                    <div class="view-options">
                        <button class="view-btn active" data-view="grid" title="Tampilan Grid">
                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="3" width="7" height="7"></rect>
                                <rect x="14" y="3" width="7" height="7"></rect>
                                <rect x="14" y="14" width="7" height="7"></rect>
                                <rect x="3" y="14" width="7" height="7"></rect>
                            </svg>
                        </button>
                        <button class="view-btn" data-view="list" title="Tampilan Daftar">
                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <line x1="8" y1="6" x2="21" y2="6"></line>
                                <line x1="8" y1="12" x2="21" y2="12"></line>
                                <line x1="8" y1="18" x2="21" y2="18"></line>
                                <line x1="3" y1="6" x2="3.01" y2="6"></line>
                                <line x1="3" y1="12" x2="3.01" y2="12"></line>
                                <line x1="3" y1="18" x2="3.01" y2="18"></line>
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="content-filters">
                    <div class="filter-group">
                        <label for="sort-by">Urutkan:</label>
                        <select id="sort-by">
                            <option value="newest">Terbaru</option>
                            <option value="popular">Populer</option>
                            <option value="random">Acak</option>
                        </select>
                    </div>
                </div>

                <div id="content-container" class="content-grid">
                    <div class="loading">
                        <div class="spinner"></div>
                        <p>Memuat konten...</p>
                    </div>
                </div>

                <div class="load-more-container">
                    <button id="load-more" class="btn-secondary">Muat Lebih Banyak</button>
                </div>
            </section>
        </main>

        <footer class="app-footer">
            <div class="footer-content">
                <p>&copy; <?php echo date('Y'); ?> Web Perantara. Hak Cipta Dilindungi.</p>
                <div class="footer-links">
                    <a href="#">Tentang</a>
                    <a href="#">API</a>
                    <a href="#">Bantuan</a>
                    <a href="#">Kebijakan Privasi</a>
                </div>
            </div>
            <div class="footer-social">
                <a href="#" title="Facebook">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"></path>
                    </svg>
                </a>
                <a href="#" title="Twitter">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M23 3a10.9 10.9 0 0 1-3.14 1.53 4.48 4.48 0 0 0-7.86 3v1A10.66 10.66 0 0 1 3 4s-4 9 5 13a11.64 11.64 0 0 1-7 2c9 5 20 0 20-11.5a4.5 4.5 0 0 0-.08-.83A7.72 7.72 0 0 0 23 3z"></path>
                    </svg>
                </a>
                <a href="#" title="Instagram">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="currentColor">
                        <rect x="2" y="2" width="20" height="20" rx="5" ry="5"></rect>
                        <path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"></path>
                        <line x1="17.5" y1="6.5" x2="17.51" y2="6.5"></line>
                    </svg>
                </a>
            </div>
        </footer>
    </div>

    <script src="script.js"></script>
</body>
</html>

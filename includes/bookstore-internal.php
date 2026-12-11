<?php
/**
 * Internal Bookstore, Warehouse Inventory, 5-Digit Delivery Verification,
 * and Mattermost `bookseller` Bot Integration for Learn Max.
 * Completely replaces external books.ghazalify.com dependency.
 */

require_once __DIR__ . '/bookstore-prices.php';
if (!function_exists('bookstore_format_toman') && is_file(__DIR__ . '/bookstore.php')) {
    require_once __DIR__ . '/bookstore.php';
}

function bs_hmac_secret(): string
{
    return hash('sha256', 'ghazal-bookstore-mm-v1|6b0d860c641eb671faa43ce0');
}

function bs_sign_action(string $action, string $payload = ''): string
{
    return hash_hmac('sha256', $action . '|' . $payload, bs_hmac_secret());
}

function bs_verify_action(string $action, string $payload, string $sig): bool
{
    if ($sig === '') return false;
    return hash_equals(bs_sign_action($action, $payload), $sig);
}

function bs_initial_warehouse_stock(): array
{
    // Exact 33 titles / 149 copies counted in Learn Max warehouse
    return [
        "Let's Go 4" => ['stock' => 3, 'category' => 'course'],
        "Let's Go 3" => ['stock' => 6, 'category' => 'course'],
        "Let's Go 2" => ['stock' => 16, 'category' => 'course'],
        "Let's Go 1" => ['stock' => 10, 'category' => 'course'],
        'Wider World 2' => ['stock' => 4, 'category' => 'course'],
        'Reading / Writing 2' => ['stock' => 2, 'category' => 'course'],
        'Reading / Writing 4' => ['stock' => 1, 'category' => 'course'],
        'Jingle Bells' => ['stock' => 3, 'category' => 'story'],
        'A Day with a Baby' => ['stock' => 6, 'category' => 'story'],
        'My Family' => ['stock' => 1, 'category' => 'story'],
        "How's the Weather" => ['stock' => 8, 'category' => 'story'],
        'Little Helpers' => ['stock' => 11, 'category' => 'story'],
        'In the Ocean' => ['stock' => 3, 'category' => 'story'],
        'Where Is It' => ['stock' => 8, 'category' => 'story'],
        'Numbers Numbers' => ['stock' => 9, 'category' => 'story'],
        'Wonderful Wild Animals' => ['stock' => 3, 'category' => 'story'],
        'On Safari' => ['stock' => 12, 'category' => 'story'],
        'Tough Task' => ['stock' => 4, 'category' => 'story'],
        'City Girl' => ['stock' => 1, 'category' => 'story'],
        'Picture Dictionary' => ['stock' => 3, 'category' => 'story'],
        'Teen to Teen 2' => ['stock' => 6, 'category' => 'course'],
        'Connectivity 4' => ['stock' => 2, 'category' => 'course'],
        'Talk Time 1' => ['stock' => 1, 'category' => 'course'],
        'Connectivity 5' => ['stock' => 3, 'category' => 'course'],
        'Ready for First' => ['stock' => 3, 'category' => 'course'],
        'Backpack 1' => ['stock' => 7, 'category' => 'course'],
        'Summit 1A' => ['stock' => 2, 'category' => 'course'],
        'Summit 1B' => ['stock' => 2, 'category' => 'course'],
        'Summit 2A' => ['stock' => 2, 'category' => 'course'],
        'Summit 2B' => ['stock' => 4, 'category' => 'course'],
        'Top Notch 1A' => ['stock' => 1, 'category' => 'course'],
        'Top Notch 2A' => ['stock' => 1, 'category' => 'course'],
        'Top Notch 3A' => ['stock' => 1, 'category' => 'course'],
    ];
}

function bs_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS bs_books (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(180) NOT NULL,
            category VARCHAR(32) NOT NULL DEFAULT 'course',
            stock INT NOT NULL DEFAULT 0,
            buy_price INT NOT NULL DEFAULT 0,
            sell_price INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_bs_title (title),
            KEY idx_bs_active (is_active, stock)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS bs_orders (
            id INT AUTO_INCREMENT PRIMARY KEY,
            tracking_code VARCHAR(32) NOT NULL,
            pickup_code VARCHAR(8) NOT NULL,
            source ENUM('online','walkin') NOT NULL DEFAULT 'online',
            user_id INT NULL DEFAULT NULL,
            student_code VARCHAR(64) NOT NULL DEFAULT '',
            student_name VARCHAR(150) NOT NULL DEFAULT '',
            student_phone VARCHAR(40) NOT NULL DEFAULT '',
            package_code VARCHAR(80) NOT NULL DEFAULT '',
            items_json MEDIUMTEXT NOT NULL,
            delivery_type ENUM('pickup','post') NOT NULL DEFAULT 'pickup',
            address TEXT NULL,
            postal_code VARCHAR(20) NOT NULL DEFAULT '',
            sell_total INT NOT NULL DEFAULT 0,
            buy_total INT NOT NULL DEFAULT 0,
            postage_fee INT NOT NULL DEFAULT 0,
            grand_total INT NOT NULL DEFAULT 0,
            status ENUM('ready_pickup','awaiting_stock','ordered_supplier','delivered','returned') NOT NULL DEFAULT 'ready_pickup',
            delivered_at DATETIME NULL DEFAULT NULL,
            delivered_by VARCHAR(100) NULL DEFAULT NULL,
            returned_at DATETIME NULL DEFAULT NULL,
            returned_by VARCHAR(100) NULL DEFAULT NULL,
            zibal_track_id BIGINT NULL DEFAULT NULL,
            zibal_ref_number VARCHAR(64) NULL DEFAULT NULL,
            note VARCHAR(255) NULL DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_bs_tracking (tracking_code),
            KEY idx_bs_pickup (pickup_code),
            KEY idx_bs_student (student_code),
            KEY idx_bs_status (status, created_at),
            KEY idx_bs_zibal (zibal_track_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS bs_stock_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            book_id INT NOT NULL,
            book_title VARCHAR(180) NOT NULL,
            delta INT NOT NULL,
            stock_after INT NOT NULL,
            reason VARCHAR(120) NOT NULL DEFAULT '',
            order_id INT NULL DEFAULT NULL,
            actor VARCHAR(100) NOT NULL DEFAULT '',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_bsl_book (book_id),
            KEY idx_bsl_order (order_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS bs_settings (
            k VARCHAR(64) NOT NULL PRIMARY KEY,
            v TEXT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS bs_packages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            package_code VARCHAR(80) NOT NULL,
            book_title VARCHAR(180) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            UNIQUE KEY uq_bsp_pkg_book (package_code, book_title),
            KEY idx_bsp_pkg (package_code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    bs_seed_initial_books($pdo);
    bs_seed_packages($pdo);
}

function bs_get_setting(PDO $pdo, string $key, string $default = ''): string
{
    try {
        $st = $pdo->prepare('SELECT v FROM bs_settings WHERE k = ? LIMIT 1');
        $st->execute([$key]);
        $val = $st->fetchColumn();
        return ($val !== false && $val !== null) ? (string)$val : $default;
    } catch (Throwable $e) {
        return $default;
    }
}

function bs_set_setting(PDO $pdo, string $key, string $val): void
{
    try {
        $pdo->prepare('INSERT INTO bs_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')
            ->execute([$key, $val]);
    } catch (Throwable $e) {}
}

function bs_seed_initial_books(PDO $pdo): void
{
    try {
        $cnt = (int)$pdo->query('SELECT COUNT(*) FROM bs_books')->fetchColumn();
        if ($cnt === 0) {
            $packages = require __DIR__ . '/bookstore-packages.php';
            $allTitles = [];
            if (is_array($packages)) {
                foreach ($packages as $pkg => $books) {
                    if (is_array($books)) {
                        foreach ($books as $b) {
                            $t = trim((string)$b);
                            if ($t !== '') $allTitles[$t] = true;
                        }
                    }
                }
            }
            $warehouse = bs_initial_warehouse_stock();
            foreach ($warehouse as $t => $meta) {
                $allTitles[$t] = true;
            }

            $ins = $pdo->prepare('
                INSERT IGNORE INTO bs_books (title, category, stock, buy_price, sell_price, is_active)
                VALUES (?, ?, ?, ?, ?, 1)
            ');
            foreach (array_keys($allTitles) as $title) {
                $stock = isset($warehouse[$title]) ? (int)$warehouse[$title]['stock'] : 0;
                $kind = function_exists('bookstore_book_kind') ? bookstore_book_kind($title) : 'course';
                $cat = isset($warehouse[$title]) ? (string)$warehouse[$title]['category'] : ($kind === 'story' ? 'story' : ($kind === 'fixed' ? 'pamphlet' : 'course'));
                $pr = function_exists('bookstore_price_row') ? bookstore_price_row($title) : [];
                $buy = (int)($pr['inja_price'] ?? 0);
                $sell = (int)($pr['sell_price'] ?? 0);
                if ($sell <= 0 && function_exists('bookstore_formula_sell_price')) {
                    $sp = bookstore_formula_sell_price($title, $buy);
                    if ($sp !== null && $sp > 0) $sell = (int)$sp;
                }
                if ($buy <= 0 && $sell > 0) {
                    $buy = ($cat === 'story') ? (int)round($sell / 3) : (int)round($sell / 1.35);
                }
                $ins->execute([$title, $cat, $stock, $buy, $sell]);
            }
            bs_set_setting($pdo, 'seeded_at', date('Y-m-d H:i:s'));
            bs_set_setting($pdo, 'prices_backfilled_v1', '1');
            return;
        }

        // One-time backfill of buy/sell prices from bookstore_price_row() for any zero-priced seeded rows
        if (bs_get_setting($pdo, 'prices_backfilled_v1', '') !== '1' && function_exists('bookstore_price_row')) {
            $rows = $pdo->query('SELECT id, title, category, buy_price, sell_price FROM bs_books WHERE buy_price = 0 OR sell_price = 0')->fetchAll(PDO::FETCH_ASSOC);
            $upd = $pdo->prepare('UPDATE bs_books SET buy_price = ?, sell_price = ? WHERE id = ?');
            foreach ($rows as $r) {
                $title = (string)$r['title'];
                $cat = (string)$r['category'];
                $pr = bookstore_price_row($title);
                $buy = (int)$r['buy_price'] > 0 ? (int)$r['buy_price'] : (int)($pr['inja_price'] ?? 0);
                $sell = (int)$r['sell_price'] > 0 ? (int)$r['sell_price'] : (int)($pr['sell_price'] ?? 0);
                if ($sell <= 0 && function_exists('bookstore_formula_sell_price')) {
                    $sp = bookstore_formula_sell_price($title, $buy);
                    if ($sp !== null && $sp > 0) $sell = (int)$sp;
                }
                if ($buy <= 0 && $sell > 0) {
                    $buy = ($cat === 'story') ? (int)round($sell / 3) : (int)round($sell / 1.35);
                }
                if ($buy > 0 || $sell > 0) {
                    $upd->execute([$buy, $sell, (int)$r['id']]);
                }
            }
            bs_set_setting($pdo, 'prices_backfilled_v1', '1');
        }
    } catch (Throwable $e) {
        error_log('bs_seed_initial_books: ' . $e->getMessage());
    }
}

function bs_legacy_books_pdo(): ?PDO
{
    static $tried = false;
    static $lpdo = null;
    if ($tried) return $lpdo;
    $tried = true;
    $cfgFile = '/home/ghazali1/domains/books.ghazalify.com/public_html/config/database.php';
    if (!is_file($cfgFile) || !is_readable($cfgFile)) {
        return null;
    }
    try {
        $c = require $cfgFile;
        if (!is_array($c) || empty($c['database']) || empty($c['username'])) {
            return null;
        }
        $host = (string)($c['host'] ?? 'localhost');
        $port = (int)($c['port'] ?? 3306);
        $db = (string)$c['database'];
        $dsn = "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4";
        $lpdo = new PDO($dsn, (string)$c['username'], (string)($c['password'] ?? ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        return $lpdo;
    } catch (Throwable $e) {
        error_log('bs_legacy_books_pdo: ' . $e->getMessage());
        return null;
    }
}

function bs_fetch_inja_prices_batched(): array
{
    if (!function_exists('bookstore_inja_title_map')) {
        return [];
    }
    $titleMap = bookstore_inja_title_map();
    $ids = [];
    foreach ($titleMap as $id) {
        if (is_int($id) && $id > 0) $ids[] = $id;
    }
    $ids = array_values(array_unique($ids));
    $products = [];
    foreach (array_chunk($ids, 18) as $chunk) {
        $url = 'https://injabook.com/wp-json/wc/store/v1/products?' . http_build_query([
            'include' => implode(',', $chunk),
            'per_page' => count($chunk),
            'orderby' => 'include',
        ]);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'User-Agent: GhazalPanelBookStore/2.0'],
        ]);
        $raw = curl_exec($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($raw && $http >= 200 && $http < 300) {
            $list = json_decode((string)$raw, true);
            if (is_array($list)) {
                foreach ($list as $item) {
                    $pid = (int)($item['id'] ?? 0);
                    $price = (int)($item['prices']['price'] ?? 0);
                    if ($pid > 0 && $price > 0) {
                        $products[$pid] = $price;
                    }
                }
            }
        }
    }
    $byTitle = [];
    foreach ($titleMap as $title => $id) {
        if (is_int($id) && isset($products[$id])) {
            $byTitle[$title] = (int)$products[$id];
        }
    }
    return $byTitle;
}

function bs_seed_packages(PDO $pdo): void
{
    try {
        $cnt = (int)$pdo->query('SELECT COUNT(*) FROM bs_packages')->fetchColumn();
        if ($cnt > 0) return;

        $pkgRows = [];
        $lpdo = bs_legacy_books_pdo();
        if ($lpdo) {
            try {
                $rows = $lpdo->query('SELECT package_code, book_title, sort_order FROM package_books ORDER BY package_code, sort_order, id')->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $r) {
                    $code = trim((string)($r['package_code'] ?? ''));
                    $title = trim((string)($r['book_title'] ?? ''));
                    if ($code !== '' && $title !== '') {
                        $pkgRows[] = [$code, $title, (int)($r['sort_order'] ?? 0)];
                    }
                }
            } catch (Throwable $e) {}
        }
        if (!$pkgRows) {
            $pkgs = require __DIR__ . '/bookstore-packages.php';
            if (is_array($pkgs)) {
                foreach ($pkgs as $code => $titles) {
                    $i = 0;
                    foreach ((array)$titles as $t) {
                        $t = trim((string)$t);
                        if ($t !== '') $pkgRows[] = [(string)$code, $t, $i++];
                    }
                }
            }
        }
        $ins = $pdo->prepare('INSERT IGNORE INTO bs_packages (package_code, book_title, sort_order) VALUES (?, ?, ?)');
        $insBook = $pdo->prepare('INSERT IGNORE INTO bs_books (title, category, stock, buy_price, sell_price, is_active) VALUES (?, ?, 0, 0, 0, 1)');
        foreach ($pkgRows as $pr) {
            $ins->execute($pr);
            $kind = function_exists('bookstore_book_kind') ? bookstore_book_kind($pr[1]) : 'course';
            $cat = ($kind === 'story') ? 'story' : ($kind === 'fixed' ? 'pamphlet' : 'course');
            $insBook->execute([$pr[1], $cat]);
        }
    } catch (Throwable $e) {
        error_log('bs_seed_packages: ' . $e->getMessage());
    }
}

function bs_sync_legacy_and_inja(PDO $pdo, bool $forceInja = true): array
{
    bs_ensure_schema($pdo);

    $overrides = [];
    $legacyPkgsImported = 0;
    $lpdo = bs_legacy_books_pdo();
    if ($lpdo) {
        try {
            $ovRows = $lpdo->query('SELECT book_title, sell_price FROM book_sell_overrides')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($ovRows as $r) {
                $t = trim((string)($r['book_title'] ?? ''));
                $p = (int)($r['sell_price'] ?? 0);
                if ($t !== '' && $p > 0) {
                    $overrides[$t] = $p;
                }
            }
        } catch (Throwable $e) {}
        try {
            $pRows = $lpdo->query('SELECT package_code, book_title, sort_order FROM package_books ORDER BY package_code, sort_order, id')->fetchAll(PDO::FETCH_ASSOC);
            if ($pRows) {
                $insP = $pdo->prepare('INSERT IGNORE INTO bs_packages (package_code, book_title, sort_order) VALUES (?, ?, ?)');
                foreach ($pRows as $r) {
                    $c = trim((string)($r['package_code'] ?? ''));
                    $t = trim((string)($r['book_title'] ?? ''));
                    if ($c !== '' && $t !== '') {
                        $insP->execute([$c, $t, (int)($r['sort_order'] ?? 0)]);
                        $legacyPkgsImported++;
                    }
                }
            }
        } catch (Throwable $e) {}
    }

    $injaMap = $forceInja ? bs_fetch_inja_prices_batched() : [];

    // Ensure all titles from overrides & injaMap exist in bs_books
    $insBook = $pdo->prepare('INSERT IGNORE INTO bs_books (title, category, stock, buy_price, sell_price, is_active) VALUES (?, ?, 0, 0, 0, 1)');
    foreach (array_unique(array_merge(array_keys($overrides), array_keys($injaMap))) as $t) {
        $kind = function_exists('bookstore_book_kind') ? bookstore_book_kind($t) : 'course';
        $cat = ($kind === 'story') ? 'story' : ($kind === 'fixed' ? 'pamphlet' : 'course');
        $insBook->execute([$t, $cat]);
    }

    $books = $pdo->query('SELECT id, title, category, buy_price, sell_price FROM bs_books')->fetchAll(PDO::FETCH_ASSOC);
    $upd = $pdo->prepare('UPDATE bs_books SET buy_price = ?, sell_price = ? WHERE id = ?');
    $updatedCount = 0;

    foreach ($books as $b) {
        $title = (string)$b['title'];
        $cat = (string)$b['category'];
        $buy = (int)$b['buy_price'];
        $sell = (int)$b['sell_price'];

        if (isset($injaMap[$title]) && (int)$injaMap[$title] > 0) {
            $buy = (int)$injaMap[$title];
        }
        if (isset($overrides[$title]) && (int)$overrides[$title] > 0) {
            $sell = function_exists('bookstore_ceil_toman') ? bookstore_ceil_toman((int)$overrides[$title]) : (int)$overrides[$title];
        } elseif ($sell <= 0 || ($forceInja && isset($injaMap[$title]))) {
            if (function_exists('bookstore_formula_sell_price')) {
                $sp = bookstore_formula_sell_price($title, $buy);
                if ($sp !== null && $sp > 0) $sell = (int)$sp;
            }
        }
        if ($buy <= 0 && $sell > 0) {
            $buy = ($cat === 'story') ? (int)round($sell / 3) : (int)round($sell / 1.35);
        }
        if ($buy !== (int)$b['buy_price'] || $sell !== (int)$b['sell_price']) {
            $upd->execute([$buy, $sell, (int)$b['id']]);
            $updatedCount++;
        }
    }

    bs_set_setting($pdo, 'last_price_sync_at', date('Y-m-d H:i:s'));
    return [
        'ok' => true,
        'legacy_db_connected' => $lpdo !== null,
        'legacy_overrides_found' => count($overrides),
        'legacy_packages_rows' => $legacyPkgsImported,
        'inja_prices_found' => count($injaMap),
        'books_updated' => $updatedCount,
    ];
}

function bs_get_packages(PDO $pdo): array
{
    bs_ensure_schema($pdo);
    $rows = $pdo->query('SELECT package_code, book_title, sort_order FROM bs_packages ORDER BY package_code ASC, sort_order ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC);
    $map = [];
    foreach ($rows as $r) {
        $code = (string)$r['package_code'];
        $title = (string)$r['book_title'];
        if (!isset($map[$code])) $map[$code] = [];
        if ($title !== '' && !in_array($title, $map[$code], true)) {
            $map[$code][] = $title;
        }
    }
    return $map;
}

function bs_save_package(PDO $pdo, string $code, array $titles): array
{
    bs_ensure_schema($pdo);
    $code = trim($code);
    if ($code === '') {
        return ['ok' => false, 'error' => 'نام پکیج / سطح الزامی است.'];
    }
    $clean = [];
    foreach ($titles as $t) {
        $t = trim((string)$t);
        if ($t !== '' && !in_array($t, $clean, true)) $clean[] = $t;
    }
    if (!$clean) {
        return ['ok' => false, 'error' => 'حداقل یک کتاب برای این پکیج انتخاب کنید.'];
    }
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM bs_packages WHERE package_code = ?')->execute([$code]);
        $ins = $pdo->prepare('INSERT INTO bs_packages (package_code, book_title, sort_order) VALUES (?, ?, ?)');
        foreach ($clean as $idx => $t) {
            $ins->execute([$code, $t, $idx]);
        }
        $pdo->commit();
        return ['ok' => true, 'package_code' => $code, 'count' => count($clean)];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

function bs_delete_package(PDO $pdo, string $code): array
{
    bs_ensure_schema($pdo);
    $code = trim($code);
    if ($code === '') return ['ok' => false, 'error' => 'کد پکیج نامعتبر است.'];
    $pdo->prepare('DELETE FROM bs_packages WHERE package_code = ?')->execute([$code]);
    return ['ok' => true];
}

function bs_books_map(PDO $pdo): array
{
    bs_ensure_schema($pdo);
    $rows = $pdo->query('SELECT * FROM bs_books ORDER BY title ASC')->fetchAll(PDO::FETCH_ASSOC);
    $map = [];
    foreach ($rows as $r) {
        $map[(string)$r['title']] = $r;
    }
    return $map;
}

function bs_student_priced_catalog(PDO $pdo): array
{
    bs_ensure_schema($pdo);
    $packages = bs_get_packages($pdo);
    if (!$packages) {
        $packages = require __DIR__ . '/bookstore-packages.php';
        if (!is_array($packages)) $packages = [];
    }
    $booksMap = bs_books_map($pdo);

    // Also include a "سایر کتاب‌های موجود در انبار" package for standalone warehouse books (e.g., Let's Go 1, On Safari, Teen to Teen 2)
    $usedTitles = [];
    foreach ($packages as $books) {
        if (is_array($books)) {
            foreach ($books as $t) $usedTitles[trim((string)$t)] = true;
        }
    }
    $extraBooks = [];
    foreach ($booksMap as $title => $row) {
        if ((int)$row['is_active'] === 1 && !isset($usedTitles[$title]) && (int)$row['sell_price'] > 0) {
            $extraBooks[] = $title;
        }
    }
    if ($extraBooks) {
        $packages['سایر کتاب‌ها (تک‌جلدی)'] = $extraBooks;
    }

    $out = [];
    foreach ($packages as $pkgCode => $titles) {
        if (!is_array($titles)) continue;
        $items = [];
        $pkgTotal = 0;
        foreach ($titles as $title) {
            $title = trim((string)$title);
            if ($title === '') continue;
            $row = $booksMap[$title] ?? null;
            if ($row && (int)$row['is_active'] !== 1) continue;
            $sell = $row ? (int)$row['sell_price'] : 0;
            $buy = $row ? (int)$row['buy_price'] : 0;
            $stock = $row ? (int)$row['stock'] : 0;
            if ($sell <= 0 && function_exists('bookstore_formula_sell_price')) {
                $sp = bookstore_formula_sell_price($title, $buy);
                if ($sp !== null) $sell = (int)$sp;
            }
            $inStock = $stock > 0;
            $items[] = [
                'title' => $title,
                'sell_price' => $sell,
                'sell_label' => $sell > 0 ? bookstore_format_toman($sell) : '—',
                'buy_price' => $buy,
                'in_stock' => $inStock,
                // Never show "موجودی صفر"! Show either immediate pickup or 48h delivery.
                'availability_label' => $inStock ? 'تحویل فوری در آموزشگاه' : 'تحویل طی ۴۸ ساعت آینده',
            ];
            $pkgTotal += $sell;
        }
        if ($items) {
            $out[$pkgCode] = [
                'code' => $pkgCode,
                'title' => $pkgCode,
                'items' => $items,
                'total' => $pkgTotal,
                'total_label' => bookstore_format_toman($pkgTotal),
            ];
        }
    }
    return $out;
}

function bs_generate_pickup_code(PDO $pdo): string
{
    for ($i = 0; $i < 25; $i++) {
        $code = (string)random_int(10000, 99999);
        $st = $pdo->prepare("SELECT id FROM bs_orders WHERE pickup_code = ? AND status NOT IN ('delivered','returned') LIMIT 1");
        $st->execute([$code]);
        if (!$st->fetchColumn()) {
            return $code;
        }
    }
    return (string)random_int(10000, 99999);
}

function bs_order_status_label(string $status): string
{
    switch ($status) {
        case 'ready_pickup':
            return 'آماده تحویل در آموزشگاه';
        case 'awaiting_stock':
            return 'در حال تهیه (تحویل طی ۴۸ ساعت آینده)';
        case 'ordered_supplier':
            return 'سفارش داده شد (در راه آموزشگاه)';
        case 'delivered':
            return 'تحویل داده شد ✓';
        case 'returned':
            return 'مرجوع / لغو شده';
        default:
            return 'ثبت شده';
    }
}

function bs_create_order(PDO $pdo, array $in): array
{
    bs_ensure_schema($pdo);

    $titles = is_array($in['books'] ?? null) ? $in['books'] : [];
    if (!$titles) {
        return ['ok' => false, 'error' => 'حداقل یک کتاب انتخاب کنید.'];
    }

    $source = (($in['source'] ?? 'online') === 'walkin') ? 'walkin' : 'online';
    $delivery = (($in['delivery_type'] ?? 'pickup') === 'post') ? 'post' : 'pickup';
    $postage = isset($in['postage_fee']) ? max(0, (int)$in['postage_fee']) : ($delivery === 'post' ? 200000 : 0);
    $actor = trim((string)($in['actor'] ?? ($source === 'walkin' ? 'پذیرش' : 'زیبال آنلاین')));
    $zibalTrack = !empty($in['zibal_track_id']) ? (int)$in['zibal_track_id'] : null;

    // Idempotency check for Zibal track_id
    if ($zibalTrack) {
        $ex = $pdo->prepare('SELECT * FROM bs_orders WHERE zibal_track_id = ? LIMIT 1');
        $ex->execute([$zibalTrack]);
        $existing = $ex->fetch(PDO::FETCH_ASSOC);
        if ($existing) {
            return [
                'ok' => true,
                'order_id' => (int)$existing['id'],
                'tracking_code' => (string)$existing['tracking_code'],
                'pickup_code' => (string)$existing['pickup_code'],
                'status' => (string)$existing['status'],
                'duplicate' => true,
            ];
        }
    }

    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $items = [];
        $sellTotal = 0;
        $buyTotal = 0;
        $anyNeedsOrder = false;

        foreach ($titles as $entry) {
            $t = is_array($entry) ? trim((string)($entry['title'] ?? '')) : trim((string)$entry);
            $qty = is_array($entry) ? max(1, (int)($entry['qty'] ?? 1)) : 1;
            if ($t === '') continue;

            $st = $pdo->prepare('SELECT * FROM bs_books WHERE title = ? LIMIT 1 FOR UPDATE');
            $st->execute([$t]);
            $book = $st->fetch(PDO::FETCH_ASSOC);
            if (!$book) {
                $sell = function_exists('bookstore_sell_price') ? (int)(bookstore_sell_price($t, 0) ?? 0) : 0;
                $buy = $sell > 0 ? (int)round($sell / 1.35) : 0;
                $pdo->prepare('INSERT INTO bs_books (title, category, stock, buy_price, sell_price, is_active) VALUES (?, "course", 0, ?, ?, 1)')
                    ->execute([$t, $buy, $sell]);
                $bookId = (int)$pdo->lastInsertId();
                $book = ['id' => $bookId, 'title' => $t, 'stock' => 0, 'buy_price' => $buy, 'sell_price' => $sell];
            }

            $bookId = (int)$book['id'];
            $curStock = (int)$book['stock'];
            $bSell = (int)$book['sell_price'];
            $bBuy = (int)$book['buy_price'];

            for ($q = 0; $q < $qty; $q++) {
                $fromStock = $curStock > 0;
                if ($fromStock) {
                    $curStock--;
                    $pdo->prepare('UPDATE bs_books SET stock = ? WHERE id = ?')->execute([$curStock, $bookId]);
                } else {
                    $anyNeedsOrder = true;
                }
                $items[] = [
                    'book_id' => $bookId,
                    'title' => $t,
                    'buy_price' => $bBuy,
                    'sell_price' => $bSell,
                    'from_stock' => $fromStock,
                    'needs_order' => !$fromStock,
                    'supplier_status' => $fromStock ? 'in_stock' : 'pending_order',
                ];
                $sellTotal += $bSell;
                $buyTotal += $bBuy;
            }
        }

        if (!$items) {
            if ($ownTx) $pdo->rollBack();
            return ['ok' => false, 'error' => 'هیچ کتاب معتبری در سفارش نبود.'];
        }

        if (isset($in['sell_total']) && (int)$in['sell_total'] > 0) {
            $sellTotal = (int)$in['sell_total'];
        }
        if (isset($in['buy_total']) && (int)$in['buy_total'] > 0) {
            $buyTotal = (int)$in['buy_total'];
        }
        $grandTotal = $sellTotal + $postage;
        $trackingCode = 'GB-' . date('ymd') . '-' . random_int(1000, 9999);
        $pickupCode = bs_generate_pickup_code($pdo);

        if ($source === 'walkin' && !empty($in['delivered_now'])) {
            $status = 'delivered';
            $deliveredAt = date('Y-m-d H:i:s');
            $deliveredBy = $actor;
        } else {
            $status = $anyNeedsOrder ? 'awaiting_stock' : 'ready_pickup';
            $deliveredAt = null;
            $deliveredBy = null;
        }

        $pdo->prepare("
            INSERT INTO bs_orders (
                tracking_code, pickup_code, source, user_id, student_code, student_name, student_phone,
                package_code, items_json, delivery_type, address, postal_code,
                sell_total, buy_total, postage_fee, grand_total, status,
                delivered_at, delivered_by, zibal_track_id, zibal_ref_number, note
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ")->execute([
            $trackingCode,
            $pickupCode,
            $source,
            !empty($in['user_id']) ? (int)$in['user_id'] : null,
            trim((string)($in['student_code'] ?? '')),
            trim((string)($in['student_name'] ?? '')),
            trim((string)($in['student_phone'] ?? '')),
            trim((string)($in['package_code'] ?? '')),
            json_encode($items, JSON_UNESCAPED_UNICODE),
            $delivery,
            trim((string)($in['address'] ?? '')),
            trim((string)($in['postal_code'] ?? '')),
            $sellTotal,
            $buyTotal,
            $postage,
            $grandTotal,
            $status,
            $deliveredAt,
            $deliveredBy,
            $zibalTrack,
            trim((string)($in['zibal_ref_number'] ?? '')),
            trim((string)($in['note'] ?? '')),
        ]);
        $orderId = (int)$pdo->lastInsertId();

        // Log stock deductions
        $logSt = $pdo->prepare('INSERT INTO bs_stock_logs (book_id, book_title, delta, stock_after, reason, order_id, actor) VALUES (?, ?, -1, ?, ?, ?, ?)');
        $latestStocks = [];
        foreach ($items as $it) {
            if ($it['from_stock']) {
                $bid = (int)$it['book_id'];
                if (!isset($latestStocks[$bid])) {
                    $latestStocks[$bid] = (int)$pdo->query('SELECT stock FROM bs_books WHERE id = ' . $bid)->fetchColumn();
                }
                $logSt->execute([$bid, $it['title'], $latestStocks[$bid], $source === 'walkin' ? 'فروش حضوری' : 'سفارش آنلاین زیبال', $orderId, $actor]);
            }
        }

        if ($ownTx) {
            $pdo->commit();
        }

        // Fire-and-forget Mattermost notification to #bookstore via `bookseller`
        try {
            bs_notify_new_order($pdo, [
                'id' => $orderId,
                'tracking_code' => $trackingCode,
                'pickup_code' => $pickupCode,
                'source' => $source,
                'student_name' => trim((string)($in['student_name'] ?? '')),
                'student_code' => trim((string)($in['student_code'] ?? '')),
                'package_code' => trim((string)($in['package_code'] ?? '')),
                'delivery_type' => $delivery,
                'grand_total' => $grandTotal,
                'status' => $status,
                'items' => $items,
            ]);
        } catch (Throwable $e) {}

        return [
            'ok' => true,
            'order_id' => $orderId,
            'tracking_code' => $trackingCode,
            'pickup_code' => $pickupCode,
            'status' => $status,
        ];
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

function bs_student_orders(PDO $pdo, string $student_code, int $user_id = 0): array
{
    bs_ensure_schema($pdo);
    $student_code = trim($student_code);
    if ($student_code === '' && $user_id <= 0) {
        return [];
    }
    if ($user_id > 0 && $student_code !== '') {
        $st = $pdo->prepare('SELECT * FROM bs_orders WHERE user_id = ? OR student_code = ? ORDER BY id DESC LIMIT 40');
        $st->execute([$user_id, $student_code]);
    } elseif ($student_code !== '') {
        $st = $pdo->prepare('SELECT * FROM bs_orders WHERE student_code = ? ORDER BY id DESC LIMIT 40');
        $st->execute([$student_code]);
    } else {
        $st = $pdo->prepare('SELECT * FROM bs_orders WHERE user_id = ? ORDER BY id DESC LIMIT 40');
        $st->execute([$user_id]);
    }
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    $out = [];
    foreach ($rows as $r) {
        $items = json_decode((string)$r['items_json'], true);
        if (!is_array($items)) $items = [];
        $out[] = [
            'id' => (int)$r['id'],
            'tracking_code' => (string)$r['tracking_code'],
            'pickup_code' => (string)$r['pickup_code'],
            'title' => (string)($r['package_code'] !== '' ? ('پکیج ' . $r['package_code']) : 'سفارش کتاب'),
            'status' => (string)$r['status'],
            'status_label' => bs_order_status_label((string)$r['status']),
            'delivery_type' => (string)$r['delivery_type'],
            'delivery_label' => ($r['delivery_type'] === 'post' ? 'ارسال با پست' : 'تحویل حضوری در آموزشگاه'),
            'sell_total' => (int)$r['sell_total'],
            'sell_total_label' => bookstore_format_toman((int)$r['sell_total']),
            'postage_fee' => (int)$r['postage_fee'],
            'postage_label' => (int)$r['postage_fee'] > 0 ? bookstore_format_toman((int)$r['postage_fee']) : 'رایگان',
            'grand_total' => (int)$r['grand_total'],
            'grand_total_label' => bookstore_format_toman((int)$r['grand_total']),
            'delivered_at' => (string)($r['delivered_at'] ?? ''),
            'created_at' => (string)($r['created_at'] ?? ''),
            'items' => $items,
        ];
    }
    return $out;
}

function bs_verify_and_deliver(PDO $pdo, string $pickup_code, string $actor, int $manual_order_id = 0): array
{
    bs_ensure_schema($pdo);
    $code = preg_replace('/\D+/', '', trim($pickup_code));
    if ($manual_order_id > 0) {
        $st = $pdo->prepare('SELECT * FROM bs_orders WHERE id = ? LIMIT 1');
        $st->execute([$manual_order_id]);
    } else {
        if (strlen($code) !== 5) {
            return ['ok' => false, 'error' => 'کد تحویل باید دقیقاً ۵ رقم باشد.'];
        }
        $st = $pdo->prepare("SELECT * FROM bs_orders WHERE pickup_code = ? ORDER BY id DESC LIMIT 1");
        $st->execute([$code]);
    }
    $order = $st->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
        return ['ok' => false, 'error' => 'سفارشی با این کد ۵ رقمی یافت نشد.'];
    }
    if ($order['status'] === 'returned') {
        return ['ok' => false, 'error' => 'این سفارش قبلاً مرجوع / لغو شده است.'];
    }
    if ($order['status'] === 'delivered') {
        return ['ok' => false, 'error' => 'این سفارش قبلاً در تاریخ ' . ($order['delivered_at'] ?: '—') . ' تحویل داده شده است.'];
    }

    $now = date('Y-m-d H:i:s');
    $pdo->prepare("UPDATE bs_orders SET status = 'delivered', delivered_at = ?, delivered_by = ? WHERE id = ?")
        ->execute([$now, $actor, (int)$order['id']]);

    $items = json_decode((string)$order['items_json'], true) ?: [];
    return [
        'ok' => true,
        'message' => 'تحویل کتاب به ' . ($order['student_name'] ?: $order['student_code']) . ' با موفقیت ثبت شد.',
        'order' => [
            'id' => (int)$order['id'],
            'tracking_code' => (string)$order['tracking_code'],
            'pickup_code' => (string)$order['pickup_code'],
            'student_name' => (string)$order['student_name'],
            'student_code' => (string)$order['student_code'],
            'items' => $items,
            'delivered_at' => $now,
        ],
    ];
}

function bs_return_order(PDO $pdo, int $order_id, string $actor): array
{
    bs_ensure_schema($pdo);
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM bs_orders WHERE id = ? LIMIT 1 FOR UPDATE');
        $st->execute([$order_id]);
        $order = $st->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'سفارش یافت نشد.'];
        }
        if ($order['status'] === 'returned') {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'این سفارش قبلاً مرجوع شده است.'];
        }
        $items = json_decode((string)$order['items_json'], true) ?: [];
        $logSt = $pdo->prepare('INSERT INTO bs_stock_logs (book_id, book_title, delta, stock_after, reason, order_id, actor) VALUES (?, ?, 1, ?, ?, ?, ?)');
        foreach ($items as $it) {
            $bid = (int)($it['book_id'] ?? 0);
            $shouldRestore = !empty($it['from_stock']) || (($it['supplier_status'] ?? '') === 'arrived');
            if ($bid > 0 && $shouldRestore) {
                $pdo->prepare('UPDATE bs_books SET stock = stock + 1 WHERE id = ?')->execute([$bid]);
                $after = (int)$pdo->query('SELECT stock FROM bs_books WHERE id = ' . $bid)->fetchColumn();
                $logSt->execute([$bid, (string)($it['title'] ?? ''), $after, 'مرجوعی سفارش ' . $order['tracking_code'], $order_id, $actor]);
            }
        }
        $pdo->prepare("UPDATE bs_orders SET status = 'returned', returned_at = NOW(), returned_by = ? WHERE id = ?")
            ->execute([$actor, $order_id]);
        $pdo->commit();
        return ['ok' => true, 'message' => 'سفارش مرجوع شد و موجودی انبار بروزرسانی گردید.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

function bs_restock_summary(PDO $pdo): array
{
    bs_ensure_schema($pdo);
    $st = $pdo->query("SELECT * FROM bs_orders WHERE status IN ('awaiting_stock', 'ordered_supplier') ORDER BY id ASC");
    $orders = $st->fetchAll(PDO::FETCH_ASSOC);

    $pendingByBook = [];
    $orderedByBook = [];
    foreach ($orders as $o) {
        $items = json_decode((string)$o['items_json'], true) ?: [];
        foreach ($items as $it) {
            if (empty($it['needs_order'])) continue;
            $t = (string)($it['title'] ?? '');
            if ($t === '') continue;
            $ss = (string)($it['supplier_status'] ?? 'pending_order');
            if ($ss === 'pending_order') {
                if (!isset($pendingByBook[$t])) {
                    $pendingByBook[$t] = ['title' => $t, 'qty' => 0, 'buy_price' => (int)($it['buy_price'] ?? 0), 'order_ids' => []];
                }
                $pendingByBook[$t]['qty']++;
                $pendingByBook[$t]['order_ids'][] = (int)$o['id'];
            } elseif ($ss === 'ordered') {
                if (!isset($orderedByBook[$t])) {
                    $orderedByBook[$t] = ['title' => $t, 'qty' => 0, 'buy_price' => (int)($it['buy_price'] ?? 0), 'order_ids' => []];
                }
                $orderedByBook[$t]['qty']++;
                $orderedByBook[$t]['order_ids'][] = (int)$o['id'];
            }
        }
    }

    $lowStock = $pdo->query('SELECT id, title, stock, buy_price, sell_price FROM bs_books WHERE is_active = 1 AND stock > 0 AND stock <= 2 ORDER BY stock ASC, title ASC')->fetchAll(PDO::FETCH_ASSOC);

    return [
        'pending_order' => array_values($pendingByBook),
        'ordered_in_transit' => array_values($orderedByBook),
        'low_stock' => $lowStock,
    ];
}

function bs_mark_supplier_ordered(PDO $pdo, string $actor = 'مدیر'): array
{
    bs_ensure_schema($pdo);
    $st = $pdo->query("SELECT * FROM bs_orders WHERE status = 'awaiting_stock'");
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    $updatedOrders = 0;
    $updatedBooks = 0;
    foreach ($rows as $o) {
        $items = json_decode((string)$o['items_json'], true) ?: [];
        $changed = false;
        foreach ($items as &$it) {
            if (!empty($it['needs_order']) && ($it['supplier_status'] ?? '') === 'pending_order') {
                $it['supplier_status'] = 'ordered';
                $changed = true;
                $updatedBooks++;
            }
        }
        unset($it);
        if ($changed) {
            $pdo->prepare("UPDATE bs_orders SET items_json = ?, status = 'ordered_supplier' WHERE id = ?")
                ->execute([json_encode($items, JSON_UNESCAPED_UNICODE), (int)$o['id']]);
            $updatedOrders++;
        }
    }
    bs_set_setting($pdo, 'last_supplier_order_at', date('Y-m-d H:i:s') . ' (' . $actor . ')');
    return ['ok' => true, 'orders_updated' => $updatedOrders, 'books_updated' => $updatedBooks];
}

function bs_mark_supplier_arrived(PDO $pdo, string $actor = 'پذیرش'): array
{
    bs_ensure_schema($pdo);
    $st = $pdo->query("SELECT * FROM bs_orders WHERE status IN ('awaiting_stock', 'ordered_supplier')");
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    $readyOrders = 0;
    foreach ($rows as $o) {
        $items = json_decode((string)$o['items_json'], true) ?: [];
        $changed = false;
        foreach ($items as &$it) {
            if (!empty($it['needs_order']) && in_array(($it['supplier_status'] ?? ''), ['pending_order', 'ordered'], true)) {
                $it['supplier_status'] = 'arrived';
                $changed = true;
            }
        }
        unset($it);
        if ($changed) {
            $pdo->prepare("UPDATE bs_orders SET items_json = ?, status = 'ready_pickup' WHERE id = ?")
                ->execute([json_encode($items, JSON_UNESCAPED_UNICODE), (int)$o['id']]);
            $readyOrders++;
        }
    }
    return ['ok' => true, 'orders_ready' => $readyOrders];
}

function bs_mm_config(PDO $pdo): array
{
    $url = 'https://co.ghazalify.com';
    $token = '';
    if (is_file(__DIR__ . '/zibal-config.php')) {
        $z = require __DIR__ . '/zibal-config.php';
        if (is_array($z)) {
            if (!empty($z['mm_url'])) $url = trim((string)$z['mm_url']);
            if (!empty($z['mm_bookseller_token'])) $token = trim((string)$z['mm_bookseller_token']);
            elseif (!empty($z['mm_bot_token'])) $token = trim((string)$z['mm_bot_token']);
        }
    }
    if ($token === '' && is_file(__DIR__ . '/rollcall-config.php')) {
        $rc = require __DIR__ . '/rollcall-config.php';
        if (is_array($rc)) {
            if (!empty($rc['mattermost_url'])) $url = trim((string)$rc['mattermost_url']);
            if (!empty($rc['mattermost_bot_token'])) $token = trim((string)$rc['mattermost_bot_token']);
        }
    }
    $savedToken = bs_get_setting($pdo, 'mm_bookseller_token', '');
    if ($savedToken !== '') $token = $savedToken;
    $channelId = bs_get_setting($pdo, 'mm_bookstore_channel_id', '');
    return [
        'url' => rtrim($url, '/'),
        'token' => $token,
        'channel_id' => $channelId,
    ];
}

function bs_mm_api(string $url, string $token, string $method, string $path, ?array $body = null): array
{
    $ch = curl_init(rtrim($url, '/') . $path);
    $opts = [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ],
    ];
    if ($body !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE);
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    $dec = json_decode((string)$raw, true);
    return ['ok' => ($http >= 200 && $http < 300), 'http' => $http, 'json' => is_array($dec) ? $dec : null, 'error' => $err];
}

function bs_ensure_mattermost_channel(PDO $pdo, ?array &$debug = null): string
{
    $cfg = bs_mm_config($pdo);
    if ($cfg['channel_id'] !== '') {
        return $cfg['channel_id'];
    }
    if ($cfg['token'] === '') {
        if ($debug !== null) $debug['err'] = 'empty_token';
        return '';
    }
    // Discover team_id via /users/me/teams first, then /teams, then known channel
    $teamId = '';
    $meTeams = bs_mm_api($cfg['url'], $cfg['token'], 'GET', '/api/v4/users/me/teams');
    if (!empty($meTeams['ok']) && is_array($meTeams['json']) && !empty($meTeams['json'][0]['id'])) {
        $teamId = (string)$meTeams['json'][0]['id'];
    }
    if ($teamId === '') {
        $teams = bs_mm_api($cfg['url'], $cfg['token'], 'GET', '/api/v4/teams');
        if (!empty($teams['ok']) && is_array($teams['json']) && !empty($teams['json'][0]['id'])) {
            $teamId = (string)$teams['json'][0]['id'];
        }
    }
    if ($teamId === '') {
        $refCh = bs_mm_api($cfg['url'], $cfg['token'], 'GET', '/api/v4/channels/j89n6oqnm78bbew4sgmyeg6nyo');
        if (!empty($refCh['ok']) && !empty($refCh['json']['team_id'])) {
            $teamId = (string)$refCh['json']['team_id'];
        }
        if ($debug !== null) $debug['ref_ch_http'] = $refCh['http'] ?? 0;
    }
    if ($debug !== null) {
        $debug['me_teams_http'] = $meTeams['http'] ?? 0;
        $debug['team_id'] = $teamId;
    }
    if ($teamId === '') {
        return '';
    }
    // Try to find existing `bookstore` channel first
    $chk = bs_mm_api($cfg['url'], $cfg['token'], 'GET', '/api/v4/teams/' . $teamId . '/channels/name/bookstore');
    if (!empty($chk['ok']) && !empty($chk['json']['id'])) {
        $cid = (string)$chk['json']['id'];
        bs_set_setting($pdo, 'mm_bookstore_channel_id', $cid);
        return $cid;
    }
    // Create `bookstore` channel (open 'O' so admins/staff can join & see immediately)
    $cr = bs_mm_api($cfg['url'], $cfg['token'], 'POST', '/api/v4/channels', [
        'team_id' => $teamId,
        'name' => 'bookstore',
        'display_name' => 'Bookstore — کتابفروشی و انبار',
        'purpose' => 'اعلان لحظه‌ای سفارش‌های کتاب و گزارش تجمیعی شبانه ساعت ۲۰:۰۰',
        'type' => 'O',
    ]);
    if ($debug !== null) {
        $debug['create_http'] = $cr['http'] ?? 0;
        $debug['create_err'] = $cr['json']['message'] ?? ($cr['error'] ?? '');
    }
    if (!empty($cr['ok']) && !empty($cr['json']['id'])) {
        $cid = (string)$cr['json']['id'];
        bs_set_setting($pdo, 'mm_bookstore_channel_id', $cid);
        return $cid;
    }
    return '';
}

function bs_mm_post(PDO $pdo, string $message, array $attachments = []): array
{
    $cfg = bs_mm_config($pdo);
    if ($cfg['token'] === '') {
        return ['ok' => false, 'error' => 'توکن مترموست تنظیم نشده است.'];
    }
    $channelId = $cfg['channel_id'] !== '' ? $cfg['channel_id'] : bs_ensure_mattermost_channel($pdo);
    if ($channelId === '') {
        return ['ok' => false, 'error' => 'کانال bookstore در مترموست یافت یا ساخته نشد.'];
    }
    $props = [
        'from_webhook' => 'true',
        'override_username' => 'bookseller',
        'webhook_display_name' => 'bookseller',
    ];
    if ($attachments) {
        $props['attachments'] = $attachments;
    }
    return bs_mm_api($cfg['url'], $cfg['token'], 'POST', '/api/v4/posts', [
        'channel_id' => $channelId,
        'message' => $message,
        'props' => $props,
    ]);
}

function bs_notify_new_order(PDO $pdo, array $order): void
{
    $items = is_array($order['items'] ?? null) ? $order['items'] : [];
    $bookLines = [];
    foreach ($items as $it) {
        $tag = !empty($it['from_stock']) ? '✅ موجود در انبار' : '⏳ نیازمند سفارش (۴۸ ساعته)';
        $bookLines[] = '  - `' . (string)($it['title'] ?? '') . '` — ' . $tag;
    }
    $srcLabel = (($order['source'] ?? 'online') === 'walkin') ? 'فروش حضوری (پذیرش)' : 'سفارش آنلاین زیبال';
    $delLabel = (($order['delivery_type'] ?? 'pickup') === 'post') ? 'ارسال با پست' : 'تحویل حضوری در آموزشگاه';
    $lines = [
        '📚 **سفارش جدید کتاب — ' . $srcLabel . '**',
        '- **دانش‌آموز:** ' . ($order['student_name'] ?: '—') . (!empty($order['student_code']) ? (' (`' . $order['student_code'] . '`)') : ''),
        '- **کد تحویل ۵ رقمی:** `' . (string)($order['pickup_code'] ?? '—') . '` | **کد سفارش:** `' . (string)($order['tracking_code'] ?? '—') . '`',
        '- **تحویل:** ' . $delLabel . ' | **مبلغ کل:** **' . number_format((int)($order['grand_total'] ?? 0)) . ' تومان**',
        '- **اقلام سفارش:**',
        implode("\n", $bookLines),
    ];
    bs_mm_post($pdo, implode("\n", $lines));
}

function bs_send_daily_digest(PDO $pdo, bool $force = false): array
{
    bs_ensure_schema($pdo);
    date_default_timezone_set('Asia/Tehran');
    $today = date('Y-m-d');
    if (!$force && bs_get_setting($pdo, 'last_digest_date', '') === $today) {
        return ['ok' => true, 'skipped' => true, 'message' => 'گزارش امروز قبلاً ارسال شده است.'];
    }

    $restock = bs_restock_summary($pdo);
    $pending = $restock['pending_order'];
    $low = $restock['low_stock'];

    $dateLabel = function_exists('jdate') ? jdate('Y/m/d') : date('Y/m/d');
    if (!$pending) {
        $msg = "📦 **گزارش شبانه کتاب‌فروشی ({$dateLabel} — ساعت ۲۰:۰۰)**\n\nامروز سفارشی نداریم ✅";
        if ($low) {
            $lowParts = [];
            foreach (array_slice($low, 0, 8) as $lb) {
                $lowParts[] = '`' . $lb['title'] . '` (' . (int)$lb['stock'] . ' جلد)';
            }
            $msg .= "\n\n💡 **پیشنهاد شارژ انبار (موجودی ≤ ۲):** " . implode(' · ', $lowParts);
        }
        $res = bs_mm_post($pdo, $msg);
        if (!empty($res['ok'])) {
            bs_set_setting($pdo, 'last_digest_date', $today);
        }
        return ['ok' => !empty($res['ok']), 'count' => 0, 'mm' => $res];
    }

    $totalQty = 0;
    $estBuy = 0;
    $lines = [
        "📦 **گزارش تجمیعی خرید کتاب ({$dateLabel} — ساعت ۲۰:۰۰)**",
        'کتاب‌های نیازمند سفارش فوری از پخش (برای تحویل ۴۸ ساعته):',
        '',
    ];
    foreach ($pending as $p) {
        $q = (int)$p['qty'];
        $bp = (int)$p['buy_price'];
        $totalQty += $q;
        $estBuy += ($q * $bp);
        $lines[] = '- `' . $p['title'] . '` × **' . $q . ' جلد**' . ($bp > 0 ? (' _(حدود ' . number_format($q * $bp) . ' ت)_') : '');
    }
    $lines[] = '';
    $lines[] = '**جمع کل:** ' . $totalQty . ' جلد' . ($estBuy > 0 ? (' | **برآورد خرید:** ' . number_format($estBuy) . ' تومان') : '');

    if ($low) {
        $lowParts = [];
        foreach (array_slice($low, 0, 6) as $lb) {
            $lowParts[] = '`' . $lb['title'] . '` (' . (int)$lb['stock'] . ')';
        }
        $lines[] = "\n💡 **پیشنهاد شارژ انبار (موجودی ≤ ۲):** " . implode(' · ', $lowParts);
    }

    $hookUrl = 'https://edu.learnmaxacademy.ir/bookstore-mm-action.php';
    $attachments = [[
        'color' => '#51B5B2',
        'text' => 'پس از ثبت سفارش با پخش، دکمه زیر را بزنید تا در گزارش فردا تکرار نشود:',
        'actions' => [
            [
                'id' => 'bsmarkordered',
                'name' => '✅ لیست سفارش داده شد',
                'style' => 'primary',
                'integration' => [
                    'url' => $hookUrl,
                    'context' => [
                        'action' => 'mark_ordered',
                        'date' => $today,
                        'sig' => bs_sign_action('mark_ordered', $today),
                    ],
                ],
            ],
        ],
    ]];

    $res = bs_mm_post($pdo, implode("\n", $lines), $attachments);
    if (!empty($res['ok'])) {
        bs_set_setting($pdo, 'last_digest_date', $today);
    }
    return ['ok' => !empty($res['ok']), 'count' => $totalQty, 'mm' => $res];
}

function bs_profit_summary(PDO $pdo, string $from_date = '', string $to_date = ''): array
{
    bs_ensure_schema($pdo);
    $where = ["status <> 'returned'"];
    $params = [];
    if ($from_date !== '') {
        $where[] = 'created_at >= ?';
        $params[] = $from_date . ' 00:00:00';
    }
    if ($to_date !== '') {
        $where[] = 'created_at < ?';
        $params[] = $to_date . ' 00:00:00';
    }
    $st = $pdo->prepare('SELECT * FROM bs_orders WHERE ' . implode(' AND ', $where));
    $st->execute($params);
    $orders = $st->fetchAll(PDO::FETCH_ASSOC);

    $ordersCount = count($orders);
    $booksCount = 0;
    $sellTotal = 0;
    $buyTotal = 0;
    $postageTotal = 0;
    $pendingPickup = 0;

    foreach ($orders as $o) {
        $sellTotal += (int)$o['sell_total'];
        $buyTotal += (int)$o['buy_total'];
        $postageTotal += (int)$o['postage_fee'];
        $items = json_decode((string)$o['items_json'], true);
        $booksCount += is_array($items) ? count($items) : 0;
        if (in_array($o['status'], ['ready_pickup', 'awaiting_stock', 'ordered_supplier'], true)) {
            $pendingPickup++;
        }
    }

    $wh = $pdo->query('SELECT COALESCE(SUM(stock),0) AS copies, COALESCE(SUM(stock * buy_price),0) AS buy_val, COALESCE(SUM(stock * sell_price),0) AS sell_val FROM bs_books WHERE is_active = 1')->fetch(PDO::FETCH_ASSOC);

    return [
        'order_count' => $ordersCount,
        'books_count' => $booksCount,
        'sales_total' => $sellTotal,
        'buy_total' => $buyTotal,
        'net_profit' => $sellTotal - $buyTotal,
        'postage_total' => $postageTotal,
        'pending_pickup' => $pendingPickup,
        'warehouse_copies' => (int)($wh['copies'] ?? 0),
        'warehouse_buy_value' => (int)($wh['buy_val'] ?? 0),
        'warehouse_sell_value' => (int)($wh['sell_val'] ?? 0),
    ];
}


/**
 * Map a student's CURRENT class title/level to the NEXT term's book-change package code.
 * Returns '' if the student's book does NOT change next term (e.g. E1 -> E2, LI3 -> LI4).
 */
function bs_level_next_package_map(): array
{
    return [
        // Phonics -> Phonics 4 -> Phonics 6 -> P1
        'PHONICS3' => 'Phonics 4',
        'PHONICS5' => 'Phonics 6',
        'PHONICS6' => 'P1',
        // P track -> P5 -> Sprout 4
        'P4' => 'P5',
        // Sprout track (every 3 terms)
        'SPROUT3' => 'Sprout 4',
        'SPROUT6' => 'Sprout 7',
        'SPROUT9' => 'Sprout 10',
        // Let's Go / LI track (every 2 terms)
        'LI2' => 'LI3',
        'LI4' => 'LI5',
        'LI6' => 'LI7',
        'LI8' => 'LI9',
        'LI10' => 'LI11',
        'LI12' => 'LI13',
        // Talk Time (every 3 terms)
        'T3' => 'T4',
        'T6' => 'T7',
        // Wider World (4 terms per book: WT1-4, WT5-8, WT9-12, WT13-16)
        'WT4' => 'Wider World T5',
        'WT8' => 'Wider World T9',
        'WT12' => 'Wider World T13',
        // Connectivity (5 terms per book: CB1-5, CE1-5, CPI1-5, CI1-5, CUI1-5, CADV1-5)
        'CB5' => 'Connectivity E1',
        'CE5' => 'Connectivity PI1',
        'CPI5' => 'Connectivity I1',
        'CI5' => 'Connectivity UI1',
        'CUI5' => 'Connectivity ADV1',
        // Legacy Top Notch / Summit (4 or 5 terms per level -> next level)
        'B4' => 'E1',
        'B5' => 'E1',
        'E4' => 'PI1',
        'E5' => 'PI1',
        'PI4' => 'I1',
        'PI5' => 'I1',
        'I4' => 'UI1',
        'I5' => 'UI1',
        'UI4' => 'ADV1',
        'UI5' => 'ADV1',
        'ADV4' => 'FCE 1',
        'ADV5' => 'FCE 1',
    ];
}

function bs_extract_current_level_key(string $classTitle): string
{
    $t = trim($classTitle);
    if ($t === '') return '';
    // Check explicit multi-letter prefixes first (longest first)
    if (preg_match('/(?<![A-Za-z0-9])(Phonics|Sprout|CADV|CUI|CPI|WT|CB|CE|CI|LI|ADV|UI|PI|FCE|CAE|B|E|I|P|T)\s*[-_]?\s*(1[0-6]|[1-9])(?![0-9])/i', $t, $m)) {
        return strtoupper($m[1]) . (int)$m[2];
    }
    return '';
}

function bs_next_package_for_class(string $classTitle, array $validPackages): string
{
    $key = bs_extract_current_level_key($classTitle);
    if ($key === '') return '';
    $map = bs_level_next_package_map();
    $next = $map[$key] ?? '';
    if ($next !== '' && isset($validPackages[$next])) {
        return $next;
    }
    return '';
}

/**
 * Forecast all students in active teaching classes who need a new book package for next term,
 * cross-checked with recent bs_orders and current warehouse stock.
 */
function bs_next_term_forecast(PDO $pdo): array
{
    bs_ensure_schema($pdo);
    if (!function_exists('term_sql_teaching') && is_file(__DIR__ . '/terms.php')) {
        require_once __DIR__ . '/terms.php';
    }
    $packages = bs_get_packages($pdo);
    $booksMap = bs_books_map($pdo);

    $termCond = function_exists('term_sql_teaching') ? term_sql_teaching('t') : "t.status = 'active'";
    $sql = "
        SELECT c.id AS class_id, c.title AS class_title, t.title AS term_title,
               u.id AS user_id, u.full_name, u.username AS student_code, u.phone
        FROM classes c
        JOIN terms t ON c.term_id = t.id
        JOIN class_students cs ON cs.class_id = c.id
        JOIN users u ON u.id = cs.user_id
        WHERE c.is_deleted = 0 AND IFNULL(c.is_archived, 0) = 0 AND u.is_deleted = 0 AND {$termCond}
        ORDER BY c.title ASC, u.full_name ASC
    ";
    $rows = [];
    try {
        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $rows = [];
    }

    // Check recent orders (last 45 days, non-returned)
    $orderedByUser = [];
    $orderedByCode = [];
    try {
        $orows = $pdo->query("SELECT user_id, student_code, package_code FROM bs_orders WHERE status <> 'returned' AND created_at >= DATE_SUB(NOW(), INTERVAL 45 DAY)")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($orows as $or) {
            $pkg = trim((string)($or['package_code'] ?? ''));
            if (!empty($or['user_id'])) $orderedByUser[(int)$or['user_id']][$pkg] = true;
            if (!empty($or['student_code'])) $orderedByCode[trim((string)$or['student_code'])][$pkg] = true;
        }
    } catch (Throwable $e) {}

    // Track last reminder SMS sent per student
    $smsLogRaw = bs_get_setting($pdo, 'book_sms_log', '{}');
    $smsLog = json_decode($smsLogRaw, true);
    if (!is_array($smsLog)) $smsLog = [];

    $students = [];
    $seenKey = [];
    $pkgStats = [];

    foreach ($rows as $r) {
        $nextPkg = bs_next_package_for_class((string)$r['class_title'], $packages);
        if ($nextPkg === '') continue;

        $uid = (int)$r['user_id'];
        $code = trim((string)($r['student_code'] ?? ''));
        $dedup = $uid . '|' . $nextPkg;
        if (isset($seenKey[$dedup])) continue;
        $seenKey[$dedup] = true;

        $already = !empty($orderedByUser[$uid][$nextPkg]) || ($code !== '' && !empty($orderedByCode[$code][$nextPkg]));
        $smsKey = $uid . '|' . $nextPkg;
        $lastSms = (string)($smsLog[$smsKey] ?? '');

        $students[] = [
            'user_id' => $uid,
            'student_code' => $code,
            'full_name' => (string)$r['full_name'],
            'phone' => trim((string)($r['phone'] ?? '')),
            'current_class' => (string)$r['class_title'],
            'current_level' => bs_extract_current_level_key((string)$r['class_title']),
            'next_package' => $nextPkg,
            'already_ordered' => $already,
            'last_sms_at' => $lastSms,
        ];

        if (!isset($pkgStats[$nextPkg])) {
            $pkgStats[$nextPkg] = [
                'package_code' => $nextPkg,
                'needed_students' => 0,
                'ordered_students' => 0,
                'remaining_students' => 0,
                'books' => [],
            ];
        }
        $pkgStats[$nextPkg]['needed_students']++;
        if ($already) {
            $pkgStats[$nextPkg]['ordered_students']++;
        } else {
            $pkgStats[$nextPkg]['remaining_students']++;
        }
    }

    // Aggregate per-book warehouse demand & deficit
    $bookDemand = [];
    foreach ($pkgStats as $pkgCode => &$ps) {
        $titles = $packages[$pkgCode] ?? [];
        foreach ($titles as $t) {
            $stock = isset($booksMap[$t]) ? (int)$booksMap[$t]['stock'] : 0;
            $ps['books'][] = [
                'title' => $t,
                'stock' => $stock,
                'needed' => $ps['remaining_students'],
                'deficit' => max(0, $ps['remaining_students'] - $stock),
            ];
            if (!isset($bookDemand[$t])) {
                $bookDemand[$t] = [
                    'title' => $t,
                    'stock' => $stock,
                    'buy_price' => isset($booksMap[$t]) ? (int)$booksMap[$t]['buy_price'] : 0,
                    'needed_total' => 0,
                ];
            }
            $bookDemand[$t]['needed_total'] += $ps['remaining_students'];
        }
    }
    unset($ps);

    $bookForecast = [];
    $totalDeficit = 0;
    foreach ($bookDemand as $bd) {
        $def = max(0, $bd['needed_total'] - $bd['stock']);
        $bd['deficit'] = $def;
        $totalDeficit += $def;
        $bookForecast[] = $bd;
    }
    usort($bookForecast, static function ($a, $b) {
        if ($b['deficit'] !== $a['deficit']) return $b['deficit'] <=> $a['deficit'];
        return $b['needed_total'] <=> $a['needed_total'];
    });

    $totalNeeded = count($students);
    $totalOrdered = 0;
    foreach ($students as $s) {
        if ($s['already_ordered']) $totalOrdered++;
    }

    return [
        'total_needed' => $totalNeeded,
        'total_ordered' => $totalOrdered,
        'total_remaining' => $totalNeeded - $totalOrdered,
        'total_deficit_copies' => $totalDeficit,
        'by_package' => array_values($pkgStats),
        'book_forecast' => $bookForecast,
        'students' => $students,
    ];
}

/**
 * Returns next-term book suggestion for a single logged-in student (or null if their book doesn't change or already ordered).
 */
function bs_student_next_book_suggestion(PDO $pdo, int $user_id, string $student_code = ''): ?array
{
    if ($user_id <= 0) return null;
    try {
        bs_ensure_schema($pdo);
        if (!function_exists('term_sql_teaching') && is_file(__DIR__ . '/terms.php')) {
            require_once __DIR__ . '/terms.php';
        }
        $packages = bs_get_packages($pdo);
        $termCond = function_exists('term_sql_teaching') ? term_sql_teaching('t') : "t.status = 'active'";
        $st = $pdo->prepare("
            SELECT c.title
            FROM classes c
            JOIN class_students cs ON cs.class_id = c.id
            JOIN terms t ON c.term_id = t.id
            WHERE cs.user_id = ? AND c.is_deleted = 0 AND IFNULL(c.is_archived, 0) = 0 AND {$termCond}
            ORDER BY c.id DESC
        ");
        $st->execute([$user_id]);
        $titles = $st->fetchAll(PDO::FETCH_COLUMN);
        foreach ($titles as $ct) {
            $nextPkg = bs_next_package_for_class((string)$ct, $packages);
            if ($nextPkg === '') continue;
            // Check if student already ordered this package in last 45 days
            $chk = $pdo->prepare("SELECT id FROM bs_orders WHERE (user_id = ? OR (student_code <> '' AND student_code = ?)) AND package_code = ? AND status <> 'returned' AND created_at >= DATE_SUB(NOW(), INTERVAL 45 DAY) LIMIT 1");
            $chk->execute([$user_id, trim($student_code), $nextPkg]);
            if ($chk->fetchColumn()) {
                continue;
            }
            return [
                'current_class' => (string)$ct,
                'next_package' => $nextPkg,
                'books' => $packages[$nextPkg] ?? [],
            ];
        }
    } catch (Throwable $e) {}
    return null;
}

<?php
if (is_file(__DIR__ . '/config.php')) require __DIR__ . '/config.php';
foreach (['DB_HOST' => 'localhost', 'DB_NAME' => 'diary_db', 'DB_USER' => 'root', 'DB_PASS' => '', 'ADMIN_USER' => '', 'ADMIN_PASSWORD' => 'change-me-now', 'ADMIN_PASSWORD_HASH' => ''] as $k => $v) if (!defined($k)) define($k, $v);
header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database connection failed']);
    exit;
}

set_exception_handler(function ($e) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Server error']);
    error_log($e->getMessage());
    exit;
});

function cutStr($s, $a, $n) { return function_exists('mb_substr') ? mb_substr($s, $a, $n) : substr($s, $a, $n); }
function fail($code, $msg) { http_response_code($code); echo json_encode(['error' => $msg]); exit; }

function ensureSchema($pdo) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS app_meta (k VARCHAR(50) NOT NULL PRIMARY KEY, v VARCHAR(50) NOT NULL) ENGINE=InnoDB");
    $v = (int)$pdo->query("SELECT v FROM app_meta WHERE k='schema'")->fetchColumn();
    if ($v >= 3) return;
    $has = function ($t, $c) use ($pdo) {
        $q = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?");
        $q->execute([$t, $c]);
        return (bool)$q->fetchColumn();
    };
    $cols = [
        ['diaries', 'category', "VARCHAR(50) NOT NULL DEFAULT 'Personal'"],
        ['diaries', 'is_draft', 'TINYINT(1) NOT NULL DEFAULT 0'],
        ['diaries', 'featured', 'TINYINT(1) NOT NULL DEFAULT 0'],
        ['comments', 'visitor_id', 'VARCHAR(190) NULL'],
        ['comments', 'author_name', 'VARCHAR(100) NULL'],
    ];
    foreach ($cols as [$t, $c, $def]) if (!$has($t, $c)) $pdo->exec("ALTER TABLE `$t` ADD COLUMN `$c` $def");
    $pdo->exec("CREATE TABLE IF NOT EXISTS diary_views (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, diary_id VARCHAR(100) NOT NULL, visitor_id VARCHAR(190) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id), INDEX idx_views_diary (diary_id), INDEX idx_views_created (created_at), CONSTRAINT fk_views_diary FOREIGN KEY (diary_id) REFERENCES diaries(id) ON DELETE CASCADE ON UPDATE CASCADE) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, ip VARCHAR(64) NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id), INDEX idx_login_ip (ip, created_at)) ENGINE=InnoDB");
    $pdo->exec("ALTER TABLE app_meta MODIFY v VARCHAR(255) NOT NULL");
    $pdo->exec("REPLACE INTO app_meta (k, v) VALUES ('schema', '3')");
}
try { ensureSchema($pdo); } catch (Throwable $e) { error_log('ensureSchema: ' . $e->getMessage()); }

// Until you set a password in config.php the editor stays open exactly like before.
function authRequired() { return !(ADMIN_PASSWORD_HASH === '' && ADMIN_PASSWORD === 'change-me-now'); }
function isAdmin() { return !authRequired() || !empty($_SESSION['admin']); }
function requireAdmin() {
    if (!isAdmin()) fail(401, 'Please log in to the editor.');
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') fail(403, 'Invalid request.');
}
function cleanImagePath($p) {
    $p = trim((string)$p);
    return preg_match('#^uploads/[A-Za-z0-9._-]{1,120}$#', $p) ? $p : null;
}
function bodyImages($body) {
    preg_match_all('#\[img:(uploads/[A-Za-z0-9._-]+)#', (string)$body, $m);
    return $m[1];
}

$action = $_GET['action'] ?? '';

function clampInt($value, $min, $max, $fallback) {
    $n = filter_var($value, FILTER_VALIDATE_INT);
    if ($n === false) return $fallback;
    return max($min, min($max, $n));
}

if ($action === 'getDiaries') {
    $all = isAdmin() && ($_GET['scope'] ?? '') === 'all';
    $where = $all ? '' : 'WHERE archived = 0 AND is_draft = 0';
    $diaries = $pdo->query("
        SELECT id, title, date_iso, teaser, body, archived, is_draft, featured, category,
               reactions, COALESCE(views, 0) AS views, created_at, updated_at
        FROM diaries $where ORDER BY date_iso DESC, created_at DESC
    ")->fetchAll();
    $commentStmt = $pdo->prepare("SELECT id, text, visitor_id, author_name, created_at FROM comments WHERE diary_id = ? ORDER BY created_at ASC");
    foreach ($diaries as &$diary) {
        $commentStmt->execute([$diary['id']]);
        $diary['comments'] = $commentStmt->fetchAll();
        if (!$all) foreach ($diary['comments'] as &$c) unset($c['visitor_id']);
        unset($c);
        $diary['archived'] = (bool)$diary['archived'];
        $diary['isDraft'] = (bool)$diary['is_draft'];
        $diary['featured'] = (bool)$diary['featured'];
        $diary['reactions'] = (int)$diary['reactions'];
        $diary['views'] = (int)$diary['views'];
        $diary['dateISO'] = $diary['date_iso'];
        unset($diary['date_iso'], $diary['is_draft']);
    }
    echo json_encode($diaries);
    exit;
}

function settingsTable($pdo) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS site_settings (k VARCHAR(50) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB");
}
function readSettings($pdo) {
    try { settingsTable($pdo); $out = []; foreach ($pdo->query("SELECT k, v FROM site_settings")->fetchAll() as $r) $out[$r['k']] = $r['v']; return $out; }
    catch (Throwable $e) { return []; }
}

if ($action === 'getSettings') {
    echo json_encode((object)readSettings($pdo));
    exit;
}

if ($action === 'saveSettings' || $action === 'resetSettings') {
    requireAdmin();
    settingsTable($pdo);
    if ($action === 'resetSettings') { $pdo->exec("DELETE FROM site_settings"); echo json_encode(['success' => true, 'settings' => (object)[]]); exit; }
    $in = json_decode(file_get_contents('php://input'), true) ?: [];
    $text = ['site_name' => 80, 'eyebrow' => 80, 'tagline' => 200, 'about_title' => 60, 'about_text' => 800, 'quote_text' => 200, 'hero_note' => 80, 'featured_note' => 120, 'signoff' => 80];
    $links = ['instagram', 'youtube', 'facebook'];
    $images = ['bg_photo', 'about_photo', 'featured_photo'];
    $colors = ['accent', 'page_color'];
    $set = $pdo->prepare("REPLACE INTO site_settings (k, v) VALUES (?, ?)");
    $del = $pdo->prepare("DELETE FROM site_settings WHERE k = ?");
    foreach ($in as $k => $v) {
        $v = trim((string)$v); $val = null;
        if (isset($text[$k])) $val = cutStr($v, 0, $text[$k]);
        elseif (in_array($k, $links, true)) { if ($v !== '' && !preg_match('#^https?://#i', $v)) fail(400, 'Links must start with http:// or https://'); $val = cutStr($v, 0, 255); }
        elseif (in_array($k, $images, true)) { if ($v !== '' && !cleanImagePath($v)) fail(400, 'Invalid image.'); $val = $v; }
        elseif (in_array($k, $colors, true)) { if ($v !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $v)) fail(400, 'Invalid colour.'); $val = $v; }
        elseif ($k === 'font') { $val = in_array($v, ['classic', 'modern', 'handwritten'], true) ? $v : ''; }
        elseif ($k === 'ornaments') { $val = $v === '0' ? '0' : ''; }
        else continue;
        if ($val === '' || $val === null) $del->execute([$k]); else $set->execute([$k, $val]);
    }
    echo json_encode(['success' => true, 'settings' => (object)readSettings($pdo)]);
    exit;
}

if ($action === 'clearDiaries') {
    requireAdmin();
    $bodies = $pdo->query("SELECT body FROM diaries")->fetchAll();
    foreach (['comments', 'reactions', 'diary_views'] as $t) { try { $pdo->exec("DELETE FROM `$t`"); } catch (Throwable $e) {} }
    $pdo->exec("DELETE FROM diaries");
    foreach ($bodies as $b) foreach (bodyImages($b['body']) as $img) { $p = cleanImagePath($img); if ($p && is_file(__DIR__ . '/' . $p)) @unlink(__DIR__ . '/' . $p); }
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'session') {
    echo json_encode(['admin' => isAdmin()]);
    exit;
}

if ($action === 'login') {
    $data = json_decode(file_get_contents('php://input'), true) ?: [];
    if (!authRequired()) { echo json_encode(['success' => true]); exit; }
    $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 64);
    $pdo->exec("DELETE FROM login_attempts WHERE created_at < (NOW() - INTERVAL 1 DAY)");
    $q = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND created_at > (NOW() - INTERVAL 15 MINUTE)");
    $q->execute([$ip]);
    if ((int)$q->fetchColumn() >= 5) fail(429, 'Too many attempts. Please wait 15 minutes.');
    if (ADMIN_PASSWORD_HASH === '' && ADMIN_PASSWORD === 'change-me-now') fail(500, 'Set your editor password in config.php first.');
    $u = (string)($data['username'] ?? ''); $p = (string)($data['password'] ?? '');
    $okPass = ADMIN_PASSWORD_HASH !== '' ? password_verify($p, ADMIN_PASSWORD_HASH) : hash_equals(ADMIN_PASSWORD, $p);
    if (!(hash_equals(ADMIN_USER, $u) && $okPass)) {
        $pdo->prepare("INSERT INTO login_attempts (ip) VALUES (?)")->execute([$ip]);
        usleep(600000);
        fail(401, 'Wrong username or password.');
    }
    session_regenerate_id(true);
    $_SESSION['admin'] = true;
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'logout') {
    $_SESSION = [];
    session_destroy();
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'saveDiary') {
    requireAdmin();
    $d = (json_decode(file_get_contents('php://input'), true) ?: [])['diary'] ?? null;
    if (!is_array($d)) fail(400, 'Invalid diary data');
    $title = trim((string)($d['title'] ?? '')); $date = (string)($d['dateISO'] ?? '');
    if ($title === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) fail(400, 'A title and a valid date are needed.');
    $id = preg_match('/^[A-Za-z0-9_-]{1,100}$/', (string)($d['id'] ?? '')) ? $d['id'] : 'd-' . bin2hex(random_bytes(6));
    $isDraft = !empty($d['isDraft']) ? 1 : 0;
    $featured = (!$isDraft && !empty($d['featured'])) ? 1 : 0;
    try {
        $pdo->beginTransaction();
        if ($featured) $pdo->prepare("UPDATE diaries SET featured = 0 WHERE id <> ?")->execute([$id]);
        $pdo->prepare("
            INSERT INTO diaries (id, title, date_iso, teaser, body, archived, is_draft, featured, category)
            VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?)
            ON DUPLICATE KEY UPDATE title=VALUES(title), date_iso=VALUES(date_iso), teaser=VALUES(teaser), body=VALUES(body),
              archived=0, is_draft=VALUES(is_draft), featured=VALUES(featured), category=VALUES(category),
              updated_at=CURRENT_TIMESTAMP
        ")->execute([$id, cutStr($title, 0, 255), $date, cutStr((string)($d['teaser'] ?? ''), 0, 500) ?: null,
                     (string)($d['body'] ?? ''), $isDraft, $featured, cutStr((string)($d['category'] ?? 'Personal'), 0, 50)]);
        $pdo->commit();
        echo json_encode(['success' => true, 'id' => $id]);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log($e->getMessage());
        fail(500, 'Failed to save the diary.');
    }
    exit;
}

if ($action === 'uploadImage') {
    requireAdmin();
    $f = $_FILES['image'] ?? null;
    if (!$f) fail(400, 'No photo received.');
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) fail(413, 'That photo is too large for this server.');
    if ($f['error'] !== UPLOAD_ERR_OK) fail(400, 'Upload failed. Please try again.');
    if ($f['size'] > 8 * 1024 * 1024) fail(413, 'Photo must be under 8 MB.');
    $info = @getimagesize($f['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($types[$info[2]]) || $info[0] < 1 || $info[1] < 1) fail(415, 'Please upload a JPG, PNG or WebP photo.');
    $ext = $types[$info[2]];
    $dir = __DIR__ . '/uploads';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = date('Ymd') . '-' . bin2hex(random_bytes(6)) . '.' . $ext;
    $dest = $dir . '/' . $name;
    $saved = false;
    if (function_exists('imagecreatefromjpeg')) {   // re-encode with GD: strips EXIF/GPS, caps size
        $img = $info[2] === IMAGETYPE_JPEG ? @imagecreatefromjpeg($f['tmp_name']) : ($info[2] === IMAGETYPE_PNG ? @imagecreatefrompng($f['tmp_name']) : (function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($f['tmp_name']) : false));
        if ($img) {
            if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
                $ex = @exif_read_data($f['tmp_name']); $o = $ex['Orientation'] ?? 1;
                $deg = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
                if ($deg) { $r = imagerotate($img, $deg, 0); if ($r) $img = $r; }
            }
            $w = imagesx($img); $h = imagesy($img); $max = 1800;
            if (max($w, $h) > $max) {
                $k = $max / max($w, $h);
                $res = imagescale($img, (int)round($w * $k), (int)round($h * $k));
                if ($res) $img = $res;
            }
            if ($ext === 'jpg') $saved = imagejpeg($img, $dest, 85);
            elseif ($ext === 'png') { imagesavealpha($img, true); $saved = imagepng($img, $dest, 7); }
            else $saved = imagewebp($img, $dest, 85);
        }
    }
    if (!$saved) $saved = move_uploaded_file($f['tmp_name'], $dest);
    if (!$saved) fail(500, 'Could not save the photo on the server.');
    echo json_encode(['success' => true, 'url' => 'uploads/' . $name]);
    exit;
}

if ($action === 'getMyReactions') {
    $visitorId = $_GET['visitor_id'] ?? '';
    $stmt = $pdo->prepare("SELECT diary_id FROM reactions WHERE visitor_id = ?");
    $stmt->execute([$visitorId]);
    $reactions = [];
    foreach ($stmt->fetchAll() as $row) $reactions[$row['diary_id']] = true;
    echo json_encode($reactions);
    exit;
}

if ($action === 'toggleReaction') {
    $data = json_decode(file_get_contents('php://input'), true);
    $diaryId = $data['diary_id'] ?? '';
    $visitorId = $data['visitor_id'] ?? '';

    if (!$diaryId || !$visitorId) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing reaction data']);
        exit;
    }

    try {
        $pdo->beginTransaction();
        $check = $pdo->prepare("SELECT 1 FROM reactions WHERE diary_id = ? AND visitor_id = ?");
        $check->execute([$diaryId, $visitorId]);

        if ($check->fetch()) {
            $stmt = $pdo->prepare("DELETE FROM reactions WHERE diary_id = ? AND visitor_id = ?");
            $stmt->execute([$diaryId, $visitorId]);
            $stmt = $pdo->prepare("UPDATE diaries SET reactions = GREATEST(reactions - 1, 0) WHERE id = ?");
            $stmt->execute([$diaryId]);
            $reacted = false;
        } else {
            $stmt = $pdo->prepare("INSERT INTO reactions (diary_id, visitor_id) VALUES (?, ?)");
            $stmt->execute([$diaryId, $visitorId]);
            $stmt = $pdo->prepare("UPDATE diaries SET reactions = reactions + 1 WHERE id = ?");
            $stmt->execute([$diaryId]);
            $reacted = true;
        }

        $stmt = $pdo->prepare("SELECT reactions FROM diaries WHERE id = ?");
        $stmt->execute([$diaryId]);
        $reactions = (int)$stmt->fetchColumn();
        $pdo->commit();
        echo json_encode(['success' => true, 'reacted' => $reacted, 'reactions' => $reactions]);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['error' => 'Failed to toggle reaction', 'detail' => $e->getMessage()]);
    }
    exit;
}

if ($action === 'addComment') {
    $data = json_decode(file_get_contents('php://input'), true);
    $diaryId = $data['diary_id'] ?? '';
    $text = trim($data['text'] ?? '');
    $visitorId = trim($data['visitor_id'] ?? '');
    $authorName = trim($data['author_name'] ?? '');

    if (!$diaryId || !$text) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing comment data']);
        exit;
    }

    $text = cutStr($text, 0, 2000); $authorName = cutStr($authorName, 0, 100);
    $ex = $pdo->prepare("SELECT 1 FROM diaries WHERE id = ? AND archived = 0 AND is_draft = 0");
    $ex->execute([$diaryId]);
    if (!$ex->fetch()) fail(404, 'Diary not found.');
    if ($visitorId) {
        $t = $pdo->prepare("SELECT 1 FROM comments WHERE visitor_id = ? AND created_at > (NOW() - INTERVAL 10 SECOND)");
        $t->execute([$visitorId]);
        if ($t->fetch()) fail(429, 'Please wait a few seconds before posting again.');
    }
    $stmt = $pdo->prepare("INSERT INTO comments (diary_id, text, visitor_id, author_name) VALUES (?, ?, ?, ?)");
    $stmt->execute([$diaryId, $text, $visitorId ?: null, $authorName ?: null]);
    echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
    exit;
}

if ($action === 'deleteComment') {
    requireAdmin();
    $data = json_decode(file_get_contents('php://input'), true);
    $commentId = (int)($data['comment_id'] ?? 0);
    if (!$commentId) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing comment_id']);
        exit;
    }
    $stmt = $pdo->prepare("DELETE FROM comments WHERE id = ?");
    $stmt->execute([$commentId]);
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'getYears') {
    $stmt = $pdo->query("
        SELECT DISTINCT YEAR(date_iso) AS year
        FROM diaries
        WHERE archived = 0 AND is_draft = 0
        ORDER BY year DESC
    ");
    echo json_encode($stmt->fetchAll());
    exit;
}

if ($action === 'recordView') {
    $diaryId = $_GET['diary_id'] ?? '';
    $visitorId = $_GET['visitor_id'] ?? '';
    if (!$diaryId) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing diary_id']);
        exit;
    }

    // The owner reading her own site (once a password is set) is not a "reader".
    if (authRequired() && !empty($_SESSION['admin'])) { echo json_encode(['success' => true, 'counted' => false]); exit; }
    $visitorId = substr((string)$visitorId, 0, 190);

    try {
        // Same visitor + same diary within 30 minutes counts once (stops refresh-spam).
        if ($visitorId !== '') {
            $seen = $pdo->prepare("SELECT 1 FROM diary_views WHERE diary_id = ? AND visitor_id = ? AND created_at > (NOW() - INTERVAL 30 MINUTE) LIMIT 1");
            $seen->execute([$diaryId, $visitorId]);
            if ($seen->fetch()) { echo json_encode(['success' => true, 'counted' => false]); exit; }
        }
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("UPDATE diaries SET views = COALESCE(views, 0) + 1 WHERE id = ? AND archived = 0 AND is_draft = 0");
        $stmt->execute([$diaryId]);
        if ($stmt->rowCount() === 0) {   // unknown, draft or archived diary: nothing to count
            $pdo->rollBack();
            echo json_encode(['success' => true, 'counted' => false]);
            exit;
        }
        $pdo->prepare("INSERT INTO diary_views (diary_id, visitor_id) VALUES (?, ?)")->execute([$diaryId, $visitorId ?: null]);
        $pdo->commit();
        echo json_encode(['success' => true, 'counted' => true]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log($e->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Failed to record view']);
    }
    exit;
}

if ($action === 'updateArchive') {
    requireAdmin();
    $data = json_decode(file_get_contents('php://input'), true);
    $diaryId = (string)($data['diary_id'] ?? '');
    $archived = !empty($data['archived']) ? 1 : 0;
    if ($diaryId === '') {
        http_response_code(400);
        echo json_encode(['error' => 'Missing diary_id']);
        exit;
    }
    $stmt = $pdo->prepare("UPDATE diaries SET archived = ?, is_draft = CASE WHEN ? = 1 THEN 0 ELSE is_draft END, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
    $stmt->execute([$archived, $archived, $diaryId]);
    echo json_encode(['success' => true, 'archived' => (bool)$archived]);
    exit;
}

if ($action === 'deleteDiary') {
    requireAdmin();
    $data = json_decode(file_get_contents('php://input'), true);
    $diaryId = (string)($data['diary_id'] ?? '');
    if ($diaryId === '') {
        http_response_code(400);
        echo json_encode(['error' => 'Missing diary_id']);
        exit;
    }
    try {
        $row = $pdo->prepare("SELECT body FROM diaries WHERE id = ? AND archived = 1");
        $row->execute([$diaryId]);
        $old = $row->fetch();
        $stmt = $pdo->prepare("DELETE FROM diaries WHERE id = ? AND archived = 1");
        $stmt->execute([$diaryId]);
        if ($stmt->rowCount() === 0) {
            http_response_code(404);
            echo json_encode(['error' => 'Diary not found or not archived']);
            exit;
        }
        if ($old) foreach (bodyImages($old['body']) as $img) {
            $path = cleanImagePath($img);
            if ($path && is_file(__DIR__ . '/' . $path)) @unlink(__DIR__ . '/' . $path);
        }
        echo json_encode(['success' => true, 'deleted' => $diaryId]);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to permanently delete diary', 'detail' => $e->getMessage()]);
    }
    exit;
}

if ($action === 'getStats') {
    requireAdmin();
    try {
        $totals = $pdo->query("
            SELECT COUNT(*) AS total_diaries,
                   COALESCE(SUM(COALESCE(views, 0)), 0) AS total_views,
                   COALESCE(SUM(COALESCE(reactions, 0)), 0) AS total_reactions
            FROM diaries WHERE archived = 0 AND is_draft = 0
        ")->fetch();

        $totalComments = (int)$pdo->query("
            SELECT COUNT(*) FROM comments c
            INNER JOIN diaries d ON d.id = c.diary_id
            WHERE d.archived = 0 AND d.is_draft = 0
        ")->fetchColumn();

        $mostRead = $pdo->query("
            SELECT id, title, COALESCE(views, 0) AS views
            FROM diaries WHERE archived = 0 AND is_draft = 0
            ORDER BY COALESCE(views, 0) DESC, date_iso DESC LIMIT 1
        ")->fetch();

        $mostReadPercent = 0;
        if ($mostRead && (int)$totals['total_views'] > 0) {
            $mostReadPercent = round(((int)$mostRead['views'] / (int)$totals['total_views']) * 100);
        }

        echo json_encode([
            'success' => true,
            'total_diaries' => (int)$totals['total_diaries'],
            'total_views' => (int)$totals['total_views'],
            'total_reactions' => (int)$totals['total_reactions'],
            'total_comments' => $totalComments,
            'most_read' => $mostRead ?: null,
            'most_read_percent' => $mostReadPercent
        ]);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to load statistics', 'detail' => $e->getMessage()]);
    }
    exit;
}

if ($action === 'getAnalytics') {
    requireAdmin();
    $days = clampInt($_GET['days'] ?? 7, 7, 30, 7);
    // Use the database's own "today" so the day buckets always match the stored timestamps.
    $today = (string)$pdo->query("SELECT CURDATE()")->fetchColumn();
    $start = new DateTime($today);
    $start->modify('-' . ($days - 1) . ' days');
    $startSql = $start->format('Y-m-d 00:00:00');

    $rows = [];
    for ($i = 0; $i < $days; $i++) {
        $d = clone $start;
        $d->modify("+$i days");
        $key = $d->format('Y-m-d');
        $rows[$key] = ['date' => $key, 'views' => 0, 'reactions' => 0, 'comments' => 0];
    }

    $queries = [
        'views' => "SELECT DATE(v.created_at) AS day, COUNT(*) AS total FROM diary_views v INNER JOIN diaries d ON d.id=v.diary_id WHERE v.created_at >= ? AND d.archived=0 AND d.is_draft=0 GROUP BY DATE(v.created_at)",
        'reactions' => "SELECT DATE(r.created_at) AS day, COUNT(*) AS total FROM reactions r INNER JOIN diaries d ON d.id=r.diary_id WHERE r.created_at >= ? AND d.archived=0 AND d.is_draft=0 GROUP BY DATE(r.created_at)",
        'comments' => "SELECT DATE(c.created_at) AS day, COUNT(*) AS total FROM comments c INNER JOIN diaries d ON d.id=c.diary_id WHERE c.created_at >= ? AND d.archived=0 AND d.is_draft=0 GROUP BY DATE(c.created_at)"
    ];
    foreach ($queries as $metric => $sql) {
        try {   // one missing table/column must not take the whole report down
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$startSql]);
            foreach ($stmt->fetchAll() as $r) {
                $day = substr((string)$r['day'], 0, 10);
                if (isset($rows[$day])) $rows[$day][$metric] = (int)$r['total'];
            }
        } catch (Throwable $e) { error_log("getAnalytics $metric: " . $e->getMessage()); }
    }

    echo json_encode(['success' => true, 'days' => $days, 'series' => array_values($rows)]);
    exit;
}

if ($action === 'getActivity') {
    requireAdmin();
    $type = $_GET['type'] ?? 'all';
    $limit = clampInt($_GET['limit'] ?? 20, 1, 50, 20);
    $items = [];

    if ($type === 'reactions' || $type === 'all') {
        $stmt = $pdo->prepare("
            SELECT 'reaction' AS type, NULL AS comment_id, r.diary_id, d.title AS diary_title,
                   r.visitor_id, NULL AS author_name, NULL AS text, r.created_at
            FROM reactions r INNER JOIN diaries d ON d.id = r.diary_id
            WHERE d.archived = 0 AND d.is_draft = 0
            ORDER BY r.created_at DESC LIMIT $limit
        ");
        $stmt->execute();
        $items = array_merge($items, $stmt->fetchAll());
    }

    if ($type === 'comments' || $type === 'all') {
        $stmt = $pdo->prepare("
            SELECT 'comment' AS type, c.id AS comment_id, c.diary_id, d.title AS diary_title,
                   c.visitor_id, c.author_name, c.text, c.created_at
            FROM comments c INNER JOIN diaries d ON d.id = c.diary_id
            WHERE d.archived = 0 AND d.is_draft = 0
            ORDER BY c.created_at DESC LIMIT $limit
        ");
        $stmt->execute();
        $items = array_merge($items, $stmt->fetchAll());
    }

    usort($items, function($a, $b) { return strcmp($b['created_at'], $a['created_at']); });
    $items = array_slice($items, 0, $limit);
    echo json_encode(['success' => true, 'items' => $items]);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Invalid action']);
?>

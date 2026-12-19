<?php
/* =========================================================
   MERIDIAN & STONE — api/index.php (v5 hardened)
   Requires: config.php, MySQL per setup.sql + upgrade-v5.sql
   Auth:     HMAC-signed bearer tokens with revocation
   Mail:     Resend if RESEND_KEY set, else PHP mail()
   ========================================================= */

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');   // NEVER '1' in production
ini_set('log_errors', '1');

$CONFIG = require __DIR__ . '/config.php';
date_default_timezone_set($CONFIG['timezone'] ?? 'UTC');

/* ---------- Request identity (for tracing) ---------- */
$GLOBALS['REQ_ID'] = $_SERVER['HTTP_X_REQUEST_ID'] ?? bin2hex(random_bytes(8));
header('X-Request-Id: ' . $GLOBALS['REQ_ID']);

/* ---------- Security headers (API responses) ---------- */
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
if (!empty($_SERVER['HTTPS'])) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

/* ---------- CORS ---------- */
$origin  = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = $CONFIG['allowed_origins'] ?? [];
if ($origin && in_array($origin, $allowed, true)) {
    header("Access-Control-Allow-Origin: $origin");
    header('Vary: Origin');
}
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Authorization, Content-Type, X-Request-Id');
header('Access-Control-Max-Age: 86400');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

/* ---------- Logging ---------- */
function log_json(string $level, string $msg, array $ctx = []): void {
    $entry = [
        'ts'     => date('c'),
        'level'  => $level,
        'msg'    => $msg,
        'req'    => $GLOBALS['REQ_ID'] ?? null,
        'path'   => $_SERVER['REQUEST_URI'] ?? null,
        'method' => $_SERVER['REQUEST_METHOD'] ?? null,
    ] + $ctx;
    error_log(json_encode($entry, JSON_UNESCAPED_SLASHES));
}

/* ---------- JSON response helper ---------- */
function json(int $status, $data): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    if ($status >= 400 && is_array($data) && !isset($data['requestId'])) {
        $data['requestId'] = $GLOBALS['REQ_ID'] ?? null;
    }
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}
function body(): array {
    $raw = file_get_contents('php://input');
    if ($raw === '' || $raw === false) return [];
    $d = json_decode($raw, true);
    return is_array($d) ? $d : [];
}

/* ---------- Database ---------- */
function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    global $CONFIG;
    $dsn = "mysql:host={$CONFIG['db_host']};dbname={$CONFIG['db_name']};charset=utf8mb4";
    try {
        $pdo = new PDO($dsn, $CONFIG['db_user'], $CONFIG['db_pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (Throwable $e) {
        log_json('error', 'db_connect_failed', ['err' => $e->getMessage()]);
        json(500, ['error' => 'service_unavailable',
                   'message' => 'Database temporarily unavailable.']);
    }
    return $pdo;
}

/* ---------- Token signing / verification ---------- */
function b64url(string $s): string       { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function b64url_dec(string $s): string   { return base64_decode(strtr($s, '-_', '+/')); }

function sign_token(array $payload): string {
    global $CONFIG;
    $payload['exp'] = time() + 86400 * 7;
    $body = b64url(json_encode($payload));
    $sig  = b64url(hash_hmac('sha256', $body, $CONFIG['jwt_secret'], true));
    return $body . '.' . $sig;
}
function verify_token(string $token): ?array {
    global $CONFIG;
    $parts = explode('.', $token);
    if (count($parts) !== 2) return null;
    [$body, $sig] = $parts;
    $want = b64url(hash_hmac('sha256', $body, $CONFIG['jwt_secret'], true));
    if (!hash_equals($want, $sig)) return null;
    $data = json_decode(b64url_dec($body), true);
    if (!is_array($data) || ($data['exp'] ?? 0) < time()) return null;
    return $data;
}
function bearer(): ?string {
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (preg_match('/^Bearer\s+(.+)$/i', $h, $m)) return trim($m[1]);
    return null;
}
function require_admin(): array {
    $tok = bearer();
    if (!$tok) json(401, ['error' => 'no_token']);
    $data = verify_token($tok);
    if (!$data) json(401, ['error' => 'invalid_token']);
    $stmt = db()->prepare(
        'SELECT id, email, name, role, active, token_version FROM admins WHERE id = ? LIMIT 1');
    $stmt->execute([$data['id'] ?? 0]);
    $u = $stmt->fetch();
    if (!$u || !(int)$u['active']) json(401, ['error' => 'no_account']);
    // Revocation: token must carry the current token_version.
    if ((int)($u['token_version'] ?? 0) !== (int)($data['tv'] ?? 0)) {
        json(401, ['error' => 'token_revoked']);
    }
    return $u;
}
function perms_for(string $role): array {
    return match ($role) {
        'super_admin' => ['*'],
        'manager'     => ['properties','agents','journal','viewings','submissions','enquiries','subscribers','offers','chat','content','deploy','account','dashboard'],
        'agent'       => ['properties','viewings','enquiries','offers','chat','account','dashboard'],
        'reception'   => ['viewings','enquiries','chat','account','dashboard'],
        'marketing'   => ['journal','agents','subscribers','content','account','dashboard'],
        default       => ['account','dashboard'],
    };
}

/* ---------- Rate limiting (DB-backed) ---------- */
function client_ip(): string {
    // Trust X-Forwarded-For only when you're behind a known proxy.
    // On shared PHP hosting, REMOTE_ADDR is correct. If on Cloudflare/Vercel/Render,
    // uncomment the header line appropriate for your platform.
    // return explode(',', $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '')[0];
    // return explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '')[0];
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}
function rate_limit(string $bucket, int $max, int $windowSeconds): void {
    $ip = client_ip();
    try {
        $pdo = db();
        // Occasional cleanup of expired rows (1 in 100 requests).
        if (random_int(1, 100) === 1) {
            $pdo->prepare('DELETE FROM rate_limits WHERE window_start < DATE_SUB(NOW(), INTERVAL ? SECOND)')
                ->execute([$windowSeconds * 2]);
        }
        $pdo->prepare(
            'INSERT INTO rate_limits (bucket, ip, hits, window_start)
             VALUES (?, ?, 1, NOW())
             ON DUPLICATE KEY UPDATE
               hits = IF(window_start < DATE_SUB(NOW(), INTERVAL ? SECOND), 1, hits + 1),
               window_start = IF(window_start < DATE_SUB(NOW(), INTERVAL ? SECOND), NOW(), window_start)'
        )->execute([$bucket, $ip, $windowSeconds, $windowSeconds]);

        $row = $pdo->prepare('SELECT hits FROM rate_limits WHERE bucket = ? AND ip = ?');
        $row->execute([$bucket, $ip]);
        $hits = (int)($row->fetchColumn() ?: 0);
        if ($hits > $max) {
            header('Retry-After: ' . $windowSeconds);
            log_json('warn', 'rate_limited', ['bucket' => $bucket, 'ip' => $ip, 'hits' => $hits]);
            json(429, ['error' => 'rate_limit',
                       'message' => 'Too many requests. Please try again shortly.']);
        }
    } catch (Throwable $e) {
        // Fail open: a broken rate-limit table must not take down the API.
        log_json('warn', 'rate_limit_error', ['err' => $e->getMessage()]);
    }
}

/* ---------- Mail ---------- */
function sanitize_email_header(string $s): string {
    return trim(preg_replace('/[\r\n]+/', ' ', $s));
}
function sendMail(string $to, string $subject, string $text, string $replyTo = ''): string {
    global $CONFIG;
    // Reject obviously invalid addresses before doing anything.
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        log_json('warn', 'mail_invalid_to', ['to' => $to]);
        return 'invalid';
    }
    $from    = sanitize_email_header($CONFIG['mail']['from'] ?? 'Meridian & Stone <no-reply@localhost>');
    $rt      = sanitize_email_header($replyTo ?: ($CONFIG['mail']['reply_to'] ?? ''));
    $subject = sanitize_email_header($subject);

    $key = trim((string)($CONFIG['mail']['resend_key'] ?? ''));
    if ($key !== '' && function_exists('curl_init')) {
        $ch = curl_init('https://api.resend.com/emails');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $key, 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode([
                'from' => $from, 'to' => [$to], 'subject' => $subject, 'text' => $text,
                'reply_to' => $rt ?: null,
            ]),
            CURLOPT_TIMEOUT        => 10,
        ]);
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ($code >= 200 && $code < 300) ? 'sent' : 'failed';
    }

    // PHP mail() fallback — sanitize headers to prevent injection.
    $headers  = "From: $from\r\n";
    if ($rt) $headers .= "Reply-To: $rt\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $headers .= "X-Mailer: PHP/" . phpversion() . "\r\n";
    $env = preg_match('/<([^>]+)>/', $from, $m) ? sanitize_email_header($m[1]) : sanitize_email_header($from);
    $ok = @mail($to, $subject, $text, $headers, '-f' . $env);
    return $ok ? 'sent' : 'failed';
}

/* ---------- Audit log ---------- */
function log_activity(string $actor, string $action, string $entity, ?int $entityId = null): void {
    try {
        db()->prepare('INSERT INTO activity_log (actor, action, entity, entity_id) VALUES (?,?,?,?)')
            ->execute([$actor, $action, $entity, $entityId]);
    } catch (Throwable $e) {
        log_json('warn', 'activity_log_failed', ['err' => $e->getMessage()]);
    }
}
function log_email(?int $viewingId, string $to, string $subject, string $status): void {
    try {
        db()->prepare('INSERT INTO email_log (viewing_id, to_email, subject, status) VALUES (?,?,?,?)')
            ->execute([$viewingId, $to, $subject, $status]);
    } catch (Throwable $e) {
        log_json('warn', 'email_log_failed', ['err' => $e->getMessage()]);
    }
}

/* ---------- Misc ---------- */
function property_id_from_ref(string $ref): ?int {
    if ($ref === '') return null;
    $s = db()->prepare('SELECT id FROM properties WHERE ref = ? LIMIT 1');
    $s->execute([$ref]);
    $v = $s->fetchColumn();
    return $v ? (int)$v : null;
}

/* =========================================================
   ROUTING
   ========================================================= */
try {

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path   = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (str_starts_with($path, '/api')) $path = substr($path, 4);
$path = rtrim($path, '/');
if ($path === '') $path = '/';

/* Reject absurd payloads before decoding (protects submissions/photos). */
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 6 * 1024 * 1024) {
    json(413, ['error' => 'payload_too_large']);
}

/* ---------- Health ---------- */
if ($path === '/' && $method === 'GET')
    json(200, ['ok' => true, 'service' => 'meridian-api', 'time' => date('c')]);

if ($path === '/health' && $method === 'GET') {
    try { db()->query('SELECT 1'); json(200, ['ok' => true, 'db' => 'up']); }
    catch (Throwable $e) {
        log_json('error', 'health_db_down', ['err' => $e->getMessage()]);
        json(500, ['ok' => false, 'db' => 'down']);
    }
}

/* ---------- Login ---------- */
if ($path === '/login' && $method === 'POST') {
    rate_limit('login', 10, 15 * 60);      // 10 attempts per 15 min per IP
    $b     = body();
    $email = trim((string)($b['email'] ?? ''));
    $pass  = (string)($b['password'] ?? '');
    $stmt  = db()->prepare(
        'SELECT id, email, name, password_hash, role, active, token_version
         FROM admins WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $u = $stmt->fetch();
    if (!$u || !(int)$u['active'] || !password_verify($pass, $u['password_hash']))
        json(401, ['error' => 'invalid_credentials']);
    $token = sign_token([
        'id'   => (int)$u['id'],
        'role' => $u['role'],
        'tv'   => (int)($u['token_version'] ?? 0),
    ]);
    log_activity('admin', 'login', 'session', (int)$u['id']);
    json(200, ['token' => $token]);
}

/* ---------- Me ---------- */
if ($path === '/me' && $method === 'GET') {
    $me = require_admin();
    json(200, [
        'id'    => (int)$me['id'],
        'email' => $me['email'],
        'name'  => $me['name'],
        'role'  => $me['role'],
        'perms' => perms_for($me['role']),
    ]);
}

/* ---------- Change password (bumps token_version → revokes old tokens) ---------- */
if ($path === '/account/password' && $method === 'POST') {
    $me  = require_admin();
    $b   = body();
    $cur = (string)($b['current'] ?? '');
    $new = (string)($b['new'] ?? '');
    if (strlen($new) < 10) json(400, ['error' => 'password_too_short']);
    $stmt = db()->prepare('SELECT password_hash FROM admins WHERE id = ?');
    $stmt->execute([$me['id']]);
    $row = $stmt->fetch();
    if (!$row || !password_verify($cur, $row['password_hash']))
        json(401, ['error' => 'wrong_password']);
    db()->prepare(
        'UPDATE admins SET password_hash = ?, token_version = token_version + 1 WHERE id = ?'
    )->execute([password_hash($new, PASSWORD_DEFAULT), (int)$me['id']]);
    log_activity('admin', 'password-changed', 'account', (int)$me['id']);
    // Re-issue a fresh token so the current session keeps working.
    $fresh = sign_token([
        'id'   => (int)$me['id'],
        'role' => $me['role'],
        'tv'   => (int)$me['token_version'] + 1,
    ]);
    json(200, ['ok' => true, 'token' => $fresh]);
}

/* ---------- Forgot / reset ---------- */
if ($path === '/forgot' && $method === 'POST') {
    rate_limit('forgot', 5, 15 * 60);
    $b     = body();
    $email = trim((string)($b['email'] ?? ''));
    $stmt  = db()->prepare('SELECT id FROM admins WHERE email = ? AND active = 1 LIMIT 1');
    $stmt->execute([$email]);
    $row = $stmt->fetch();
    if ($row) {
        $token = bin2hex(random_bytes(24));
        db()->prepare(
            'UPDATE admins SET reset_hash = ?, reset_expires = DATE_ADD(NOW(), INTERVAL 2 DAY) WHERE id = ?'
        )->execute([hash('sha256', $token), (int)$row['id']]);
        $url = ($CONFIG['admin_url'] ?? '') . '?reset=' . $token;
        sendMail($email, 'Meridian & Stone — password reset',
            "Someone asked to reset the password for your Meridian & Stone account.\n\n"
          . "If that was you, open this link within 48 hours:\n\n$url\n\n"
          . "If not, you can ignore this email.\n");
    }
    // Same reply whether or not the email exists (prevents enumeration).
    json(200, ['ok' => true]);
}

if ($path === '/reset' && $method === 'POST') {
    $b     = body();
    $token = (string)($b['token'] ?? '');
    $new   = (string)($b['password'] ?? '');
    if (strlen($new) < 10) json(400, ['error' => 'password_too_short']);
    $stmt = db()->prepare(
        'SELECT id FROM admins WHERE reset_hash = ? AND reset_expires > NOW() LIMIT 1');
    $stmt->execute([hash('sha256', $token)]);
    $row = $stmt->fetch();
    if (!$row) json(400, ['error' => 'invalid_or_expired_token']);
    db()->prepare(
        'UPDATE admins SET password_hash = ?, reset_hash = NULL, reset_expires = NULL,
                           token_version = token_version + 1
         WHERE id = ?'
    )->execute([password_hash($new, PASSWORD_DEFAULT), (int)$row['id']]);
    log_activity('admin', 'password-reset', 'account', (int)$row['id']);
    json(200, ['ok' => true]);
}

/* =========================================================
   PUBLIC ENDPOINTS
   ========================================================= */

if ($path === '/public/site' && $method === 'GET') {
    $out = [];
    foreach (db()->query('SELECT k, v FROM site')->fetchAll() as $r) $out[$r['k']] = $r['v'];
    json(200, $out);
}

if ($path === '/public/properties' && $method === 'GET') {
    $sql = "SELECT ref AS id, title, type, city, region, price, beds, baths,
                   size_sqft, year_built, tag, map_query, images, amenities, description, agent
            FROM properties
            WHERE status NOT IN ('draft','archived')
            ORDER BY FIELD(status,'available','under offer','sold'), price DESC";
    $rows = db()->query($sql)->fetchAll();
    foreach ($rows as &$r) {
        $r['images']    = $r['images']    ? json_decode($r['images'], true)    : [];
        $r['amenities'] = $r['amenities'] ? json_decode($r['amenities'], true) : [];
        $r['price'] = (int)$r['price'];
        $r['beds']  = (int)$r['beds'];
        $r['baths'] = (int)$r['baths'];
        $r['size']  = (int)$r['size_sqft'];  unset($r['size_sqft']);
        $r['year']  = (int)$r['year_built']; unset($r['year_built']);
        $r['lat']   = $r['map_query'];       unset($r['map_query']);
    }
    json(200, $rows);
}

if ($path === '/public/favorites' && $method === 'POST') {
    rate_limit('favorites', 120, 15 * 60);
    $b     = body();
    $vid   = trim((string)($b['visitor_id'] ?? ''));
    $ref   = trim((string)($b['property_ref'] ?? ''));
    $saved = !empty($b['saved']);
    if ($vid === '' || $ref === '') json(400, ['error' => 'missing_fields']);
    if ($saved) {
        $title = trim((string)($b['property_title'] ?? ''));
        if ($title === '') {
            $p = db()->prepare('SELECT title FROM properties WHERE ref = ? LIMIT 1');
            $p->execute([$ref]);
            $title = (string)($p->fetchColumn() ?: '');
        }
        db()->prepare('INSERT IGNORE INTO favorites (visitor_id, property_ref, property_title) VALUES (?,?,?)')
            ->execute([$vid, $ref, $title]);
    } else {
        db()->prepare('DELETE FROM favorites WHERE visitor_id = ? AND property_ref = ?')
            ->execute([$vid, $ref]);
    }
    log_activity('website', $saved ? 'favorite' : 'unfavorite', 'property');
    json(200, ['ok' => true]);
}

if ($path === '/public/viewings' && $method === 'POST') {
    rate_limit('viewings', 10, 15 * 60);
    $b     = body();
    $name  = trim((string)($b['name'] ?? ''));
    $email = trim((string)($b['email'] ?? ''));
    if ($name === '' || $email === '') json(400, ['error' => 'missing_fields']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json(400, ['error' => 'invalid_email']);

    $ref   = trim((string)($b['property_ref'] ?? ''));
    $pid   = property_id_from_ref($ref);
    $title = trim((string)($b['property_title'] ?? ''));

    db()->prepare(
        'INSERT INTO viewings
         (name,email,phone,property_id,property_title,preferred_date,preferred_time,message,status)
         VALUES (?,?,?,?,?,?,?,?,?)'
    )->execute([
        $name, $email,
        trim((string)($b['phone'] ?? '')),
        $pid, $title,
        $b['preferred_date'] ?? null,
        $b['preferred_time'] ?? null,
        trim((string)($b['message'] ?? '')),
        'pending',
    ]);
    $id = (int)db()->lastInsertId();
    log_activity('website', 'viewing', 'viewing', $id);

    $to = $CONFIG['notify_email'] ?? '';
    if ($to) {
        $subject = 'New viewing request — ' . ($title ?: 'General');
        $text = "Name: $name\nEmail: $email\nPhone: " . ($b['phone'] ?? '') .
                "\nProperty: $title\nDate: " . ($b['preferred_date'] ?? '') .
                " at " . ($b['preferred_time'] ?? '') .
                "\n\n" . ($b['message'] ?? '') .
                "\n\nOpen the portal: " . ($CONFIG['admin_url'] ?? '');
        log_email($id, $to, $subject, sendMail($to, $subject, $text, $email));
    }
    json(200, ['ok' => true]);
}

if ($path === '/public/submissions' && $method === 'POST') {
    rate_limit('submissions', 5, 15 * 60);
    $b     = body();
    $email = trim((string)($b['email'] ?? ''));
    $title = trim((string)($b['property_title'] ?? ''));
    if ($email === '' || $title === '') json(400, ['error' => 'missing_fields']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json(400, ['error' => 'invalid_email']);

    $images = $b['images'] ?? [];
    if (!is_array($images)) $images = [];
    $images = array_slice($images, 0, 6);           // cap count
    $total  = 0;
    foreach ($images as $img) {
        if (is_string($img) && (str_starts_with($img, 'data:image/') || str_starts_with($img, 'https://'))) {
            $total += strlen($img);
        }
    }
    if ($total > 5 * 1024 * 1024) json(413, ['error' => 'images_too_large']);

    db()->prepare(
        'INSERT INTO submissions
         (owner_name,email,property_title,location,asking_price,type,beds,baths,size_sqft,description,images,status)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
    )->execute([
        trim((string)($b['owner_name'] ?? '')),
        $email, $title,
        trim((string)($b['location'] ?? '')),
        (float)($b['asking_price'] ?? 0),
        trim((string)($b['type'] ?? '')),
        (int)($b['beds'] ?? 0),
        (int)($b['baths'] ?? 0),
        (int)($b['size_sqft'] ?? 0),
        trim((string)($b['description'] ?? '')),
        json_encode($images),
        'pending',
    ]);
    $id = (int)db()->lastInsertId();
    log_activity('website', 'submission', 'submission', $id);

    $to = $CONFIG['notify_email'] ?? '';
    if ($to) {
        $subject = "New property submission — $title";
        $text = "From: " . ($b['owner_name'] ?? '') . " <$email>\nLocation: " . ($b['location'] ?? '') .
                "\nAsking: " . ($b['asking_price'] ?? '') . "\n\n" . ($b['description'] ?? '') .
                "\n\nReview in the portal: " . ($CONFIG['admin_url'] ?? '');
        log_email(null, $to, $subject, sendMail($to, $subject, $text, $email));
    }
    json(200, ['ok' => true]);
}

if ($path === '/public/enquiries' && $method === 'POST') {
    rate_limit('enquiries', 10, 15 * 60);
    $b     = body();
    $email = trim((string)($b['email'] ?? ''));
    $msg   = trim((string)($b['message'] ?? ''));
    if ($email === '' || $msg === '') json(400, ['error' => 'missing_fields']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json(400, ['error' => 'invalid_email']);
    if (strlen($msg) > 5000) json(400, ['error' => 'message_too_long']);
    $name = trim((string)($b['name'] ?? ''));

    db()->prepare('INSERT INTO enquiries (name,email,message,status) VALUES (?,?,?,?)')
        ->execute([$name, $email, $msg, 'new']);
    $id = (int)db()->lastInsertId();
    log_activity('website', 'enquiry', 'enquiry', $id);

    $to = $CONFIG['notify_email'] ?? '';
    if ($to) {
        $subject = 'New enquiry from ' . ($name ?: 'website visitor');
        $text = "Name: $name\nEmail: $email\n\n$msg\n";
        log_email(null, $to, $subject, sendMail($to, $subject, $text, $email));
    }
    json(200, ['ok' => true]);
}

if ($path === '/public/subscribers' && $method === 'POST') {
    rate_limit('subscribers', 10, 15 * 60);
    $b     = body();
    $email = trim((string)($b['email'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json(400, ['error' => 'invalid_email']);
    db()->prepare('INSERT IGNORE INTO subscribers (email) VALUES (?)')->execute([$email]);
    log_activity('website', 'subscribe', 'subscriber');
    json(200, ['ok' => true]);
}

/* ---- Public chat ---- */
if ($path === '/public/chat' && $method === 'POST') {
    rate_limit('chat_start', 10, 15 * 60);
    $b     = body();
    $name  = trim((string)($b['name'] ?? ''));
    $email = trim((string)($b['email'] ?? ''));
    $msg   = trim((string)($b['message'] ?? ''));
    if ($name === '' || $email === '' || $msg === '') json(400, ['error' => 'missing_fields']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json(400, ['error' => 'invalid_email']);
    if (strlen($msg) > 4000) json(400, ['error' => 'message_too_long']);

    $token = bin2hex(random_bytes(16));
    db()->prepare(
        'INSERT INTO chat_threads
         (token,name,email,property_ref,property_title,admin_unread,last_message_at)
         VALUES (?,?,?,?,?,1,NOW())'
    )->execute([
        $token, $name, $email,
        trim((string)($b['property_ref'] ?? '')),
        trim((string)($b['property_title'] ?? '')),
    ]);
    $tid = (int)db()->lastInsertId();
    db()->prepare('INSERT INTO chat_messages (thread_id,sender,body) VALUES (?,?,?)')
        ->execute([$tid, 'visitor', $msg]);
    log_activity('website', 'chat-started', 'chat', $tid);

    $to = $CONFIG['notify_email'] ?? '';
    if ($to) {
        $subject = "New chat from $name" . (!empty($b['property_title']) ? " — {$b['property_title']}" : '');
        $text = "Name: $name\nEmail: $email\nProperty: " . ($b['property_title'] ?? '') .
                "\n\n$msg\n\nReply in the portal: " . ($CONFIG['admin_url'] ?? '');
        sendMail($to, $subject, $text, $email);
    }
    json(200, ['token' => $token]);
}

if (preg_match('#^/public/chat/([a-f0-9]{32})$#', $path, $m) && $method === 'GET') {
    $after = (int)($_GET['after'] ?? 0);
    $stmt  = db()->prepare('SELECT id FROM chat_threads WHERE token = ? LIMIT 1');
    $stmt->execute([$m[1]]);
    $tid = $stmt->fetchColumn();
    if (!$tid) json(404, ['error' => 'no_thread']);
    db()->prepare('UPDATE chat_threads SET visitor_seen_at = NOW() WHERE id = ?')->execute([(int)$tid]);
    $msgs = db()->prepare('SELECT id,sender,body,created_at FROM chat_messages WHERE thread_id = ? AND id > ? ORDER BY id ASC');
    $msgs->execute([(int)$tid, $after]);
    json(200, $msgs->fetchAll());
}

if (preg_match('#^/public/chat/([a-f0-9]{32})$#', $path, $m) && $method === 'POST') {
    rate_limit('chat_send', 60, 15 * 60);
    $b   = body();
    $msg = trim((string)($b['message'] ?? ''));
    if ($msg === '') json(400, ['error' => 'missing_message']);
    if (strlen($msg) > 4000) json(400, ['error' => 'message_too_long']);
    $stmt = db()->prepare('SELECT id, name, email, property_title FROM chat_threads WHERE token = ? LIMIT 1');
    $stmt->execute([$m[1]]);
    $t = $stmt->fetch();
    if (!$t) json(404, ['error' => 'no_thread']);
    db()->prepare('INSERT INTO chat_messages (thread_id,sender,body) VALUES (?,?,?)')
        ->execute([(int)$t['id'], 'visitor', $msg]);
    db()->prepare('UPDATE chat_threads SET admin_unread = admin_unread + 1, last_message_at = NOW() WHERE id = ?')
        ->execute([(int)$t['id']]);
    log_activity('website', 'chat', 'chat', (int)$t['id']);

    $to = $CONFIG['notify_email'] ?? '';
    if ($to) {
        $subject = "New chat message from {$t['name']}";
        $text = "From: {$t['name']} <{$t['email']}>\nProperty: {$t['property_title']}\n\n$msg\n\nReply in the portal.";
        sendMail($to, $subject, $text, $t['email']);
    }
    json(200, ['ok' => true]);
}

/* ---- Public offers ---- */
if ($path === '/public/offers' && $method === 'POST') {
    rate_limit('offers', 5, 15 * 60);
    $b      = body();
    $name   = trim((string)($b['name'] ?? ''));
    $email  = trim((string)($b['email'] ?? ''));
    $amount = (float)($b['amount'] ?? 0);
    if ($name === '' || $email === '' || $amount <= 0) json(400, ['error' => 'missing_fields']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json(400, ['error' => 'invalid_email']);

    $ref   = trim((string)($b['property_ref'] ?? ''));
    $pid   = property_id_from_ref($ref);
    $title = trim((string)($b['property_title'] ?? ''));

    db()->prepare(
        'INSERT INTO offers
         (property_id,property_title,name,email,phone,amount,message,status)
         VALUES (?,?,?,?,?,?,?,?)'
    )->execute([
        $pid, $title, $name, $email,
        trim((string)($b['phone'] ?? '')),
        $amount,
        trim((string)($b['message'] ?? '')),
        'new',
    ]);
    $id = (int)db()->lastInsertId();
    log_activity('website', 'offer', 'offer', $id);

    // Notify the office only. We do NOT auto-email the submitter:
    // without verification, that turns this endpoint into an email-bombing tool.
    // The buyer gets a confirmation email when an admin actions the offer.
    $to = $CONFIG['notify_email'] ?? '';
    if ($to) {
        $subject = 'New offer — ' . ($title ?: 'residence');
        $text = "From: $name <$email>\nPhone: " . ($b['phone'] ?? '') .
                "\nAmount: " . number_format($amount) .
                "\n\n" . ($b['message'] ?? '');
        sendMail($to, $subject, $text, $email);
    }
    json(200, ['ok' => true]);
}

/* =========================================================
   ADMIN ENDPOINTS
   ========================================================= */

if ($path === '/activity' && $method === 'GET') {
    require_admin();
    $rows = db()->query(
        'SELECT actor, action, entity, created_at FROM activity_log ORDER BY id DESC LIMIT 100'
    )->fetchAll();
    json(200, $rows);
}

if ($path === '/favorites' && $method === 'GET') {
    require_admin();
    $rows = db()->query(
        'SELECT property_ref, property_title, COUNT(*) AS saves, MAX(created_at) AS last_saved
         FROM favorites GROUP BY property_ref, property_title
         ORDER BY saves DESC, last_saved DESC LIMIT 8'
    )->fetchAll();
    foreach ($rows as &$r) $r['saves'] = (int)$r['saves'];
    $total = (int)db()->query('SELECT COUNT(DISTINCT property_ref) FROM favorites')->fetchColumn();
    json(200, ['total' => $total, 'top' => $rows]);
}

/* ---- Admin chat ---- */
if ($path === '/chat' && $method === 'GET') {
    require_admin();
    $rows = db()->query(
        "SELECT t.id, t.name, t.email, t.property_title, t.admin_unread,
                (SELECT body FROM chat_messages WHERE thread_id = t.id ORDER BY id DESC LIMIT 1) AS last
         FROM chat_threads t
         ORDER BY t.last_message_at DESC LIMIT 50"
    )->fetchAll();
    foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['admin_unread'] = (int)$r['admin_unread']; }
    json(200, $rows);
}
if (preg_match('#^/chat/(\d+)/messages$#', $path, $m) && $method === 'GET') {
    require_admin();
    $tid   = (int)$m[1];
    $after = (int)($_GET['after'] ?? 0);
    db()->prepare('UPDATE chat_threads SET admin_unread = 0 WHERE id = ?')->execute([$tid]);
    $msgs = db()->prepare('SELECT id,sender,body,created_at FROM chat_messages WHERE thread_id = ? AND id > ? ORDER BY id ASC');
    $msgs->execute([$tid, $after]);
    json(200, $msgs->fetchAll());
}
if (preg_match('#^/chat/(\d+)/reply$#', $path, $m) && $method === 'POST') {
    require_admin();
    $tid = (int)$m[1];
    $b   = body();
    $msg = trim((string)($b['message'] ?? ''));
    if ($msg === '') json(400, ['error' => 'missing_message']);
    db()->prepare('INSERT INTO chat_messages (thread_id,sender,body) VALUES (?,?,?)')
        ->execute([$tid, 'admin', $msg]);
    db()->prepare('UPDATE chat_threads SET last_message_at = NOW() WHERE id = ?')->execute([$tid]);
    log_activity('admin', 'chat-reply', 'chat', $tid);
    json(200, ['ok' => true]);
}

/* ---- Staff ---- */
if ($path === '/staff' && $method === 'GET') {
    $me = require_admin();
    if (!in_array('*', perms_for($me['role']), true)) json(403, ['error' => 'forbidden']);
    $rows = db()->query('SELECT id, name, email, role, active FROM admins ORDER BY id ASC')->fetchAll();
    foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['active'] = (int)$r['active']; }
    json(200, $rows);
}
if ($path === '/staff' && $method === 'POST') {
    $me = require_admin();
    if (!in_array('*', perms_for($me['role']), true)) json(403, ['error' => 'forbidden']);
    $b     = body();
    $name  = trim((string)($b['name'] ?? ''));
    $email = trim((string)($b['email'] ?? ''));
    $role  = trim((string)($b['role'] ?? 'agent'));
    if ($email === '') json(400, ['error' => 'missing_email']);
    if (!in_array($role, ['super_admin','manager','agent','reception','marketing'], true))
        json(400, ['error' => 'bad_role']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json(400, ['error' => 'invalid_email']);
    $temp  = bin2hex(random_bytes(8));
    $token = bin2hex(random_bytes(24));
    try {
        db()->prepare(
            'INSERT INTO admins
             (email,password_hash,name,role,active,reset_hash,reset_expires)
             VALUES (?,?,?,?,1,?,DATE_ADD(NOW(), INTERVAL 2 DAY))'
        )->execute([$email, password_hash($temp, PASSWORD_DEFAULT), $name, $role, hash('sha256', $token)]);
    } catch (Throwable $e) {
        json(400, ['error' => 'email_in_use']);
    }
    $url = ($CONFIG['admin_url'] ?? '') . '?reset=' . $token;
    $text = "You have been invited to the Meridian & Stone admin portal as $role.\n\n"
          . "Open this link within 48 hours to set your password:\n\n$url\n";
    $status = sendMail($email, 'Meridian & Stone — invitation', $text);
    log_activity('admin', 'staff-invite', 'staff');
    json(200, ['email' => $status, 'link' => $url]);
}
if (preg_match('#^/staff/(\d+)$#', $path, $m) && $method === 'PUT') {
    $me = require_admin();
    if (!in_array('*', perms_for($me['role']), true)) json(403, ['error' => 'forbidden']);
    $id     = (int)$m[1];
    $b      = body();
    $name   = trim((string)($b['name'] ?? ''));
    $role   = trim((string)($b['role'] ?? 'agent'));
    $active = !empty($b['active']) ? 1 : 0;
    if (!in_array($role, ['super_admin','manager','agent','reception','marketing'], true))
        json(400, ['error' => 'bad_role']);
    if ($id === (int)$me['id'] && !$active) json(400, ['error' => 'cannot_disable_self']);
    db()->prepare('UPDATE admins SET name = ?, role = ?, active = ? WHERE id = ?')
        ->execute([$name, $role, $active, $id]);
    log_activity('admin', 'staff-updated', 'staff', $id);
    json(200, ['ok' => true]);
}

/* ---- Site content ---- */
if ($path === '/site' && $method === 'PUT') {
    require_admin();
    $b = body();
    $stmt = db()->prepare('INSERT INTO site (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    foreach ($b as $k => $v) if (is_string($k)) $stmt->execute([$k, (string)$v]);
    log_activity('admin', 'site-updated', 'content');
    json(200, ['ok' => true]);
}

/* ---- Viewing decision ---- */
if (preg_match('#^/viewings/(\d+)/decision$#', $path, $m) && $method === 'POST') {
    require_admin();
    $id  = (int)$m[1];
    $b   = body();
    $dec = (string)($b['decision'] ?? '');
    if (!in_array($dec, ['approved','rejected','rescheduled','completed','cancelled'], true))
        json(400, ['error' => 'bad_decision']);
    $stmt = db()->prepare('SELECT * FROM viewings WHERE id = ?');
    $stmt->execute([$id]);
    $v = $stmt->fetch();
    if (!$v) json(404, ['error' => 'not_found']);

    $note = trim((string)($b['note'] ?? ''));
    $set = 'status = ?, admin_note = COALESCE(NULLIF(?, \'\'), admin_note), decided_at = NOW()';
    $params = [$dec, $note];
    if (($b['date'] ?? '') !== '') { $set .= ', preferred_date = ?'; $params[] = $b['date']; }
    if (($b['time'] ?? '') !== '') { $set .= ', preferred_time = ?'; $params[] = $b['time']; }
    $set .= ' WHERE id = ?'; $params[] = $id;
    db()->prepare("UPDATE viewings SET $set")->execute($params);
    log_activity('admin', "viewing-$dec", 'viewing', $id);

    $date = $b['date'] ?? $v['preferred_date'];
    $time = $b['time'] ?? $v['preferred_time'];
    $subject = match ($dec) {
        'approved'    => "Your viewing is confirmed — {$v['property_title']}",
        'rejected'    => "About your viewing request — {$v['property_title']}",
        'rescheduled' => "New time for your viewing — {$v['property_title']}",
        'completed'   => "Thanks for viewing {$v['property_title']}",
        default       => "Update on your viewing — {$v['property_title']}",
    };
    $text = "Dear {$v['name']},\n\n" . match ($dec) {
        'approved'    => "Your viewing of {$v['property_title']} is confirmed for $date at $time.\n",
        'rejected'    => "Unfortunately we cannot accommodate your viewing of {$v['property_title']} at this time.\n",
        'rescheduled' => "We have proposed a new time for your viewing of {$v['property_title']}: $date at $time.\n",
        'completed'   => "Thank you for viewing {$v['property_title']}. We hope it met your expectations.\n",
        'cancelled'   => "Your viewing of {$v['property_title']} has been cancelled.\n",
    };
    if ($note !== '') $text .= "\nNote from the desk: $note\n";
    $text .= "\n— Meridian & Stone\n" . ($CONFIG['office_address'] ?? '') . "\n";
    $status = sendMail($v['email'], $subject, $text, $CONFIG['mail']['reply_to'] ?? '');
    log_email($id, $v['email'], $subject, $status);
    json(200, ['email' => $status]);
}

/* ---- Submission decision ---- */
if (preg_match('#^/submissions/(\d+)/decision$#', $path, $m) && $method === 'POST') {
    require_admin();
    $id  = (int)$m[1];
    $b   = body();
    $dec = (string)($b['decision'] ?? '');
    if (!in_array($dec, ['approved','rejected'], true)) json(400, ['error' => 'bad_decision']);
    $stmt = db()->prepare('SELECT * FROM submissions WHERE id = ?');
    $stmt->execute([$id]);
    $s = $stmt->fetch();
    if (!$s) json(404, ['error' => 'not_found']);
    db()->prepare('UPDATE submissions SET status = ? WHERE id = ?')->execute([$dec, $id]);

    if ($dec === 'approved') {
        $exists = db()->prepare('SELECT id FROM properties WHERE title = ? LIMIT 1');
        $exists->execute([$s['property_title']]);
        if (!$exists->fetchColumn()) {
            $loc  = (string)($s['location'] ?? '');
            $city = trim(explode(',', $loc)[0] ?? '');
            db()->prepare(
                'INSERT INTO properties (title,type,city,region,price,beds,baths,size_sqft,'
              . 'tag,status,agent,map_query,images,amenities,description) '
              . 'VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            )->execute([
                $s['property_title'],
                $s['type'] ?: 'estate',
                $city,
                $loc,
                (float)($s['asking_price'] ?? 0),
                (int)($s['beds'] ?? 0),
                (int)($s['baths'] ?? 0),
                (int)($s['size_sqft'] ?? 0),
                '',
                'draft',
                '',
                $loc,
                $s['images'] ?: '[]',
                '[]',
                $s['description'] ?? '',
            ]);
            $newId = (int)db()->lastInsertId();
            db()->prepare("UPDATE properties SET ref = CONCAT('p', id) WHERE id = ? AND (ref IS NULL OR ref = '')")
                 ->execute([$newId]);
        }
    }
    log_activity('admin', "submission-$dec", 'submission', $id);

    $subject = $dec === 'approved'
        ? "Good news about {$s['property_title']}"
        : "About your submission — {$s['property_title']}";
    $text = "Dear {$s['owner_name']},\n\n";
    if ($dec === 'approved') {
        $text .= "We are pleased to tell you that {$s['property_title']} has been approved and will be added to our collection.\n";
    } else {
        $text .= "After careful review we are not able to represent {$s['property_title']} at this time.\n";
    }
    if (!empty($b['note'])) $text .= "\nNote from the desk: {$b['note']}\n";
    $text .= "\n— Meridian & Stone\n";
    $status = sendMail($s['email'], $subject, $text, $CONFIG['mail']['reply_to'] ?? '');
    log_email(null, $s['email'], $subject, $status);
    json(200, ['email' => $status]);
}

/* ---- Offer decision ---- */
if (preg_match('#^/offers/(\d+)/decision$#', $path, $m) && $method === 'POST') {
    require_admin();
    $id  = (int)$m[1];
    $b   = body();
    $dec = (string)($b['decision'] ?? '');
    if (!in_array($dec, ['accepted','declined','countered','withdrawn'], true))
        json(400, ['error' => 'bad_decision']);
    $stmt = db()->prepare('SELECT * FROM offers WHERE id = ?');
    $stmt->execute([$id]);
    $o = $stmt->fetch();
    if (!$o) json(404, ['error' => 'not_found']);

    $counter = $dec === 'countered' ? (float)($b['counter'] ?? 0) : null;
    $note    = trim((string)($b['note'] ?? ''));
    db()->prepare(
        'UPDATE offers
         SET status = ?, admin_note = COALESCE(NULLIF(?, \'\'), admin_note),
             counter_amount = COALESCE(?, counter_amount), decided_at = NOW()
         WHERE id = ?'
    )->execute([$dec, $note, $counter, $id]);
    log_activity('admin', "offer-$dec", 'offer', $id);

    $subject = "Update on your offer — {$o['property_title']}";
    $text = "Dear {$o['name']},\n\n" . match ($dec) {
        'accepted'  => "Your offer of " . number_format((float)$o['amount']) . " for {$o['property_title']} has been accepted in principle.\n",
        'declined'  => "Unfortunately your offer of " . number_format((float)$o['amount']) . " for {$o['property_title']} has not been accepted.\n",
        'countered' => "We have proposed a counter-offer of " . number_format((float)$counter) . " for {$o['property_title']}.\n",
        'withdrawn' => "Your offer for {$o['property_title']} has been recorded as withdrawn.\n",
    };
    if ($note !== '') $text .= "\nNote from the desk: $note\n";
    $text .= "\n— Meridian & Stone\n";
    $status = sendMail($o['email'], $subject, $text, $CONFIG['mail']['reply_to'] ?? '');
    log_email(null, $o['email'], $subject, $status);
    json(200, ['email' => $status]);
}

/* =========================================================
   GENERIC CRUD  /{model}  /{model}/{id}
   ========================================================= */
$MODELS = [
    'properties'  => ['title','city','region','type','price','beds','baths','size_sqft','year_built','tag','status','agent','map_query','images','amenities','description'],
    'agents'      => ['name','role','email','phone'],
    'journal'     => ['title','category','author','status','excerpt'],
    'viewings'    => ['name','email','phone','property_title','preferred_date','preferred_time','status','message','admin_note','property_id'],
    'submissions' => ['owner_name','email','property_title','location','asking_price','type','beds','baths','size_sqft','description','status','images'],
    'enquiries'   => ['name','email','message','status'],
    'subscribers' => ['email'],
    'offers'      => ['property_title','property_id','name','email','phone','amount','message','status','counter_amount','admin_note'],
];
$JSON_COLS = ['images','amenities'];

if (preg_match('#^/([a-z]+)$#', $path, $m) && $method === 'GET' && isset($MODELS[$m[1]])) {
    require_admin();
    $model = $m[1];
    $order = $model === 'properties' ? 'ORDER BY id ASC' : 'ORDER BY id DESC';
    $rows  = db()->query("SELECT * FROM `$model` $order")->fetchAll();
    foreach ($rows as &$r) {
        foreach ($JSON_COLS as $c) {
            if (array_key_exists($c, $r)) $r[$c] = $r[$c] ? json_decode($r[$c], true) : [];
        }
        if (isset($r['id'])) $r['id'] = (int)$r['id'];
    }
    json(200, $rows);
}
if (preg_match('#^/([a-z]+)$#', $path, $m) && $method === 'POST' && isset($MODELS[$m[1]])) {
    require_admin();
    $model = $m[1];
    $b     = body();
    $cols  = $MODELS[$model];
    $vals  = [];
    foreach ($cols as $c) {
        $v = $b[$c] ?? null;
        if (in_array($c, $JSON_COLS, true)) $v = is_array($v) ? json_encode($v) : ($v ?: '[]');
        if ($c === 'status' && ($v === null || $v === '')) {
            $v = match ($model) {
                'properties','journal'   => 'draft',
                'viewings','submissions' => 'pending',
                'enquiries','offers'     => 'new',
                default                  => '',
            };
        }
        $vals[] = $v;
    }
    $ph  = implode(',', array_fill(0, count($cols), '?'));
    $sql = "INSERT INTO `$model` (" . implode(',', $cols) . ") VALUES ($ph)";
    db()->prepare($sql)->execute($vals);
    $id = (int)db()->lastInsertId();
    if ($model === 'properties') {
        db()->prepare("UPDATE properties SET ref = CONCAT('p', id) WHERE id = ? AND (ref IS NULL OR ref = '')")
            ->execute([$id]);
    }
    log_activity('admin', 'create', $model, $id);
    json(200, ['id' => $id]);
}
if (preg_match('#^/([a-z]+)/(\d+)$#', $path, $m) && $method === 'PUT' && isset($MODELS[$m[1]])) {
    require_admin();
    $model = $m[1];
    $id    = (int)$m[2];
    $b     = body();
    $set   = []; $vals = [];
    foreach ($MODELS[$model] as $c) {
        if (!array_key_exists($c, $b)) continue;
        $v = $b[$c];
        if (in_array($c, $JSON_COLS, true)) $v = is_array($v) ? json_encode($v) : ($v ?: '[]');
        $set[]  = "`$c` = ?";
        $vals[] = $v;
    }
    if (!$set) json(400, ['error' => 'nothing_to_update']);
    $vals[] = $id;
    db()->prepare("UPDATE `$model` SET " . implode(',', $set) . " WHERE id = ?")->execute($vals);
    log_activity('admin', 'update', $model, $id);
    json(200, ['ok' => true]);
}
if (preg_match('#^/([a-z]+)/(\d+)$#', $path, $m) && $method === 'DELETE' && isset($MODELS[$m[1]])) {
    require_admin();
    $model = $m[1];
    $id    = (int)$m[2];
    db()->prepare("DELETE FROM `$model` WHERE id = ?")->execute([$id]);
    log_activity('admin', 'delete', $model, $id);
    json(200, ['ok' => true]);
}

json(404, ['error' => 'not_found', 'path' => $path, 'method' => $method]);

} catch (Throwable $e) {
    log_json('error', 'unhandled_exception', [
        'msg'   => $e->getMessage(),
        'file'  => $e->getFile(),
        'line'  => $e->getLine(),
        'trace' => $e->getTraceAsString(),
    ]);
    // Never leak DB errors, stack traces, or file paths to clients.
    json(500, [
        'error'   => 'server_error',
        'message' => 'Something went wrong. If this persists, quote reference '
                   . ($GLOBALS['REQ_ID'] ?? 'unknown') . ' when contacting support.',
    ]);
}
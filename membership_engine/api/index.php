<?php
// ============================================================
// api/index.php — Central API Router
// ============================================================

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

require_once __DIR__ . '/../config/db.php';

session_start();

$requestUri    = $_SERVER['REQUEST_URI'];
$basePath      = '/membership_engine/api';
$path          = str_replace($basePath, '', parse_url($requestUri, PHP_URL_PATH));
$path          = trim($path, '/');
$segments      = explode('/', $path);
$endpoint      = $segments[0] ?? '';
$method        = $_SERVER['REQUEST_METHOD'];
$input         = json_decode(file_get_contents('php://input'), true) ?? [];

function respond(array $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function requireAuth(): array {
    if (empty($_SESSION['user_id'])) {
        respond(['error' => 'Unauthorized. Please log in.'], 401);
    }
    return ['user_id' => $_SESSION['user_id'], 'name' => $_SESSION['user_name']];
}

function logAudit(PDO $db, ?int $userId, string $action, string $detail = ''): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $db->prepare("INSERT INTO audit_log (user_id, action, detail, ip_address) VALUES (?,?,?,?)")
       ->execute([$userId, $action, $detail, $ip]);
}

// ─── ROUTE DISPATCH ──────────────────────────────────────────
switch ($endpoint) {

    // ── AUTH ──────────────────────────────────────────────────
    case 'register':
        if ($method !== 'POST') respond(['error' => 'Method not allowed'], 405);
        $name  = trim($input['name']  ?? '');
        $email = trim($input['email'] ?? '');
        $pass  = $input['password']   ?? '';

        if (!$name || !$email || !$pass)
            respond(['error' => 'Name, email, and password are required.'], 422);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL))
            respond(['error' => 'Invalid email address.'], 422);
        if (strlen($pass) < 6)
            respond(['error' => 'Password must be at least 6 characters.'], 422);

        $db = getDB();
        $exists = $db->prepare("SELECT id FROM users WHERE email = ?");
        $exists->execute([$email]);
        if ($exists->fetch()) respond(['error' => 'Email already registered.'], 409);

        $colors = ['#6366f1','#f59e0b','#10b981','#ef4444','#3b82f6','#ec4899'];
        $color  = $colors[array_rand($colors)];
        $hash   = password_hash($pass, PASSWORD_BCRYPT);

        $stmt = $db->prepare("INSERT INTO users (name, email, password_hash, avatar_color) VALUES (?,?,?,?)");
        $stmt->execute([$name, $email, $hash, $color]);
        $userId = (int)$db->lastInsertId();

        // Assign Free tier by default
        $freeTier = $db->query("SELECT id FROM tiers WHERE slug='free'")->fetch();
        if ($freeTier) {
            $db->prepare("INSERT INTO subscriptions (user_id, tier_id, status, renews_at) VALUES (?,?,'active', DATE_ADD(NOW(), INTERVAL 30 DAY))")
               ->execute([$userId, $freeTier['id']]);
        }

        logAudit($db, $userId, 'register', "New user: $email");
        $_SESSION['user_id']   = $userId;
        $_SESSION['user_name'] = $name;
        respond(['success' => true, 'user' => ['id' => $userId, 'name' => $name, 'email' => $email, 'avatar_color' => $color]]);

    case 'login':
        if ($method !== 'POST') respond(['error' => 'Method not allowed'], 405);
        $email = trim($input['email'] ?? '');
        $pass  = $input['password'] ?? '';

        $db   = getDB();
        $stmt = $db->prepare("SELECT * FROM users WHERE email = ? AND is_active = 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($pass, $user['password_hash']))
            respond(['error' => 'Invalid email or password.'], 401);

        $_SESSION['user_id']   = $user['id'];
        $_SESSION['user_name'] = $user['name'];
        logAudit($db, $user['id'], 'login', "Login: {$user['email']}");
        respond(['success' => true, 'user' => ['id' => $user['id'], 'name' => $user['name'], 'email' => $user['email'], 'avatar_color' => $user['avatar_color']]]);

    case 'logout':
        session_destroy();
        respond(['success' => true]);

    case 'me':
        $auth = requireAuth();
        $db   = getDB();
        $stmt = $db->prepare("
            SELECT u.id, u.name, u.email, u.avatar_color, u.created_at,
                   t.name AS tier_name, t.slug AS tier_slug, t.price, t.badge_color,
                   s.status AS sub_status, s.renews_at, s.started_at, s.id AS sub_id,
                   t.features
            FROM users u
            LEFT JOIN subscriptions s ON s.user_id = u.id AND s.status IN ('active','trialing')
            LEFT JOIN tiers t ON t.id = s.tier_id
            WHERE u.id = ?
            ORDER BY s.started_at DESC LIMIT 1
        ");
        $stmt->execute([$auth['user_id']]);
        $row = $stmt->fetch();
        if (!$row) respond(['error' => 'User not found.'], 404);
        $row['features'] = json_decode($row['features'] ?? '[]', true);
        respond(['user' => $row]);

    // ── TIERS ─────────────────────────────────────────────────
    case 'tiers':
        $db   = getDB();
        $rows = $db->query("SELECT * FROM tiers ORDER BY price ASC")->fetchAll();
        foreach ($rows as &$r) $r['features'] = json_decode($r['features'], true);
        respond(['tiers' => $rows]);

    // ── SUBSCRIPTIONS ─────────────────────────────────────────
    case 'subscribe':
        if ($method !== 'POST') respond(['error' => 'Method not allowed'], 405);
        $auth   = requireAuth();
        $tierSlug = $input['tier'] ?? '';
        $db     = getDB();

        $tier = $db->prepare("SELECT * FROM tiers WHERE slug = ?");
        $tier->execute([$tierSlug]);
        $tier = $tier->fetch();
        if (!$tier) respond(['error' => 'Invalid tier.'], 422);

        // Cancel existing active subscription
        $db->prepare("UPDATE subscriptions SET status='cancelled', cancelled_at=NOW() WHERE user_id=? AND status IN ('active','trialing')")
           ->execute([$auth['user_id']]);

        // Create new subscription
        $db->prepare("INSERT INTO subscriptions (user_id, tier_id, status, renews_at) VALUES (?,?,'active', DATE_ADD(NOW(), INTERVAL 30 DAY))")
           ->execute([$auth['user_id'], $tier['id']]);
        $subId = (int)$db->lastInsertId();

        // Create invoice (skip for free tier)
        if ($tier['price'] > 0) {
            $invNum = 'INV-' . strtoupper(substr(md5(uniqid()), 0, 8));
            $db->prepare("INSERT INTO invoices (user_id, subscription_id, amount, status, invoice_number, paid_at) VALUES (?,?,?,'paid',?,NOW())")
               ->execute([$auth['user_id'], $subId, $tier['price'], $invNum]);
        }

        logAudit($db, $auth['user_id'], 'subscribe', "Subscribed to {$tier['name']}");
        respond(['success' => true, 'message' => "Subscribed to {$tier['name']} successfully!"]);

    case 'cancel':
        if ($method !== 'POST') respond(['error' => 'Method not allowed'], 405);
        $auth = requireAuth();
        $db   = getDB();
        $db->prepare("UPDATE subscriptions SET status='cancelled', cancelled_at=NOW() WHERE user_id=? AND status='active'")
           ->execute([$auth['user_id']]);
        logAudit($db, $auth['user_id'], 'cancel', 'Subscription cancelled');
        respond(['success' => true, 'message' => 'Subscription cancelled.']);

    // ── INVOICES ──────────────────────────────────────────────
    case 'invoices':
        $auth = requireAuth();
        $db   = getDB();
        $stmt = $db->prepare("
            SELECT i.*, t.name AS tier_name
            FROM invoices i
            JOIN subscriptions s ON s.id = i.subscription_id
            JOIN tiers t ON t.id = s.tier_id
            WHERE i.user_id = ?
            ORDER BY i.issued_at DESC
        ");
        $stmt->execute([$auth['user_id']]);
        respond(['invoices' => $stmt->fetchAll()]);

    // ── ADMIN ─────────────────────────────────────────────────
    case 'admin':
        requireAuth();
        $db   = getDB();
        $sub  = $segments[1] ?? '';

        if ($sub === 'stats') {
            $stats = [
                'total_users'  => $db->query("SELECT COUNT(*) FROM users")->fetchColumn(),
                'active_subs'  => $db->query("SELECT COUNT(*) FROM subscriptions WHERE status='active'")->fetchColumn(),
                'total_revenue'=> $db->query("SELECT COALESCE(SUM(amount),0) FROM invoices WHERE status='paid'")->fetchColumn(),
                'tier_breakdown' => $db->query("
                    SELECT t.name, t.badge_color, COUNT(s.id) AS count
                    FROM tiers t
                    LEFT JOIN subscriptions s ON s.tier_id = t.id AND s.status='active'
                    GROUP BY t.id
                ")->fetchAll(),
            ];
            respond(['stats' => $stats]);
        }

        if ($sub === 'users') {
            $users = $db->query("
                SELECT u.id, u.name, u.email, u.avatar_color, u.created_at, u.is_active,
                       t.name AS tier_name, t.slug AS tier_slug, t.badge_color, s.status AS sub_status
                FROM users u
                LEFT JOIN subscriptions s ON s.user_id = u.id AND s.status IN ('active','trialing')
                LEFT JOIN tiers t ON t.id = s.tier_id
                ORDER BY u.created_at DESC
            ")->fetchAll();
            respond(['users' => $users]);
        }

        if ($sub === 'audit') {
            $logs = $db->query("
                SELECT a.*, u.name, u.email FROM audit_log a
                LEFT JOIN users u ON u.id = a.user_id
                ORDER BY a.created_at DESC LIMIT 50
            ")->fetchAll();
            respond(['logs' => $logs]);
        }

        respond(['error' => 'Unknown admin endpoint'], 404);

    default:
        respond(['error' => 'Endpoint not found.'], 404);
}

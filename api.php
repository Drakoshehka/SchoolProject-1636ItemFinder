<?php
/**
 * Серверное API для «Бюро находок • ГБОУ Школа № 1636»
 * Хранилище: SQLite внутри защищённой директории data/ (или внешней директории через BUREAU_DATA_DIR)
 * Совместимо с PHP 7.4+ и 8.x на виртуальном хостинге (Timeweb и др.).
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

// Поддержка хранения данных за пределами document root (если задано или существует)
$envDataDir = getenv('BUREAU_DATA_DIR');
$outsideDataDir = dirname(__DIR__) . '/bureau_1636_data';
if (is_string($envDataDir) && $envDataDir !== '' && is_dir($envDataDir) && is_writable($envDataDir)) {
    define('DATA_DIR', rtrim($envDataDir, '/\\'));
} elseif (is_dir($outsideDataDir) && is_writable($outsideDataDir)) {
    define('DATA_DIR', $outsideDataDir);
} else {
    define('DATA_DIR', __DIR__ . '/data');
}

define('DB_FILE', DATA_DIR . '/bureau.sqlite');
define('JSON_FALLBACK_FILE', DATA_DIR . '/bureau_fallback.json');
define('JSON_LOCK_FILE', DATA_DIR . '/bureau_fallback.lock');
define('JSON_BACKUP_FILE', DATA_DIR . '/bureau_fallback.bak.json');
define('ADMIN_CONFIG_FILE', DATA_DIR . '/admin_config.php');
define('RATE_LIMIT_FILE', DATA_DIR . '/ratelimit.json');
define('SECURITY_LOG_FILE', DATA_DIR . '/security.log');

define('ALLOWED_CATEGORIES', [
    'Электроника',
    'Канцелярия',
    'Одежда и обувь',
    'Пропуски и ключи',
    'Учебники и другое',
]);

// Настройка сессии для админ-панели
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');

@ini_set('session.use_strict_mode', '1');
@ini_set('session.use_only_cookies', '1');

if (PHP_VERSION_ID >= 70300) {
    session_set_cookie_params([
        'lifetime' => 86400 * 7,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function sendJson(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        http_response_code(500);
        echo '{"ok":false,"error":"Ошибка сериализации ответа"}';
        exit;
    }
    echo $json;
    exit;
}

function getClientIp(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    return preg_replace('/[^0-9a-fA-F:.,]/', '', $ip) ?: '0.0.0.0';
}

function logSecurityEvent(string $message): void
{
    $line = sprintf("[%s] [%s] %s\n", date('Y-m-d H:i:s'), getClientIp(), str_replace(["\r", "\n"], ' ', $message));
    @file_put_contents(SECURITY_LOG_FILE, $line, FILE_APPEND | LOCK_EX);
}

function ensureDataDir(): void
{
    if (!is_dir(DATA_DIR)) {
        if (!@mkdir(DATA_DIR, 0755, true) && !is_dir(DATA_DIR)) {
            sendJson(['ok' => false, 'error' => 'Не удалось создать директорию данных на сервере'], 500);
        }
    }
    $htaccess = DATA_DIR . '/.htaccess';
    if (!file_exists($htaccess)) {
        @file_put_contents(
            $htaccess,
            "Options -Indexes\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n"
        );
    }
}

function requireMethod(string $method): void
{
    if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== $method) {
        header('Allow: ' . $method);
        sendJson(['ok' => false, 'error' => 'Метод не поддерживается'], 405);
    }
}

function getJsonInput(int $maxBytes = 2621440): array
{
    $contentLength = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : 0;
    if ($contentLength > $maxBytes) {
        sendJson(['ok' => false, 'error' => 'Превышен допустимый размер запроса'], 413);
    }
    $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    if (strlen($raw) > $maxBytes) {
        sendJson(['ok' => false, 'error' => 'Превышен допустимый размер запроса'], 413);
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        sendJson(['ok' => false, 'error' => 'Некорректный формат JSON'], 400);
    }
    return $decoded;
}

/**
 * Ограничитель частоты запросов (rate limiter) на основе файла с блокировкой.
 * Возвращает [allowed => bool, retryAfter => int, count => int].
 */
function checkRateLimit(string $bucket, int $maxHits, int $windowSec, bool $record = true, bool $reset = false): array
{
    ensureDataDir();
    $key = $bucket . ':' . hash('sha256', getClientIp());
    $now = time();

    $fp = @fopen(RATE_LIMIT_FILE, 'c+b');
    if (!$fp) {
        return ['allowed' => true, 'retryAfter' => 0, 'count' => 0];
    }
    flock($fp, LOCK_EX);
    $raw = stream_get_contents($fp);
    $store = json_decode($raw ?: '{}', true);
    if (!is_array($store)) {
        $store = [];
    }

    // Периодическая очистка устаревших записей
    foreach ($store as $k => $timestamps) {
        if (!is_array($timestamps)) {
            unset($store[$k]);
            continue;
        }
        $filtered = array_values(array_filter($timestamps, static function ($ts) use ($now) {
            return is_int($ts) && ($now - $ts) < 3600;
        }));
        if (empty($filtered)) {
            unset($store[$k]);
        } else {
            $store[$k] = $filtered;
        }
    }

    if ($reset) {
        unset($store[$key]);
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($store));
        fflush($fp);
        flock($fp, LOCK_UN);
        fclose($fp);
        return ['allowed' => true, 'retryAfter' => 0, 'count' => 0];
    }

    $hits = array_values(array_filter($store[$key] ?? [], static function ($ts) use ($now, $windowSec) {
        return is_int($ts) && ($now - $ts) < $windowSec;
    }));

    if (count($hits) >= $maxHits) {
        $oldest = min($hits);
        $retryAfter = max(1, $windowSec - ($now - $oldest));
        flock($fp, LOCK_UN);
        fclose($fp);
        return ['allowed' => false, 'retryAfter' => $retryAfter, 'count' => count($hits)];
    }

    if ($record) {
        $hits[] = $now;
        $store[$key] = $hits;
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($store));
        fflush($fp);
    }

    flock($fp, LOCK_UN);
    fclose($fp);
    return ['allowed' => true, 'retryAfter' => 0, 'count' => count($hits)];
}

function enforceRateLimit(string $bucket, int $maxHits, int $windowSec): void
{
    $rl = checkRateLimit($bucket, $maxHits, $windowSec, true);
    if (!$rl['allowed']) {
        logSecurityEvent("Rate limit exceeded for bucket={$bucket}");
        header('Retry-After: ' . $rl['retryAfter']);
        sendJson([
            'ok' => false,
            'error' => "Слишком много запросов. Повторите попытку через {$rl['retryAfter']} сек.",
        ], 429);
    }
}

/**
 * Загрузка конфигурации администратора из защищённого PHP-файла.
 */
function loadAdminConfig(): ?array
{
    if (!file_exists(ADMIN_CONFIG_FILE)) {
        return null;
    }
    $cfg = @include ADMIN_CONFIG_FILE;
    if (!is_array($cfg)) {
        return null;
    }
    $login = trim((string)($cfg['login'] ?? ''));
    $hash = (string)($cfg['password_hash'] ?? '');
    if ($login === '' || $hash === '' || strlen($hash) < 20) {
        return null;
    }
    return ['login' => $login, 'password_hash' => $hash];
}

function writeAdminConfig(string $login, string $passwordHash): bool
{
    ensureDataDir();
    $data = [
        'login' => $login,
        'password_hash' => $passwordHash,
        'updated_at' => date('c'),
    ];
    $php = "<?php\nreturn " . var_export($data, true) . ";\n";
    $tmp = @tempnam(DATA_DIR, 'adm_');
    if ($tmp === false) {
        return false;
    }
    if (@file_put_contents($tmp, $php, LOCK_EX) === false) {
        @unlink($tmp);
        return false;
    }
    @chmod($tmp, 0640);
    if (!@rename($tmp, ADMIN_CONFIG_FILE)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

function isAdmin(): bool
{
    return !empty($_SESSION['is_admin']) && $_SESSION['is_admin'] === true && !empty($_SESSION['csrf_token']);
}

function requireAdmin(): void
{
    if (!isAdmin()) {
        sendJson([
            'ok' => false,
            'error' => 'Требуется авторизация администратора',
            'code' => 'AUTH_REQUIRED',
        ], 401);
    }
}

function verifySameOrigin(): void
{
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    if ($host === '') {
        return;
    }
    $hostName = preg_replace('/:\d+$/', '', $host);

    foreach (['HTTP_ORIGIN', 'HTTP_REFERER'] as $hdr) {
        if (!empty($_SERVER[$hdr])) {
            $parsedHost = strtolower((string)parse_url((string)$_SERVER[$hdr], PHP_URL_HOST));
            if ($parsedHost !== '' && $parsedHost !== $hostName) {
                logSecurityEvent("Origin/Referer mismatch: {$hdr}={$_SERVER[$hdr]} expected={$hostName}");
                sendJson(['ok' => false, 'error' => 'Запрос отклонён проверкой источника (Origin)'], 403);
            }
        }
    }
}

function requireCsrf(array $body = []): void
{
    verifySameOrigin();
    $sessionToken = (string)($_SESSION['csrf_token'] ?? '');
    $headerToken = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $bodyToken = (string)($body['_csrf'] ?? '');
    $provided = $headerToken !== '' ? $headerToken : $bodyToken;

    if ($sessionToken === '' || $provided === '' || !hash_equals($sessionToken, $provided)) {
        logSecurityEvent('CSRF validation failed');
        sendJson([
            'ok' => false,
            'error' => 'Недействительный CSRF-токен или сессия истекла. Войдите в админ-панель заново.',
            'code' => 'CSRF_INVALID',
        ], 403);
    }
}

function normalizeCategoryServer(string $rawCategory, string $iconType = '', string $itemName = ''): string
{
    $cat = trim($rawCategory);
    if (in_array($cat, ALLOWED_CATEGORIES, true)) {
        return $cat;
    }
    if ($cat === 'Гаджеты и ключи') {
        $low = mb_strtolower($itemName);
        if ($iconType === 'keys' || preg_match('/(ключ|брелок|пропуск|карт|домофон)/u', $low)) {
            return 'Пропуски и ключи';
        }
        return 'Электроника';
    }
    if ($cat === 'Сменка и одежда') {
        return 'Одежда и обувь';
    }
    return 'Учебники и другое';
}

function validateDateString(string $dateStr): string
{
    $d = trim($dateStr);
    if ($d === '') {
        return date('Y-m-d');
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m)) {
        if (checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            return $d;
        }
    }
    sendJson(['ok' => false, 'error' => 'Некорректный формат даты (ожидается ГГГГ-ММ-ДД)'], 400);
    return '';
}

/**
 * Серверная проверка и нормализация изображения в формате Data URL.
 */
function validateAndNormalizeImage(?string $dataUrl): ?string
{
    if ($dataUrl === null || trim($dataUrl) === '') {
        return null;
    }
    $dataUrl = trim($dataUrl);
    if (strlen($dataUrl) > 2 * 1024 * 1024) {
        sendJson(['ok' => false, 'error' => 'Изображение превышает допустимый размер'], 400);
    }
    if (!preg_match('#^data:image/(jpeg|jpg|png|webp);base64,([A-Za-z0-9+/=\r\n]+)$#i', $dataUrl, $m)) {
        sendJson(['ok' => false, 'error' => 'Поддерживаются только изображения JPEG, PNG или WebP'], 400);
    }

    $b64 = preg_replace('/\s+/', '', $m[2]);
    $binary = base64_decode($b64, true);
    if ($binary === false || $binary === '') {
        sendJson(['ok' => false, 'error' => 'Повреждённые данные изображения (Base64)'], 400);
    }
    if (strlen($binary) > 1572864) {
        sendJson(['ok' => false, 'error' => 'Размер декодированного изображения превышает 1.5 МБ'], 400);
    }

    // Проверка сигнатуры (magic bytes)
    $isJpegSig = substr($binary, 0, 3) === "\xFF\xD8\xFF";
    $isPngSig = substr($binary, 0, 8) === "\x89PNG\r\n\x1a\n";
    $isWebpSig = strlen($binary) >= 12 && substr($binary, 0, 4) === 'RIFF' && substr($binary, 8, 4) === 'WEBP';
    if (!$isJpegSig && !$isPngSig && !$isWebpSig) {
        sendJson(['ok' => false, 'error' => 'Содержимое файла не соответствует допустимому формату изображения'], 400);
    }

    $info = @getimagesizefromstring($binary);
    if (!is_array($info) || empty($info[0]) || empty($info[1])) {
        sendJson(['ok' => false, 'error' => 'Не удалось распознать размеры изображения'], 400);
    }
    $width = (int)$info[0];
    $height = (int)$info[1];
    $imgType = (int)($info[2] ?? 0);
    $allowedTypes = [IMAGETYPE_JPEG, IMAGETYPE_PNG];
    if (defined('IMAGETYPE_WEBP')) {
        $allowedTypes[] = IMAGETYPE_WEBP;
    }
    if (!in_array($imgType, $allowedTypes, true)) {
        sendJson(['ok' => false, 'error' => 'Неподдерживаемый тип изображения'], 400);
    }
    if ($width < 16 || $height < 16 || $width > 2500 || $height > 2500 || ($width * $height) > 4000000) {
        sendJson(['ok' => false, 'error' => 'Разрешение изображения выходит за допустимые пределы'], 400);
    }

    // Если доступно расширение GD — перекодируем изображение для очистки метаданных
    if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
        $res = @imagecreatefromstring($binary);
        if ($res !== false) {
            $maxDim = 1000;
            $outRes = $res;
            if ($width > $maxDim || $height > $maxDim) {
                $scale = min($maxDim / $width, $maxDim / $height);
                $nw = max(1, (int)round($width * $scale));
                $nh = max(1, (int)round($height * $scale));
                $dst = imagecreatetruecolor($nw, $nh);
                if ($dst !== false) {
                    $white = imagecolorallocate($dst, 255, 255, 255);
                    imagefill($dst, 0, 0, $white);
                    imagecopyresampled($dst, $res, 0, 0, 0, 0, $nw, $nh, $width, $height);
                    imagedestroy($res);
                    $outRes = $dst;
                }
            }
            ob_start();
            imagejpeg($outRes, null, 84);
            $reencoded = ob_get_clean();
            imagedestroy($outRes);
            if (is_string($reencoded) && $reencoded !== '') {
                return 'data:image/jpeg;base64,' . base64_encode($reencoded);
            }
        }
    }

    $mimeMap = [
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_PNG => 'image/png',
    ];
    if (defined('IMAGETYPE_WEBP')) {
        $mimeMap[IMAGETYPE_WEBP] = 'image/webp';
    }
    $safeMime = $mimeMap[$imgType] ?? 'image/jpeg';
    return 'data:' . $safeMime . ';base64,' . base64_encode($binary);
}

/**
 * Стартовые данные (соответствуют database.js).
 */
function getSeedData(): array
{
    return [
        'schema_version' => 2,
        'items' => [
            [
                'id' => 'item-1',
                'status' => 'found',
                'item_name' => 'Синий пенал с машинками',
                'category' => 'Канцелярия',
                'description' => 'Тканевый синий пенал на молнии с принтом гоночных машинок. Внутри две синие ручки, простой карандаш и ластик.',
                'location' => 'Кабинет 305 (на подоконнике)',
                'date' => '2026-11-18',
                'contact' => 'Кабинет 305, учитель информатики',
                'image' => null,
                'iconType' => 'pencil_case',
                'return_requested' => 0,
                'return_note' => '',
                'return_requested_at' => 0,
                'created_at' => 1763424000,
            ],
            [
                'id' => 'item-2',
                'status' => 'lost',
                'item_name' => 'Телефон iPhone 13 в черном чехле',
                'category' => 'Электроника',
                'description' => 'Смартфон в матовом черном силиконовом чехле, на экране защитное стекло. Оставлен на столе после большой перемены.',
                'location' => 'Столовая',
                'date' => '2026-11-17',
                'contact' => 'Артём, 9 «Б» класс (обращаться на вахту)',
                'image' => null,
                'iconType' => 'phone',
                'return_requested' => 0,
                'return_note' => '',
                'return_requested_at' => 0,
                'created_at' => 1763337600,
            ],
            [
                'id' => 'item-3',
                'status' => 'found',
                'item_name' => 'Сменная обувь (кроссовки 38 размер)',
                'category' => 'Одежда и обувь',
                'description' => 'Светлые текстильные кроссовки 38 размера в синем мешке для сменки без подписи.',
                'location' => 'Спортзал',
                'date' => '2026-11-18',
                'contact' => 'Вахта 1 этажа',
                'image' => null,
                'iconType' => 'shoes',
                'return_requested' => 0,
                'return_note' => '',
                'return_requested_at' => 0,
                'created_at' => 1763424001,
            ],
            [
                'id' => 'item-4',
                'status' => 'found',
                'item_name' => 'Спортивная бутылка для воды (синяя)',
                'category' => 'Учебники и другое',
                'description' => 'Многоразовая пластиковая бутылка для воды объемом 600 мл с откидной крышкой.',
                'location' => 'Актовый зал',
                'date' => '2026-11-19',
                'contact' => 'Вахта 1 этажа',
                'image' => null,
                'iconType' => 'bottle',
                'return_requested' => 0,
                'return_note' => '',
                'return_requested_at' => 0,
                'created_at' => 1763510400,
            ],
            [
                'id' => 'item-5',
                'status' => 'lost',
                'item_name' => 'Связка ключей с красным брелоком',
                'category' => 'Пропуски и ключи',
                'description' => 'Два квартирных ключа и магнитный чип от домофона на металлическом кольце с красным пластиковым брелоком.',
                'location' => 'Раздевалка',
                'date' => '2026-11-19',
                'contact' => 'Мария, 7 «А» класс (каб. 214)',
                'image' => null,
                'iconType' => 'keys',
                'return_requested' => 0,
                'return_note' => '',
                'return_requested_at' => 0,
                'created_at' => 1763510401,
            ],
            [
                'id' => 'item-6',
                'status' => 'found',
                'item_name' => 'Учебник Алгебра 10 класс',
                'category' => 'Учебники и другое',
                'description' => 'Учебник по алгебре и началам математического анализа за 10 класс в прозрачной обложке, внутри закладка.',
                'location' => 'Библиотека',
                'date' => '2026-11-20',
                'contact' => 'Школьная библиотека (2 этаж)',
                'image' => null,
                'iconType' => 'book',
                'return_requested' => 0,
                'return_note' => '',
                'return_requested_at' => 0,
                'created_at' => 1763596800,
            ],
        ],
        'storagePoints' => [
            [
                'id' => 'sp-1',
                'name' => 'Вахта 1 этажа',
                'floor' => '1 этаж, центральный вход',
                'hours' => 'Пн–Пт: 07:30 – 19:00',
                'note' => 'Основная точка хранения: сюда передают сменку, ключи, бутылки и гаджеты.',
                'contact' => 'Дежурный администратор',
                'sort_order' => 1,
            ],
            [
                'id' => 'sp-2',
                'name' => 'Кабинет 305',
                'floor' => '3 этаж',
                'hours' => 'Пн–Пт: 08:30 – 16:30',
                'note' => 'Вещи, оставленные в кабинетах информатики и математики.',
                'contact' => 'Учитель информатики (каб. 305)',
                'sort_order' => 2,
            ],
            [
                'id' => 'sp-3',
                'name' => 'Учительская',
                'floor' => '2 этаж',
                'hours' => 'Пн–Пт: 08:00 – 17:30',
                'note' => 'Ценные находки, документы, пропуска и электроника.',
                'contact' => 'Секретарь / дежурный администратор',
                'sort_order' => 3,
            ],
            [
                'id' => 'sp-4',
                'name' => 'Библиотека',
                'floor' => '2 этаж',
                'hours' => 'Пн–Пт: 09:00 – 17:00',
                'note' => 'Забытые учебники, рабочие тетради и канцелярия.',
                'contact' => 'Школьный библиотекарь',
                'sort_order' => 4,
            ],
        ],
        'aiSettings' => [
            'provider' => 'demo',
            'apiKey' => '',
            'model' => 'builtin-smart-v1',
            'threshold' => 70,
            'maintenanceMode' => false,
        ],
    ];
}

function isPublicStorageContact(string $contact): bool
{
    $low = mb_strtolower(trim($contact));
    if ($low === '') {
        return true;
    }
    return (bool)preg_match('/^(вахта|библиотека|школьная библиотека|учительская|кабинет\s+\d+|медкабинет|охрана|дежурный)/u', $low);
}

function formatPublicItem(array $item, bool $isAdminUser): array
{
    $out = [
        'id' => (string)($item['id'] ?? ''),
        'status' => (string)($item['status'] ?? 'found'),
        'item_name' => (string)($item['item_name'] ?? ''),
        'category' => (string)($item['category'] ?? 'Учебники и другое'),
        'description' => (string)($item['description'] ?? ''),
        'location' => (string)($item['location'] ?? ''),
        'date' => (string)($item['date'] ?? ''),
        'image' => $item['image'] ?? null,
        'iconType' => (string)($item['iconType'] ?? 'other'),
        'return_requested' => !empty($item['return_requested']),
        'return_requested_at' => (int)($item['return_requested_at'] ?? 0),
    ];

    $rawContact = (string)($item['contact'] ?? '');
    if ($isAdminUser) {
        $out['contact'] = $rawContact;
        $out['contactMasked'] = false;
        $out['return_note'] = (string)($item['return_note'] ?? '');
        $out['return_contact'] = (string)($item['return_contact'] ?? '');
    } elseif (isPublicStorageContact($rawContact)) {
        $out['contact'] = $rawContact;
        $out['contactMasked'] = false;
    } else {
        $out['contact'] = 'Контакт скрыт для приватности (нажмите «Показать контакт»)';
        $out['contactMasked'] = true;
    }
    return $out;
}

class BureauStorage
{
    /** @var PDO|null */
    private $pdo = null;
    /** @var bool */
    private $useSqlite = false;

    public function __construct()
    {
        ensureDataDir();

        $hasSqliteDriver = class_exists('PDO') && in_array('sqlite', PDO::getAvailableDrivers(), true);
        $hasExistingDb = file_exists(DB_FILE) && filesize(DB_FILE) > 0;

        if ($hasSqliteDriver) {
            try {
                $this->pdo = new PDO('sqlite:' . DB_FILE);
                $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
                $this->pdo->exec('PRAGMA busy_timeout = 5000;');
                $this->pdo->exec('PRAGMA journal_mode = WAL;');
                $this->useSqlite = true;
                $this->initSqliteSchema();
                return;
            } catch (Throwable $e) {
                logSecurityEvent('SQLite connection error: ' . $e->getMessage());
                if ($hasExistingDb) {
                    sendJson(['ok' => false, 'error' => 'База данных SQLite временно недоступна'], 500);
                }
                $this->pdo = null;
                $this->useSqlite = false;
            }
        } elseif ($hasExistingDb) {
            logSecurityEvent('SQLite database exists but pdo_sqlite driver is unavailable');
            sendJson(['ok' => false, 'error' => 'Драйвер pdo_sqlite недоступен на сервере при наличии файла БД'], 500);
        }

        $this->initJsonFallback();
    }

    public function getEngineName(): string
    {
        return $this->useSqlite ? 'sqlite' : 'json-file';
    }

    private function initSqliteSchema(): void
    {
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS items (
                id TEXT PRIMARY KEY,
                status TEXT NOT NULL,
                item_name TEXT NOT NULL,
                category TEXT NOT NULL,
                description TEXT DEFAULT '',
                location TEXT DEFAULT '',
                date TEXT DEFAULT '',
                contact TEXT DEFAULT '',
                image TEXT,
                iconType TEXT DEFAULT 'other',
                return_requested INTEGER DEFAULT 0,
                return_note TEXT DEFAULT '',
                return_requested_at INTEGER DEFAULT 0,
                return_contact TEXT DEFAULT '',
                client_id TEXT DEFAULT '',
                created_at INTEGER NOT NULL
            );
            CREATE TABLE IF NOT EXISTS storage_points (
                id TEXT PRIMARY KEY,
                name TEXT NOT NULL,
                floor TEXT DEFAULT '',
                hours TEXT DEFAULT '',
                note TEXT DEFAULT '',
                contact TEXT DEFAULT '',
                sort_order INTEGER DEFAULT 0
            );
            CREATE TABLE IF NOT EXISTS ai_settings (
                id INTEGER PRIMARY KEY CHECK (id = 1),
                provider TEXT NOT NULL DEFAULT 'demo',
                apiKey TEXT NOT NULL DEFAULT '',
                model TEXT NOT NULL DEFAULT 'builtin-smart-v1',
                threshold INTEGER NOT NULL DEFAULT 70,
                maintenanceMode INTEGER NOT NULL DEFAULT 0
            );
            CREATE TABLE IF NOT EXISTS logs (
                id TEXT PRIMARY KEY,
                time TEXT NOT NULL,
                action TEXT NOT NULL,
                created_at INTEGER NOT NULL
            );
            CREATE TABLE IF NOT EXISTS ai_training_samples (
                id TEXT PRIMARY KEY,
                class_id TEXT DEFAULT '',
                name TEXT NOT NULL,
                category TEXT NOT NULL,
                description TEXT DEFAULT '',
                keywords TEXT DEFAULT '[]',
                image TEXT,
                color_name TEXT DEFAULT '',
                features_vec TEXT DEFAULT '[]',
                color_hist TEXT DEFAULT '[]',
                feature_version INTEGER DEFAULT 2,
                created_at INTEGER NOT NULL
            );
        ");

        // Безопасные неразрушающие миграции схемы
        $itemCols = array_column($this->pdo->query("PRAGMA table_info(items)")->fetchAll(), 'name');
        $itemMigrations = [
            'return_requested' => "ALTER TABLE items ADD COLUMN return_requested INTEGER DEFAULT 0;",
            'return_note' => "ALTER TABLE items ADD COLUMN return_note TEXT DEFAULT '';",
            'return_requested_at' => "ALTER TABLE items ADD COLUMN return_requested_at INTEGER DEFAULT 0;",
            'return_contact' => "ALTER TABLE items ADD COLUMN return_contact TEXT DEFAULT '';",
            'client_id' => "ALTER TABLE items ADD COLUMN client_id TEXT DEFAULT '';",
        ];
        foreach ($itemMigrations as $col => $sql) {
            if (!in_array($col, $itemCols, true)) {
                $this->pdo->exec($sql);
            }
        }

        $spCols = array_column($this->pdo->query("PRAGMA table_info(storage_points)")->fetchAll(), 'name');
        if (!in_array('contact', $spCols, true)) {
            $this->pdo->exec("ALTER TABLE storage_points ADD COLUMN contact TEXT DEFAULT '';");
        }

        $tsCols = array_column($this->pdo->query("PRAGMA table_info(ai_training_samples)")->fetchAll(), 'name');
        if (!in_array('class_id', $tsCols, true)) {
            $this->pdo->exec("ALTER TABLE ai_training_samples ADD COLUMN class_id TEXT DEFAULT '';");
        }
        if (!in_array('feature_version', $tsCols, true)) {
            $this->pdo->exec("ALTER TABLE ai_training_samples ADD COLUMN feature_version INTEGER DEFAULT 1;");
        }

        $schemaVersion = (int)$this->pdo->query("PRAGMA user_version")->fetchColumn();
        if ($schemaVersion < 2) {
            $this->pdo->exec("PRAGMA user_version = 2;");
        }

        $countItems = (int)$this->pdo->query("SELECT COUNT(*) FROM items")->fetchColumn();
        $countAi = (int)$this->pdo->query("SELECT COUNT(*) FROM ai_settings")->fetchColumn();

        if ($countItems === 0 && $countAi === 0) {
            $this->seedSqlite(true);
        } elseif ($countAi === 0) {
            $seed = getSeedData()['aiSettings'];
            $stmt = $this->pdo->prepare("INSERT INTO ai_settings (id, provider, apiKey, model, threshold, maintenanceMode) VALUES (1, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $seed['provider'],
                $seed['apiKey'],
                $seed['model'],
                $seed['threshold'],
                $seed['maintenanceMode'] ? 1 : 0,
            ]);
        }
    }

    private function seedSqlite(bool $includeAiAndLogs = false): void
    {
        $seed = getSeedData();
        $this->pdo->beginTransaction();
        try {
            $this->pdo->exec("DELETE FROM items;");
            $this->pdo->exec("DELETE FROM storage_points;");

            $stmtItem = $this->pdo->prepare("
                INSERT INTO items (id, status, item_name, category, description, location, date, contact, image, iconType, return_requested, return_note, return_requested_at, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, '', 0, ?)
            ");
            foreach ($seed['items'] as $it) {
                $stmtItem->execute([
                    $it['id'], $it['status'], $it['item_name'], $it['category'],
                    $it['description'], $it['location'], $it['date'], $it['contact'],
                    $it['image'], $it['iconType'], $it['created_at'],
                ]);
            }

            $stmtSp = $this->pdo->prepare("
                INSERT INTO storage_points (id, name, floor, hours, note, contact, sort_order)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            foreach ($seed['storagePoints'] as $sp) {
                $stmtSp->execute([
                    $sp['id'], $sp['name'], $sp['floor'], $sp['hours'],
                    $sp['note'], $sp['contact'] ?? '', $sp['sort_order'],
                ]);
            }

            if ($includeAiAndLogs) {
                $ai = $seed['aiSettings'];
                $stmtAi = $this->pdo->prepare("
                    INSERT OR REPLACE INTO ai_settings (id, provider, apiKey, model, threshold, maintenanceMode)
                    VALUES (1, ?, ?, ?, ?, ?)
                ");
                $stmtAi->execute([
                    $ai['provider'], $ai['apiKey'], $ai['model'],
                    $ai['threshold'], $ai['maintenanceMode'] ? 1 : 0,
                ]);

                $stmtLog = $this->pdo->prepare("INSERT INTO logs (id, time, action, created_at) VALUES (?, ?, ?, ?)");
                $stmtLog->execute([
                    'log-1', date('d.m.Y, H:i:s'),
                    'Инициализация серверной базы данных SQLite', time(),
                ]);
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function initJsonFallback(): void
    {
        if (!file_exists(JSON_FALLBACK_FILE)) {
            $this->withJsonLock(function () {
                if (!file_exists(JSON_FALLBACK_FILE)) {
                    $seed = getSeedData();
                    $seed['logs'] = [[
                        'id' => 'log-1',
                        'time' => date('d.m.Y, H:i:s'),
                        'action' => 'Инициализация файловой базы данных JSON',
                        'created_at' => time(),
                    ]];
                    $this->writeJsonStateUnlocked($seed);
                }
            });
        }
    }

    private function withJsonLock(callable $fn)
    {
        $lockFp = @fopen(JSON_LOCK_FILE, 'c+b');
        if (!$lockFp) {
            sendJson(['ok' => false, 'error' => 'Не удалось заблокировать файл данных'], 500);
        }
        flock($lockFp, LOCK_EX);
        try {
            return $fn();
        } finally {
            flock($lockFp, LOCK_UN);
            fclose($lockFp);
        }
    }

    private function readJsonStateUnlocked(): array
    {
        if (!file_exists(JSON_FALLBACK_FILE)) {
            return getSeedData() + ['logs' => []];
        }
        $raw = @file_get_contents(JSON_FALLBACK_FILE);
        if ($raw === false || trim($raw) === '') {
            sendJson(['ok' => false, 'error' => 'Файл данных JSON пуст или недоступен'], 500);
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            sendJson(['ok' => false, 'error' => 'Повреждён файл данных JSON'], 500);
        }
        return $data;
    }

    private function writeJsonStateUnlocked(array $state, bool $backupFirst = false): void
    {
        $encoded = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            sendJson(['ok' => false, 'error' => 'Ошибка кодирования JSON при сохранении'], 500);
        }
        if ($backupFirst && file_exists(JSON_FALLBACK_FILE)) {
            @copy(JSON_FALLBACK_FILE, JSON_BACKUP_FILE);
        }
        $tmp = @tempnam(DATA_DIR, 'jdb_');
        if ($tmp === false) {
            sendJson(['ok' => false, 'error' => 'Не удалось создать временный файл данных'], 500);
        }
        $written = @file_put_contents($tmp, $encoded, LOCK_EX);
        if ($written === false || $written !== strlen($encoded)) {
            @unlink($tmp);
            sendJson(['ok' => false, 'error' => 'Ошибка записи файла базы данных'], 500);
        }
        if (!@rename($tmp, JSON_FALLBACK_FILE)) {
            @unlink($tmp);
            sendJson(['ok' => false, 'error' => 'Не удалось обновить файл базы данных'], 500);
        }
    }

    private function readJsonState(): array
    {
        return $this->withJsonLock(function () {
            return $this->readJsonStateUnlocked();
        });
    }

    public function getItems(bool $isAdminUser = false): array
    {
        if ($this->useSqlite) {
            $rows = $this->pdo->query("
                SELECT id, status, item_name, category, description, location, date, contact, image, iconType,
                       return_requested, return_note, return_requested_at, return_contact
                FROM items ORDER BY created_at DESC
            ")->fetchAll() ?: [];
        } else {
            $state = $this->readJsonState();
            $rows = $state['items'] ?? [];
        }
        return array_map(static function ($r) use ($isAdminUser) {
            return formatPublicItem($r, $isAdminUser);
        }, $rows);
    }

    public function getItemContact(string $id): ?string
    {
        if ($this->useSqlite) {
            $stmt = $this->pdo->prepare("SELECT contact FROM items WHERE id = ?");
            $stmt->execute([$id]);
            $val = $stmt->fetchColumn();
            return $val === false ? null : (string)$val;
        }
        $state = $this->readJsonState();
        foreach ($state['items'] ?? [] as $it) {
            if (($it['id'] ?? '') === $id) {
                return (string)($it['contact'] ?? '');
            }
        }
        return null;
    }

    public function getStoragePoints(): array
    {
        if ($this->useSqlite) {
            $rows = $this->pdo->query("SELECT id, name, floor, hours, note, contact FROM storage_points ORDER BY sort_order ASC, rowid ASC")->fetchAll();
            return $rows ?: [];
        }
        $state = $this->readJsonState();
        return $state['storagePoints'] ?? [];
    }

    public function getAiSettings(bool $includeApiKey = false): array
    {
        if ($this->useSqlite) {
            $row = $this->pdo->query("SELECT provider, apiKey, model, threshold, maintenanceMode FROM ai_settings WHERE id = 1")->fetch();
            if (!$row) {
                $row = getSeedData()['aiSettings'];
            }
        } else {
            $state = $this->readJsonState();
            $row = $state['aiSettings'] ?? getSeedData()['aiSettings'];
        }

        $res = [
            'provider' => (string)($row['provider'] ?? 'demo'),
            'model' => (string)($row['model'] ?? 'builtin-smart-v1'),
            'threshold' => (int)($row['threshold'] ?? 70),
            'maintenanceMode' => !empty($row['maintenanceMode']),
            'hasApiKey' => !empty($row['apiKey']),
        ];
        if ($includeApiKey) {
            $res['apiKey'] = (string)($row['apiKey'] ?? '');
        }
        return $res;
    }

    public function getLogs(): array
    {
        if ($this->useSqlite) {
            $rows = $this->pdo->query("SELECT id, time, action FROM logs ORDER BY created_at DESC, rowid DESC LIMIT 100")->fetchAll();
            return $rows ?: [];
        }
        $state = $this->readJsonState();
        return array_slice($state['logs'] ?? [], 0, 100);
    }

    public function addLog(string $action): array
    {
        $entry = [
            'id' => 'log-' . round(microtime(true) * 1000) . '-' . random_int(100, 999),
            'time' => date('d.m.Y, H:i:s'),
            'action' => mb_substr(trim($action), 0, 300),
            'created_at' => time(),
        ];

        if ($this->useSqlite) {
            $stmt = $this->pdo->prepare("INSERT INTO logs (id, time, action, created_at) VALUES (?, ?, ?, ?)");
            $stmt->execute([$entry['id'], $entry['time'], $entry['action'], $entry['created_at']]);
        } else {
            $this->withJsonLock(function () use ($entry) {
                $state = $this->readJsonStateUnlocked();
                $logs = $state['logs'] ?? [];
                array_unshift($logs, $entry);
                $state['logs'] = array_slice($logs, 0, 100);
                $this->writeJsonStateUnlocked($state);
            });
        }

        return ['id' => $entry['id'], 'time' => $entry['time'], 'action' => $entry['action']];
    }

    public function createItem(array $input, bool $isAdminUser = false): array
    {
        // Honeypot от примитивных ботов
        if (!empty($input['_hp'])) {
            logSecurityEvent('Honeypot triggered on create_item');
            sendJson(['ok' => false, 'error' => 'Запрос отклонён проверкой'], 400);
        }

        $status = $input['status'] ?? '';
        if (!in_array($status, ['found', 'lost'], true)) {
            sendJson(['ok' => false, 'error' => 'Укажите корректный тип заявки (found или lost)'], 400);
        }

        $itemName = mb_substr(trim((string)($input['item_name'] ?? '')), 0, 180);
        if (mb_strlen($itemName) < 2) {
            sendJson(['ok' => false, 'error' => 'Укажите название предмета (минимум 2 символа)'], 400);
        }

        $iconType = mb_substr(preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($input['iconType'] ?? 'other')), 0, 40) ?: 'other';
        $rawCategory = trim((string)($input['category'] ?? ''));
        $category = $rawCategory !== '' ? normalizeCategoryServer($rawCategory, $iconType, $itemName) : 'Учебники и другое';
        $description = mb_substr(trim((string)($input['description'] ?? '')), 0, 2000);
        $location = mb_substr(trim((string)($input['location'] ?? '')), 0, 200);
        $date = validateDateString((string)($input['date'] ?? date('Y-m-d')));
        $contact = mb_substr(trim((string)($input['contact'] ?? '')), 0, 200);
        $clientId = mb_substr(preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($input['client_id'] ?? '')), 0, 80);

        $image = validateAndNormalizeImage(isset($input['image']) && is_string($input['image']) ? $input['image'] : null);

        // Проверка идемпотентности по client_id (защита от дубликатов из outbox)
        if ($clientId !== '') {
            if ($this->useSqlite) {
                $dupStmt = $this->pdo->prepare("SELECT * FROM items WHERE client_id = ? LIMIT 1");
                $dupStmt->execute([$clientId]);
                $existing = $dupStmt->fetch();
                if ($existing) {
                    return formatPublicItem($existing, $isAdminUser);
                }
            } else {
                $state = $this->readJsonState();
                foreach ($state['items'] ?? [] as $it) {
                    if (($it['client_id'] ?? '') === $clientId) {
                        return formatPublicItem($it, $isAdminUser);
                    }
                }
            }
        }

        $id = 'item-' . round(microtime(true) * 1000) . '-' . random_int(100, 999);
        $now = time();

        $item = [
            'id' => $id,
            'status' => $status,
            'item_name' => $itemName,
            'category' => $category,
            'description' => $description,
            'location' => $location,
            'date' => $date,
            'contact' => $contact,
            'image' => $image,
            'iconType' => $iconType,
            'return_requested' => 0,
            'return_note' => '',
            'return_requested_at' => 0,
            'return_contact' => '',
            'client_id' => $clientId,
        ];

        if ($this->useSqlite) {
            $stmt = $this->pdo->prepare("
                INSERT INTO items (id, status, item_name, category, description, location, date, contact, image, iconType, return_requested, return_note, return_requested_at, return_contact, client_id, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, '', 0, '', ?, ?)
            ");
            $stmt->execute([
                $item['id'], $item['status'], $item['item_name'], $item['category'],
                $item['description'], $item['location'], $item['date'], $item['contact'],
                $item['image'], $item['iconType'], $clientId, $now,
            ]);
        } else {
            $this->withJsonLock(function () use ($item, $now) {
                $state = $this->readJsonStateUnlocked();
                $itemWithTs = $item + ['created_at' => $now];
                array_unshift($state['items'], $itemWithTs);
                $this->writeJsonStateUnlocked($state);
            });
        }

        $label = $status === 'found' ? 'Найдена вещь' : 'Заявка о потере';
        $this->addLog("{$label}: {$itemName}");

        return formatPublicItem($item, $isAdminUser);
    }

    public function requestReturn(string $id, string $note = '', string $contact = ''): bool
    {
        $note = mb_substr(trim($note), 0, 300);
        $contact = mb_substr(trim($contact), 0, 150);
        $now = time();

        if ($this->useSqlite) {
            $stmt = $this->pdo->prepare("
                UPDATE items
                SET return_requested = 1, return_note = ?, return_contact = ?, return_requested_at = ?
                WHERE id = ? AND status != 'returned'
            ");
            $stmt->execute([$note, $contact, $now, $id]);
            $changed = $stmt->rowCount() > 0;
        } else {
            $changed = $this->withJsonLock(function () use ($id, $note, $contact, $now) {
                $state = $this->readJsonStateUnlocked();
                $found = false;
                foreach ($state['items'] as &$it) {
                    if (($it['id'] ?? '') === $id && ($it['status'] ?? '') !== 'returned') {
                        $it['return_requested'] = 1;
                        $it['return_note'] = $note;
                        $it['return_contact'] = $contact;
                        $it['return_requested_at'] = $now;
                        $found = true;
                        break;
                    }
                }
                unset($it);
                if ($found) {
                    $this->writeJsonStateUnlocked($state);
                }
                return $found;
            });
        }

        if ($changed) {
            $this->addLog("Запрос подтверждения возврата для карточки {$id}");
        }
        return $changed;
    }

    public function resolveReturnRequest(string $id, string $decision): bool
    {
        if (!in_array($decision, ['approve', 'reject'], true)) {
            sendJson(['ok' => false, 'error' => 'Некорректное решение'], 400);
        }

        if ($this->useSqlite) {
            if ($decision === 'approve') {
                $stmt = $this->pdo->prepare("UPDATE items SET status = 'returned', return_requested = 0 WHERE id = ?");
            } else {
                $stmt = $this->pdo->prepare("UPDATE items SET return_requested = 0, return_note = '', return_contact = '', return_requested_at = 0 WHERE id = ?");
            }
            $stmt->execute([$id]);
            $changed = $stmt->rowCount() > 0;
        } else {
            $changed = $this->withJsonLock(function () use ($id, $decision) {
                $state = $this->readJsonStateUnlocked();
                $found = false;
                foreach ($state['items'] as &$it) {
                    if (($it['id'] ?? '') === $id) {
                        if ($decision === 'approve') {
                            $it['status'] = 'returned';
                            $it['return_requested'] = 0;
                        } else {
                            $it['return_requested'] = 0;
                            $it['return_note'] = '';
                            $it['return_contact'] = '';
                            $it['return_requested_at'] = 0;
                        }
                        $found = true;
                        break;
                    }
                }
                unset($it);
                if ($found) {
                    $this->writeJsonStateUnlocked($state);
                }
                return $found;
            });
        }

        if ($changed) {
            $msg = $decision === 'approve'
                ? "Администратор подтвердил возврат карточки {$id}"
                : "Администратор отклонил запрос возврата для карточки {$id}";
            $this->addLog($msg);
        }
        return $changed;
    }

    public function updateItemStatus(string $id, string $status): bool
    {
        if (!in_array($status, ['found', 'lost', 'returned'], true)) {
            sendJson(['ok' => false, 'error' => 'Некорректный статус'], 400);
        }

        if ($this->useSqlite) {
            $stmt = $this->pdo->prepare("UPDATE items SET status = ?, return_requested = 0 WHERE id = ?");
            $stmt->execute([$status, $id]);
            $changed = $stmt->rowCount() > 0;
        } else {
            $changed = $this->withJsonLock(function () use ($id, $status) {
                $state = $this->readJsonStateUnlocked();
                $found = false;
                foreach ($state['items'] as &$it) {
                    if (($it['id'] ?? '') === $id) {
                        $it['status'] = $status;
                        $it['return_requested'] = 0;
                        $found = true;
                        break;
                    }
                }
                unset($it);
                if ($found) {
                    $this->writeJsonStateUnlocked($state);
                }
                return $found;
            });
        }

        if ($changed) {
            $this->addLog("Статус карточки {$id} изменен на «{$status}»");
        }
        return $changed;
    }

    public function deleteItem(string $id): bool
    {
        if ($this->useSqlite) {
            $stmt = $this->pdo->prepare("DELETE FROM items WHERE id = ?");
            $stmt->execute([$id]);
            $deleted = $stmt->rowCount() > 0;
        } else {
            $deleted = $this->withJsonLock(function () use ($id) {
                $state = $this->readJsonStateUnlocked();
                $before = count($state['items']);
                $state['items'] = array_values(array_filter($state['items'], static function ($it) use ($id) {
                    return ($it['id'] ?? '') !== $id;
                }));
                $isDeleted = count($state['items']) < $before;
                if ($isDeleted) {
                    $this->writeJsonStateUnlocked($state);
                }
                return $isDeleted;
            });
        }

        if ($deleted) {
            $this->addLog("Удалена карточка {$id}");
        }
        return $deleted;
    }

    public function saveAiSettings(array $input): array
    {
        $current = $this->getAiSettings(true);
        $provider = in_array($input['provider'] ?? '', ['demo', 'gemini', 'openrouter'], true)
            ? $input['provider']
            : $current['provider'];

        // Если apiKey не передан или пустой при сохранении других настроек, сохраняем текущий только если явно передан keepExistingApiKey
        $apiKey = $current['apiKey'];
        if (array_key_exists('apiKey', $input)) {
            $trimmedKey = trim((string)$input['apiKey']);
            if ($trimmedKey !== '' || !empty($input['clearApiKey'])) {
                $apiKey = $trimmedKey;
            }
        }

        $model = mb_substr(trim((string)($input['model'] ?? $current['model'])), 0, 120);
        if ($model === '') {
            $model = 'builtin-smart-v1';
        }
        $threshold = isset($input['threshold']) ? max(50, min(100, (int)$input['threshold'])) : $current['threshold'];
        $maintenanceMode = array_key_exists('maintenanceMode', $input)
            ? (bool)$input['maintenanceMode']
            : $current['maintenanceMode'];

        if ($this->useSqlite) {
            $stmt = $this->pdo->prepare("
                INSERT OR REPLACE INTO ai_settings (id, provider, apiKey, model, threshold, maintenanceMode)
                VALUES (1, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$provider, $apiKey, $model, $threshold, $maintenanceMode ? 1 : 0]);
        } else {
            $this->withJsonLock(function () use ($provider, $apiKey, $model, $threshold, $maintenanceMode) {
                $state = $this->readJsonStateUnlocked();
                $state['aiSettings'] = [
                    'provider' => $provider,
                    'apiKey' => $apiKey,
                    'model' => $model,
                    'threshold' => $threshold,
                    'maintenanceMode' => $maintenanceMode,
                ];
                $this->writeJsonStateUnlocked($state);
            });
        }

        $this->addLog("Обновлены настройки ИИ (провайдер: {$provider}, тех. работы: " . ($maintenanceMode ? 'вкл' : 'выкл') . ')');
        return $this->getAiSettings(false);
    }

    public function addStoragePoint(array $input): array
    {
        $name = mb_substr(trim((string)($input['name'] ?? '')), 0, 120);
        if ($name === '') {
            sendJson(['ok' => false, 'error' => 'Укажите название точки хранения'], 400);
        }
        $sp = [
            'id' => 'sp-' . round(microtime(true) * 1000) . '-' . random_int(10, 99),
            'name' => $name,
            'floor' => mb_substr(trim((string)($input['floor'] ?? '')), 0, 120),
            'hours' => mb_substr(trim((string)($input['hours'] ?? '')), 0, 120),
            'note' => mb_substr(trim((string)($input['note'] ?? '')), 0, 400),
            'contact' => mb_substr(trim((string)($input['contact'] ?? '')), 0, 150),
        ];

        if ($this->useSqlite) {
            $stmt = $this->pdo->prepare("INSERT INTO storage_points (id, name, floor, hours, note, contact, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$sp['id'], $sp['name'], $sp['floor'], $sp['hours'], $sp['note'], $sp['contact'], time()]);
        } else {
            $this->withJsonLock(function () use ($sp) {
                $state = $this->readJsonStateUnlocked();
                $state['storagePoints'][] = $sp;
                $this->writeJsonStateUnlocked($state);
            });
        }

        $this->addLog("Добавлена точка хранения: {$sp['name']}");
        return $sp;
    }

    public function updateStoragePoint(array $input): array
    {
        $id = trim((string)($input['id'] ?? ''));
        if ($id === '') {
            sendJson(['ok' => false, 'error' => 'Не указан id точки хранения'], 400);
        }
        $name = mb_substr(trim((string)($input['name'] ?? '')), 0, 120);
        if ($name === '') {
            sendJson(['ok' => false, 'error' => 'Укажите название точки хранения'], 400);
        }

        $sp = [
            'id' => $id,
            'name' => $name,
            'floor' => mb_substr(trim((string)($input['floor'] ?? '')), 0, 120),
            'hours' => mb_substr(trim((string)($input['hours'] ?? '')), 0, 120),
            'note' => mb_substr(trim((string)($input['note'] ?? '')), 0, 400),
            'contact' => mb_substr(trim((string)($input['contact'] ?? '')), 0, 150),
        ];

        if ($this->useSqlite) {
            $check = $this->pdo->prepare("SELECT COUNT(*) FROM storage_points WHERE id = ?");
            $check->execute([$id]);
            if ((int)$check->fetchColumn() === 0) {
                sendJson(['ok' => false, 'error' => 'Точка хранения не найдена'], 404);
            }
            $stmt = $this->pdo->prepare("UPDATE storage_points SET name = ?, floor = ?, hours = ?, note = ?, contact = ? WHERE id = ?");
            $stmt->execute([$sp['name'], $sp['floor'], $sp['hours'], $sp['note'], $sp['contact'], $id]);
        } else {
            $this->withJsonLock(function () use ($id, $sp) {
                $state = $this->readJsonStateUnlocked();
                $found = false;
                foreach ($state['storagePoints'] as $idx => $existing) {
                    if (($existing['id'] ?? '') === $id) {
                        $state['storagePoints'][$idx] = array_merge($existing, $sp);
                        $found = true;
                        break;
                    }
                }
                if (!$found) {
                    sendJson(['ok' => false, 'error' => 'Точка хранения не найдена'], 404);
                }
                $this->writeJsonStateUnlocked($state);
            });
        }

        $this->addLog("Обновлена точка хранения: {$sp['name']}");
        return $sp;
    }

    public function deleteStoragePoint(string $id): bool
    {
        $deletedName = '';
        if ($this->useSqlite) {
            $rowStmt = $this->pdo->prepare("SELECT name FROM storage_points WHERE id = ?");
            $rowStmt->execute([$id]);
            $deletedName = (string)($rowStmt->fetchColumn() ?: '');
            $stmt = $this->pdo->prepare("DELETE FROM storage_points WHERE id = ?");
            $stmt->execute([$id]);
            $deleted = $stmt->rowCount() > 0;
        } else {
            $deleted = $this->withJsonLock(function () use ($id, &$deletedName) {
                $state = $this->readJsonStateUnlocked();
                $before = count($state['storagePoints']);
                foreach ($state['storagePoints'] as $sp) {
                    if (($sp['id'] ?? '') === $id) {
                        $deletedName = (string)($sp['name'] ?? '');
                        break;
                    }
                }
                $state['storagePoints'] = array_values(array_filter($state['storagePoints'], static function ($sp) use ($id) {
                    return ($sp['id'] ?? '') !== $id;
                }));
                $isDeleted = count($state['storagePoints']) < $before;
                if ($isDeleted) {
                    $this->writeJsonStateUnlocked($state);
                }
                return $isDeleted;
            });
        }

        if ($deleted) {
            $label = $deletedName !== '' ? $deletedName : $id;
            $this->addLog("Удалена точка хранения: {$label}");
        }
        return $deleted;
    }

    public function getTrainingSamples(bool $isAdminUser = false): array
    {
        if ($this->useSqlite) {
            $rows = $this->pdo->query("
                SELECT id, class_id, name, category, description, keywords, image, color_name, features_vec, color_hist, feature_version, created_at
                FROM ai_training_samples ORDER BY created_at DESC
            ")->fetchAll() ?: [];
            $samples = array_map(static function ($r) {
                return [
                    'id' => $r['id'],
                    'class_id' => $r['class_id'] ?? '',
                    'name' => $r['name'],
                    'category' => $r['category'],
                    'description' => $r['description'] ?? '',
                    'keywords' => json_decode((string)($r['keywords'] ?? '[]'), true) ?: [],
                    'image' => $r['image'] ?? null,
                    'colorName' => $r['color_name'] ?? '',
                    'featuresVec' => json_decode((string)($r['features_vec'] ?? '[]'), true) ?: [],
                    'colorHist' => json_decode((string)($r['color_hist'] ?? '[]'), true) ?: [],
                    'featureVersion' => (int)($r['feature_version'] ?? 1),
                    'created_at' => (int)($r['created_at'] ?? 0),
                ];
            }, $rows);
        } else {
            $state = $this->readJsonState();
            $samples = $state['trainingSamples'] ?? [];
        }

        if ($isAdminUser) {
            return $samples;
        }
        // В публичный bootstrap отдаём только сигнатуры для локального сопоставления без фото и описаний
        return array_map(static function ($s) {
            return [
                'id' => $s['id'] ?? '',
                'class_id' => $s['class_id'] ?? '',
                'name' => $s['name'] ?? '',
                'category' => $s['category'] ?? '',
                'keywords' => $s['keywords'] ?? [],
                'colorName' => $s['colorName'] ?? '',
                'featuresVec' => $s['featuresVec'] ?? [],
                'colorHist' => $s['colorHist'] ?? [],
                'featureVersion' => (int)($s['featureVersion'] ?? 1),
            ];
        }, $samples);
    }

    public function addTrainingSample(array $input): array
    {
        $name = mb_substr(trim((string)($input['name'] ?? '')), 0, 150);
        $classId = mb_substr(preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($input['class_id'] ?? '')), 0, 60);
        $category = normalizeCategoryServer((string)($input['category'] ?? 'Учебники и другое'), '', $name);
        if ($name === '') {
            sendJson(['ok' => false, 'error' => 'Укажите название предмета'], 400);
        }
        $description = mb_substr(trim((string)($input['description'] ?? '')), 0, 600);
        $keywords = is_array($input['keywords'] ?? null)
            ? array_values(array_map(static function ($w) {
                return mb_substr(trim((string)$w), 0, 50);
            }, array_slice($input['keywords'], 0, 40)))
            : [];
        $image = validateAndNormalizeImage(isset($input['image']) && is_string($input['image']) ? $input['image'] : null);
        $colorName = mb_substr(trim((string)($input['colorName'] ?? '')), 0, 60);
        $featuresVec = is_array($input['featuresVec'] ?? null) ? array_map('floatval', array_slice($input['featuresVec'], 0, 32)) : [];
        $colorHist = is_array($input['colorHist'] ?? null) ? array_map('floatval', array_slice($input['colorHist'], 0, 32)) : [];
        $featureVersion = isset($input['featureVersion']) ? (int)$input['featureVersion'] : 2;

        $sample = [
            'id' => 'ts-' . time() . '-' . random_int(100, 999),
            'class_id' => $classId,
            'name' => $name,
            'category' => $category,
            'description' => $description,
            'keywords' => $keywords,
            'image' => $image,
            'colorName' => $colorName,
            'featuresVec' => $featuresVec,
            'colorHist' => $colorHist,
            'featureVersion' => $featureVersion,
            'created_at' => time(),
        ];

        if ($this->useSqlite) {
            $stmt = $this->pdo->prepare("
                INSERT INTO ai_training_samples (id, class_id, name, category, description, keywords, image, color_name, features_vec, color_hist, feature_version, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $sample['id'],
                $sample['class_id'],
                $sample['name'],
                $sample['category'],
                $sample['description'],
                json_encode($sample['keywords'], JSON_UNESCAPED_UNICODE),
                $sample['image'],
                $sample['colorName'],
                json_encode($sample['featuresVec']),
                json_encode($sample['colorHist']),
                $sample['featureVersion'],
                $sample['created_at'],
            ]);
        } else {
            $this->withJsonLock(function () use ($sample) {
                $state = $this->readJsonStateUnlocked();
                if (!isset($state['trainingSamples']) || !is_array($state['trainingSamples'])) {
                    $state['trainingSamples'] = [];
                }
                array_unshift($state['trainingSamples'], $sample);
                $this->writeJsonStateUnlocked($state);
            });
        }

        $this->addLog("Добавлен пользовательский образец ИИ: «{$name}» ({$category})");
        return $sample;
    }

    public function deleteTrainingSample(string $id): bool
    {
        $deletedName = '';
        if ($this->useSqlite) {
            $rowStmt = $this->pdo->prepare("SELECT name FROM ai_training_samples WHERE id = ?");
            $rowStmt->execute([$id]);
            $deletedName = (string)($rowStmt->fetchColumn() ?: '');
            $stmt = $this->pdo->prepare("DELETE FROM ai_training_samples WHERE id = ?");
            $stmt->execute([$id]);
            $deleted = $stmt->rowCount() > 0;
        } else {
            $deleted = $this->withJsonLock(function () use ($id, &$deletedName) {
                $state = $this->readJsonStateUnlocked();
                $list = $state['trainingSamples'] ?? [];
                $before = count($list);
                foreach ($list as $ts) {
                    if (($ts['id'] ?? '') === $id) {
                        $deletedName = (string)($ts['name'] ?? '');
                        break;
                    }
                }
                $state['trainingSamples'] = array_values(array_filter($list, static function ($ts) use ($id) {
                    return ($ts['id'] ?? '') !== $id;
                }));
                $isDeleted = count($state['trainingSamples']) < $before;
                if ($isDeleted) {
                    $this->writeJsonStateUnlocked($state);
                }
                return $isDeleted;
            });
        }

        if ($deleted) {
            $label = $deletedName !== '' ? "«{$deletedName}»" : $id;
            $this->addLog("Удален пользовательский образец ИИ: {$label}");
        }
        return $deleted;
    }

    public function resetDatabase(): void
    {
        if ($this->useSqlite) {
            $this->seedSqlite(false);
        } else {
            $this->withJsonLock(function () {
                $state = $this->readJsonStateUnlocked();
                $seed = getSeedData();
                $state['items'] = $seed['items'];
                $state['storagePoints'] = $seed['storagePoints'];
                $this->writeJsonStateUnlocked($state, true);
            });
        }
        $this->addLog('База сброшена к исходным данным database.js');
    }
}

$storage = new BureauStorage();
$action = (string)($_GET['action'] ?? '');

switch ($action) {
    case 'bootstrap':
        requireMethod('GET');
        enforceRateLimit('bootstrap', 90, 60);
        $admin = isAdmin();
        $adminCfg = loadAdminConfig();
        sendJson([
            'ok' => true,
            'engine' => $storage->getEngineName(),
            'adminConfigured' => $adminCfg !== null,
            'items' => $storage->getItems($admin),
            'storagePoints' => $storage->getStoragePoints(),
            'aiSettings' => $storage->getAiSettings(false),
            'trainingSamples' => $storage->getTrainingSamples($admin),
            'isAdmin' => $admin,
            'csrfToken' => $admin ? (string)($_SESSION['csrf_token'] ?? '') : null,
            'logs' => $admin ? $storage->getLogs() : [],
        ]);
        break;

    case 'create_item':
        requireMethod('POST');
        verifySameOrigin();
        enforceRateLimit('create_item', 12, 600);
        $in = getJsonInput(2621440);
        $item = $storage->createItem($in, isAdmin());
        sendJson(['ok' => true, 'item' => $item]);
        break;

    case 'get_contact':
        requireMethod('POST');
        verifySameOrigin();
        enforceRateLimit('get_contact', 25, 600);
        $in = getJsonInput(32768);
        $id = trim((string)($in['id'] ?? ''));
        if ($id === '') {
            sendJson(['ok' => false, 'error' => 'Не указан id'], 400);
        }
        $contact = $storage->getItemContact($id);
        if ($contact === null) {
            sendJson(['ok' => false, 'error' => 'Запись не найдена'], 404);
        }
        $storage->addLog("Запрошен контакт по карточке {$id}");
        sendJson(['ok' => true, 'contact' => $contact !== '' ? $contact : 'Контакт не указан (обратитесь на вахту 1 этажа)']);
        break;

    case 'mark_returned':
    case 'request_return':
        requireMethod('POST');
        verifySameOrigin();
        enforceRateLimit('request_return', 10, 600);
        $in = getJsonInput(65536);
        $id = trim((string)($in['id'] ?? ''));
        if ($id === '') {
            sendJson(['ok' => false, 'error' => 'Не указан id'], 400);
        }
        $note = (string)($in['note'] ?? '');
        $contact = (string)($in['contact'] ?? '');
        $ok = $storage->requestReturn($id, $note, $contact);
        if (!$ok) {
            sendJson(['ok' => false, 'error' => 'Карточка не найдена или уже отмечена как возвращённая'], 404);
        }
        sendJson(['ok' => true, 'pendingConfirmation' => true]);
        break;

    case 'admin_setup':
        requireMethod('POST');
        verifySameOrigin();
        enforceRateLimit('admin_setup', 5, 900);
        if (loadAdminConfig() !== null) {
            sendJson(['ok' => false, 'error' => 'Первичная настройка уже выполнена'], 403);
        }
        $in = getJsonInput(65536);
        $login = trim((string)($in['login'] ?? ''));
        $password = (string)($in['password'] ?? '');
        if (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $login)) {
            sendJson(['ok' => false, 'error' => 'Логин должен содержать от 3 до 50 латинских букв, цифр или _.-'], 400);
        }
        if (mb_strlen($password) < 8) {
            sendJson(['ok' => false, 'error' => 'Пароль должен содержать не менее 8 символов'], 400);
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if (!writeAdminConfig($login, $hash)) {
            sendJson(['ok' => false, 'error' => 'Не удалось сохранить конфигурацию администратора'], 500);
        }
        session_regenerate_id(true);
        $_SESSION['is_admin'] = true;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $storage->addLog("Выполнена первичная настройка администратора ({$login})");
        sendJson([
            'ok' => true,
            'isAdmin' => true,
            'adminConfigured' => true,
            'csrfToken' => $_SESSION['csrf_token'],
            'items' => $storage->getItems(true),
            'storagePoints' => $storage->getStoragePoints(),
            'aiSettings' => $storage->getAiSettings(false),
            'trainingSamples' => $storage->getTrainingSamples(true),
            'logs' => $storage->getLogs(),
        ]);
        break;

    case 'admin_login':
        requireMethod('POST');
        verifySameOrigin();
        $rl = checkRateLimit('admin_login_fail', 5, 900, false);
        if (!$rl['allowed']) {
            logSecurityEvent('Admin login blocked due to too many failed attempts');
            header('Retry-After: ' . $rl['retryAfter']);
            sendJson([
                'ok' => false,
                'error' => "Слишком много неудачных попыток входа. Повторите через {$rl['retryAfter']} сек.",
            ], 429);
        }

        $cfg = loadAdminConfig();
        if ($cfg === null) {
            sendJson([
                'ok' => false,
                'error' => 'Администратор не настроен. Выполните первичную настройку или создайте data/admin_config.php.',
                'adminNotConfigured' => true,
            ], 503);
        }

        $in = getJsonInput(65536);
        $login = trim((string)($in['login'] ?? ''));
        $password = (string)($in['password'] ?? '');

        $loginMatch = hash_equals($cfg['login'], $login);
        $passMatch = password_verify($password, $cfg['password_hash']);

        if ($loginMatch && $passMatch) {
            checkRateLimit('admin_login_fail', 5, 900, false, true);
            session_regenerate_id(true);
            $_SESSION['is_admin'] = true;
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $storage->addLog('Вход в админ-панель выполнен');
            sendJson([
                'ok' => true,
                'isAdmin' => true,
                'csrfToken' => $_SESSION['csrf_token'],
                'items' => $storage->getItems(true),
                'aiSettings' => $storage->getAiSettings(false),
                'trainingSamples' => $storage->getTrainingSamples(true),
                'logs' => $storage->getLogs(),
            ]);
        }

        checkRateLimit('admin_login_fail', 5, 900, true);
        logSecurityEvent("Failed admin login attempt for login={$login}");
        sendJson(['ok' => false, 'error' => 'Неверный логин или пароль.'], 401);
        break;

    case 'admin_logout':
        requireMethod('POST');
        if (isAdmin()) {
            $in = getJsonInput(32768);
            requireCsrf($in);
            $storage->addLog('Выход из админ-панели');
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        sendJson(['ok' => true, 'isAdmin' => false]);
        break;

    case 'update_item_status':
        requireMethod('POST');
        requireAdmin();
        $in = getJsonInput(65536);
        requireCsrf($in);
        $id = trim((string)($in['id'] ?? ''));
        $status = trim((string)($in['status'] ?? ''));
        $storage->updateItemStatus($id, $status);
        sendJson(['ok' => true, 'logs' => $storage->getLogs()]);
        break;

    case 'resolve_return_request':
        requireMethod('POST');
        requireAdmin();
        $in = getJsonInput(65536);
        requireCsrf($in);
        $id = trim((string)($in['id'] ?? ''));
        $decision = trim((string)($in['decision'] ?? ''));
        $storage->resolveReturnRequest($id, $decision);
        sendJson(['ok' => true, 'items' => $storage->getItems(true), 'logs' => $storage->getLogs()]);
        break;

    case 'delete_item':
        requireMethod('POST');
        requireAdmin();
        $in = getJsonInput(65536);
        requireCsrf($in);
        $id = trim((string)($in['id'] ?? ''));
        $storage->deleteItem($id);
        sendJson(['ok' => true, 'logs' => $storage->getLogs()]);
        break;

    case 'save_ai_settings':
        requireMethod('POST');
        requireAdmin();
        $in = getJsonInput(65536);
        requireCsrf($in);
        $settings = $storage->saveAiSettings($in);
        sendJson(['ok' => true, 'aiSettings' => $settings, 'logs' => $storage->getLogs()]);
        break;

    case 'add_storage_point':
        requireMethod('POST');
        requireAdmin();
        $in = getJsonInput(65536);
        requireCsrf($in);
        $sp = $storage->addStoragePoint($in);
        sendJson(['ok' => true, 'storagePoint' => $sp, 'logs' => $storage->getLogs()]);
        break;

    case 'update_storage_point':
        requireMethod('POST');
        requireAdmin();
        $in = getJsonInput(65536);
        requireCsrf($in);
        $sp = $storage->updateStoragePoint($in);
        sendJson(['ok' => true, 'storagePoint' => $sp, 'logs' => $storage->getLogs()]);
        break;

    case 'delete_storage_point':
        requireMethod('POST');
        requireAdmin();
        $in = getJsonInput(65536);
        requireCsrf($in);
        $id = trim((string)($in['id'] ?? ''));
        $storage->deleteStoragePoint($id);
        sendJson(['ok' => true, 'logs' => $storage->getLogs()]);
        break;

    case 'add_training_sample':
        requireMethod('POST');
        requireAdmin();
        $in = getJsonInput(2621440);
        requireCsrf($in);
        $sample = $storage->addTrainingSample($in);
        sendJson(['ok' => true, 'sample' => $sample, 'logs' => $storage->getLogs()]);
        break;

    case 'delete_training_sample':
        requireMethod('POST');
        requireAdmin();
        $in = getJsonInput(65536);
        requireCsrf($in);
        $id = trim((string)($in['id'] ?? ''));
        $storage->deleteTrainingSample($id);
        sendJson(['ok' => true, 'logs' => $storage->getLogs()]);
        break;

    case 'reset_db':
        requireMethod('POST');
        requireAdmin();
        $in = getJsonInput(32768);
        requireCsrf($in);
        $storage->resetDatabase();
        sendJson([
            'ok' => true,
            'items' => $storage->getItems(true),
            'storagePoints' => $storage->getStoragePoints(),
            'logs' => $storage->getLogs(),
        ]);
        break;

    case 'ai_proxy':
        requireMethod('POST');
        verifySameOrigin();
        enforceRateLimit('ai_proxy_min', 12, 60);
        enforceRateLimit('ai_proxy_hour', 50, 3600);

        $ai = $storage->getAiSettings(true);
        if (!empty($ai['maintenanceMode'])) {
            sendJson(['ok' => false, 'error' => 'Режим технических работ'], 503);
        }
        if ($ai['provider'] === 'demo' || empty($ai['apiKey'])) {
            sendJson(['ok' => false, 'fallbackDemo' => true]);
        }
        if (!function_exists('curl_init')) {
            sendJson(['ok' => false, 'error' => 'Внешний ИИ-сервис временно недоступен на сервере', 'fallbackDemo' => true], 500);
        }

        $in = getJsonInput(2621440);
        $prompt = mb_substr(trim((string)($in['prompt'] ?? '')), 0, 12000);
        if ($prompt === '') {
            sendJson(['ok' => false, 'error' => 'Пустой запрос к ИИ'], 400);
        }
        $img = isset($in['image']) && is_string($in['image']) ? validateAndNormalizeImage($in['image']) : null;

        if ($ai['provider'] === 'gemini') {
            $parts = [['text' => $prompt]];
            if ($img !== null && strpos($img, ',') !== false) {
                [$meta, $b64] = explode(',', $img, 2);
                $mime = preg_match('#^data:(image/[a-z]+);base64$#i', $meta, $mm) ? strtolower($mm[1]) : 'image/jpeg';
                $parts[] = ['inline_data' => ['mime_type' => $mime, 'data' => $b64]];
            }
            $model = preg_replace('/[^a-zA-Z0-9._:-]/', '', (string)($ai['model'] ?: 'gemini-1.5-flash'));
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent?key=' . rawurlencode($ai['apiKey']);
            $body = json_encode([
                'contents' => [['parts' => $parts]],
                'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 1024],
            ], JSON_UNESCAPED_UNICODE);
            $headers = ['Content-Type: application/json'];
        } else {
            $content = [['type' => 'text', 'text' => $prompt]];
            if ($img !== null) {
                $content[] = ['type' => 'image_url', 'image_url' => ['url' => $img]];
            }
            $url = 'https://openrouter.ai/api/v1/chat/completions';
            $body = json_encode([
                'model' => $ai['model'] ?: 'google/gemini-2.0-flash-001',
                'messages' => [['role' => 'user', 'content' => $content]],
                'temperature' => 0.2,
                'max_tokens' => 1024,
            ], JSON_UNESCAPED_UNICODE);
            $headers = [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $ai['apiKey'],
            ];
        }

        $ch = curl_init($url);
        $respBuffer = '';
        $maxRespBytes = 1048576; // 1 МБ лимит ответа провайдера
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_WRITEFUNCTION => static function ($chHandle, $chunk) use (&$respBuffer, $maxRespBytes) {
                if (strlen($respBuffer) + strlen($chunk) > $maxRespBytes) {
                    return 0;
                }
                $respBuffer .= $chunk;
                return strlen($chunk);
            },
        ]);
        $execOk = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErrNo = curl_errno($ch);
        curl_close($ch);

        if ($execOk === false || $curlErrNo !== 0) {
            logSecurityEvent("ai_proxy curl error errno={$curlErrNo} provider={$ai['provider']}");
            sendJson(['ok' => false, 'error' => 'Внешний ИИ-провайдер не ответил вовремя', 'fallbackDemo' => true], 502);
        }
        if ($httpCode < 200 || $httpCode >= 300) {
            logSecurityEvent("ai_proxy provider HTTP {$httpCode} provider={$ai['provider']}");
            sendJson(['ok' => false, 'error' => 'Внешний ИИ-провайдер временно недоступен', 'fallbackDemo' => true], 502);
        }

        $data = json_decode($respBuffer, true);
        $replyText = $ai['provider'] === 'gemini'
            ? ($data['candidates'][0]['content']['parts'][0]['text'] ?? '')
            : ($data['choices'][0]['message']['content'] ?? '');

        if (!is_string($replyText) || trim($replyText) === '') {
            sendJson(['ok' => false, 'error' => 'Пустой ответ от ИИ-провайдера', 'fallbackDemo' => true], 502);
        }
        sendJson(['ok' => true, 'replyText' => $replyText]);
        break;

    default:
        sendJson(['ok' => false, 'error' => 'Неизвестное действие API'], 400);
}

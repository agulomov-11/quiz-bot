<?php
/**
 * Sahifa va uning so'rovlari. Ishga tushirish: php -S 127.0.0.1:8788 api.php (Windows'da run-tunnel.ps1 yoqadi)
 *
 * GET / sahifani beradi, POST so'rovlarda Telegram imzosi tekshiriladi. Bu skript hech qachon false qaytarmaydi,
 * shuning uchun papkadagi boshqa fayllar (config.php, data/) tashqariga berilmaydi.
 */
ini_set('display_errors', '0');
require __DIR__ . '/src/load.php';
$config = require __DIR__ . '/config.php';
date_default_timezone_set($config['timezone']);

function answer(int $code, array $data): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if ($path === '/health') {
        header('Access-Control-Allow-Origin: *'); // docs/index.html shu bilan manzil ishlayotganini biladi
        answer(200, ['service' => 'quiz']); // ishlab turganini tekshirish uchun
    }
    if (preg_match('~^/ovoz/([a-z0-9-]{1,80})\.mp3$~D', (string) $path, $m) && is_file($mp3 = __DIR__ . "/page/ovoz/{$m[1]}.mp3")) {
        header('Content-Type: audio/mpeg');
        header('Content-Length: ' . filesize($mp3));
        header('Cache-Control: public, max-age=604800'); // telefon har safar qayta yuklamasin
        readfile($mp3);
        exit;
    }
    if ($path !== '/') {
        answer(404, ['ok' => false]);
    }
    header('Content-Type: text/html; charset=utf-8');
    header("Content-Security-Policy: default-src 'none'; script-src 'unsafe-inline' https://telegram.org; style-src 'unsafe-inline'; img-src data: blob: https://t.me https://*.telegram.org; media-src blob:; connect-src 'self'; base-uri 'none'; form-action 'none'");
    readfile(__DIR__ . '/page/index.html');
    exit;
}

$user = InitData::user((string) ($_SERVER['HTTP_X_INIT_DATA'] ?? ''), $config['token'], time());
if ($user === null) {
    answer(401, ['ok' => false, 'error' => 'Botdan qayta oching.']);
}
$db   = new Database(__DIR__ . '/data/quiz.sqlite');
// Bola qisqa so'rov yuboradi, o'qituvchi fayl ham (5 MB fayl base64 da ~7 MB)
$limit = PageApi::isTeacher($config, $db, (int) $user['id']) ? 7_500_000 : 4096;
$body  = file_get_contents('php://input', false, null, 0, $limit + 1);
$in    = strlen($body) <= $limit ? json_decode($body, true) : null;
if (!is_array($in)) {
    answer(400, ['ok' => false, 'error' => "So'rov juda katta yoki noto'g'ri."]);
}

ob_start(); // tasodifiy ogohlantirish JSON'ga aralashmasin
try {
    $api = new PageApi($db, $config, __DIR__ . '/data/jobs', trim((string) @file_get_contents(__DIR__ . '/data/bot-name.txt')));
    $result = $api->handle($user, $in);
    ob_end_clean();
    answer(200, $result);
} catch (Throwable $e) {
    ob_end_clean();
    error_log("api: {$e->getMessage()} ({$e->getFile()}:{$e->getLine()})");
    answer(500, ['ok' => false, 'error' => "Xatolik bo'ldi. Qayta urinib ko'ring."]);
}

<?php
/**
 * Quiz bot (long polling usuli). Ishga tushirish: php bot.php, to'xtatish: Ctrl + C
 * AI va xabar tarqatish ishlarini alohida worker.php bajaradi, uni shu skript yoqadi.
 */
require __DIR__ . '/src/load.php';

if (!file_exists(__DIR__ . '/config.php')) {
    exit("config.php topilmadi. config.example.php ni config.php ga nusxalang va tokenni yozing.\n");
}
$config = require __DIR__ . '/config.php';
date_default_timezone_set($config['timezone']);
$data = __DIR__ . '/data';
foreach ([$data, "{$data}/backup"] as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir);
    }
}

$tg = new Telegram($config['token']);
$db = new Database("{$data}/quiz.sqlite");
$me = $tg->request('getMe');
if (empty($me['ok'])) {
    exit("Bot ishga tushmadi. Token va internetni tekshiring.\n");
}
file_put_contents("{$data}/bot-name.txt", $me['result']['username']);
echo "Bot ishga tushdi: @{$me['result']['username']}  (to'xtatish: Ctrl + C)\n";
if (empty($config['admin_id'])) {
    echo "Eslatma: admin_id yozilmagan. Botga /myid yozing va raqamni config.php ga qo'ying.\n";
}
$tg->request('setMyCommands', ['commands' => [['command' => 'start', 'description' => 'Testlarni ochish']]]);

try {
    $fixed = $db->refreshReady((new Library(__DIR__ . '/kitoblar'))->all());
    echo $fixed > 0 ? "Tayyor testlar yangilandi: {$fixed} ta\n" : '';
} catch (Throwable $e) {
    echo "XATO (tayyor testlar): {$e->getMessage()}\n";
}

file_put_contents("{$data}/parents-on.txt", '1'); // sahifa ota-ona havolasini shundan keyin ko'rsatadi

$bot    = new QuizBot($tg, $db, $config, $data);
$run    = bin2hex(random_bytes(8)); // worker shu belgi o'zgarsa yoki eskirsa, o'zi to'xtaydi
$worker = null;
$url    = null;
$offset = 0;
$publishedAt = 0;
while (true) {
    file_put_contents("{$data}/bot-alive.txt", $run);
    if ($worker === null || !proc_get_status($worker)['running']) {
        $worker = proc_open([PHP_BINARY, __DIR__ . '/worker.php', $run], [], $pipes) ?: null;
    }

    // Tunnel manzili yangilansa, chatdagi «Ochish» tugmasi ham yangisiga o'tadi
    $now = QuizBot::pageUrl($config, $data);
    if ($now !== $url) {
        $set = $tg->request('setChatMenuButton', ['menu_button' => $now === ''
            ? ['type' => 'commands']
            : ['type' => 'web_app', 'text' => 'Ochish', 'web_app' => ['url' => $now]]]);
        if (!empty($set['ok'])) {
            $url = $now;
            echo $now === '' ? "Sahifa hali ochilmagan\n" : "Sahifa: {$now}\n";
        }
    }

    // BotFather'dagi doimiy sahifa (docs/) shu manzilni GitHub'dan o'qiydi
    if (!empty($config['publish_address']) && $now !== '' && time() - $publishedAt >= 60
        && $now !== rtrim((string) @file_get_contents("{$data}/published-url.txt"), '/') . '/') {
        $publishedAt = time();
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/publish.php');
        pclose(popen(PHP_OS_FAMILY === 'Windows' ? "start /B \"\" {$command} >NUL 2>&1" : "{$command} >/dev/null 2>&1 &", 'r'));
    }

    // Bazaning kunlik nusxasi, oxirgi 14 tasi saqlanadi
    $copy = "{$data}/backup/" . date('Y-m-d') . '.sqlite';
    if (!file_exists($copy)) {
        try {
            $db->backup($copy);
            array_map('unlink', array_slice(array_reverse(glob("{$data}/backup/*.sqlite")), 14));
        } catch (Throwable $e) {
            echo "XATO (nusxa): {$e->getMessage()}\n";
        }
    }

    $updates = $tg->request('getUpdates', ['offset' => $offset, 'timeout' => $now === '' ? 3 : 20, 'allowed_updates' => ['message']]);
    if (empty($updates['ok'])) {
        sleep(3); // internet uzilsa, biroz kutib qayta urinamiz
        continue;
    }
    foreach ($updates['result'] as $update) {
        $offset = $update['update_id'] + 1;
        try {
            $bot->handleUpdate($update);
        } catch (Throwable $e) {
            // Bitta xato butun botni to'xtatib qo'ymasligi uchun
            echo "XATO: {$e->getMessage()} ({$e->getFile()}:{$e->getLine()})\n";
        }
    }
}

<?php
/**
 * Uzoq ishlar: AI test tuzishi va bolalarga xabar. bot.php o'zi yoqadi, qo'lda yoqish shart emas.
 * Alohida jarayon: AI javobini kutayotganda bot ham, sahifa ham to'xtab qolmaydi.
 */
require __DIR__ . '/src/load.php';
$config = require __DIR__ . '/config.php';
date_default_timezone_set($config['timezone']);
$data = __DIR__ . '/data';
$run  = $argv[1] ?? exit("worker.php ni bot.php yoqadi\n");

$lock = fopen("{$data}/worker.lock", 'c');
flock($lock, LOCK_EX); // eskisi to'xtaguncha kutadi: ikkita worker bir vaqtda ishlamaydi

$db = new Database("{$data}/quiz.sqlite");
$tg = new Telegram($config['token']);
$db->failRunning();
$alive = function () use ($data, $run): bool {
    clearstatcache();
    $file = "{$data}/bot-alive.txt";
    return @file_get_contents($file) === $run && time() - (int) @filemtime($file) < 180;
};

while ($alive()) {
    $job = $db->takeJob();
    if ($job === null) {
        sleep(1);
        continue;
    }
    $p     = $job['params'];
    $url   = QuizBot::pageUrl($config, $data);
    $test  = null;
    $error = null;
    try {
        if ($job['kind'] === 'ai') {
            if (!is_file(__DIR__ . '/vendor/autoload.php')) {
                throw new RuntimeException("AI kutubxonasi o'rnatilmagan: bot papkasida «composer install» ni bajaring.");
            }
            require_once __DIR__ . '/vendor/autoload.php';
            $made = (new AiMaker($config))->make($p, $p['path'] === null ? null : file_get_contents($p['path']));
            $test = $db->addTest($p['class'], $made['title'], $made['questions'], $p['subject'] ?? null);
        } else {
            $t = $db->test($p['test']);
            foreach ($t !== null && $t['published'] ? $db->children((int) $t['class_id']) : [] as $child) {
                if (!$child['blocked']) {
                    $tg->sendMessage((int) $child['user_id'], '🎉 Yangi test: <b>' . htmlspecialchars($t['title']) . '</b>',
                        QuizBot::openButton($url, '🎈 Boshlash', "?t={$t['id']}"));
                    usleep(50_000); // Telegram chegarasi: sekundiga 30 tagacha
                }
            }
        }
    } catch (RuntimeException $e) {
        $error = $e instanceof PDOException ? "Xatolik bo'ldi. Qayta urinib ko'ring." : $e->getMessage();
        echo "XATO (AI): {$e->getMessage()} | " . ($e->getPrevious()?->getMessage() ?? '') . "\n";
    } catch (Throwable $e) {
        $error = "Xatolik bo'ldi. Qayta urinib ko'ring.";
        echo "XATO (worker): {$e->getMessage()} ({$e->getFile()}:{$e->getLine()})\n";
    }
    if (!empty($p['path'])) {
        @unlink($p['path']);
    }
    $db->finishJob((int) $job['id'], $test, $error);
    if ($job['kind'] === 'ai') {
        // O'qituvchi sahifani yopib qo'ygan bo'lishi mumkin
        $test === null
            ? $tg->sendMessage((int) $job['user_id'], '⚠️ ' . htmlspecialchars($error))
            : $tg->sendMessage((int) $job['user_id'], '✨ AI test tayyor: <b>' . htmlspecialchars($made['title']) . '</b>, ' . count($made['questions'])
                . " ta savol.\nBolalarga ochishdan oldin tekshirib chiqing.", QuizBot::openButton($url, '✏️ Tekshirish', "?t={$test}"));
    }
}

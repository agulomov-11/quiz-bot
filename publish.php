<?php
/**
 * Sahifaning hozirgi manzilini (data/api-url.txt) GitHub'dagi "manzil" tarmog'iga yozadi, docs/index.html uni o'qiydi.
 * bot.php manzil o'zgarganda alohida jarayonda ishga tushiradi. Tarmoqda doim bitta fayl va bitta commit turadi,
 * "main" ga tegmaydi, boshqa hech narsa yuklanmaydi. Natija: data/publish.log
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
chdir(__DIR__);
putenv('GIT_TERMINAL_PROMPT=0'); // parol so'rab osilib qolmasin
putenv('GCM_INTERACTIVE=never');

function git(array $args, string $input = ''): string
{
    $process = proc_open(['git', ...$args], [['pipe', 'r'], ['pipe', 'w'], ['redirect', 1]], $pipes);
    fwrite($pipes[0], $input);
    fclose($pipes[0]);
    $output = trim(stream_get_contents($pipes[1]));
    fclose($pipes[1]);
    if (proc_close($process) !== 0) {
        throw new RuntimeException("git {$args[0]}: {$output}");
    }
    return $output;
}

$lock = fopen('data/publish.lock', 'c');
if (!flock($lock, LOCK_EX | LOCK_NB)) {
    exit; // oldingi yuklash tugamagan
}
try {
    $url = trim((string) @file_get_contents('data/api-url.txt'));
    if (!preg_match('#^https://[a-z0-9-]+\.trycloudflare\.com$#', $url)) {
        throw new RuntimeException("manzil yo'q");
    }
    $blob   = git(['hash-object', '-w', '--stdin'], $url);
    $tree   = git(['mktree'], "100644 blob {$blob}\tmanzil.txt\n");
    $commit = git(['-c', 'user.name=quiz-bot', '-c', 'user.email=bot@localhost', 'commit-tree', $tree, '-m', 'Sahifa manzili']);
    git(['-c', 'http.lowSpeedLimit=1', '-c', 'http.lowSpeedTime=20', 'push', '--force', 'origin', "{$commit}:refs/heads/manzil"]);
    file_put_contents('data/published-url.txt', $url, LOCK_EX);
    $result = 'OK';
} catch (Throwable $e) {
    $result = 'XATO ' . $e->getMessage();
}
file_put_contents('data/publish.log', date('Y-m-d H:i:s') . " {$result}\n");

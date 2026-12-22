<?php
// Hamma testlarni botning o'z o'quvchisi bilan tekshiradi, misollarning javobini qayta hisoblaydi: php kitoblar/tekshir.php
require dirname(__DIR__) . '/src/Questions.php';
require dirname(__DIR__) . '/src/FileImport.php';

/** "8 + (7 − 2) × 3" ni hisoblaydi. Misol bo'lmasa null. */
function hisobla(string $s): ?int
{
    $s = str_replace([' ', '−', ':'], ['', '-', '/'], $s);
    while (preg_match('/\((\d+(?:[-+×\/]\d+)*)\)/u', $s, $m)) {
        $s = str_replace($m[0], (string) hisobla($m[1]), $s);
    }
    if (!preg_match('/^\d+(?:[-+×\/]\d+)*$/u', $s)) {
        return null;
    }
    $sum = 0;
    preg_match_all('/([-+]?)(\d+(?:[×\/]\d+)*)/u', $s, $parts, PREG_SET_ORDER);
    foreach ($parts as [, $sign, $part]) {
        preg_match_all('/([×\/]?)(\d+)/u', $part, $nums, PREG_SET_ORDER);
        $value = 1;
        foreach ($nums as [, $op, $n]) {
            $value = $op === '/' ? intdiv($value, (int) $n) : $value * (int) $n;
        }
        $sum += $sign === '-' ? -$value : $value;
    }
    return $sum;
}

/** Misolning javobi to'g'rimi. Hisoblab bo'lmaydigan savol bo'lsa null. */
function togri(array $q): ?bool
{
    $answer = $q['o'][$q['c']];
    if (preg_match('/^(?:.*[🍒🌸] )?([\d ()+−×:]+) = \?$/u', $q['q'], $m)) {
        return hisobla($m[1]) === (int) $answer;
    }
    if (preg_match("/^□ o'rnida qaysi son\? (.+) = (.+)$/u", $q['q'], $m)) {
        return hisobla(str_replace('□', $answer, $m[1])) === hisobla(str_replace('□', $answer, $m[2]));
    }
    if (preg_match("/^Qaysi belgi to'g'ri\? (.+) □ (.+)$/u", $q['q'], $m)) {
        return ['<', '=', '>'][(hisobla($m[1]) <=> hisobla($m[2])) + 1] === $answer;
    }
    return null;
}

$bad = $sums = 0;
$files = glob(__DIR__ . '/*/*/testlar/*.txt');
foreach ($files as $file) {
    $name = substr($file, strlen(__DIR__) + 1);
    try {
        $text   = file_get_contents($file);
        $test   = FileImport::read(basename($file), $text);
        $count  = count($test['questions']);
        $wanted = preg_match_all('/^\s*\d+[.)]\s/m', $text); // raqamlangan savollar soni
        $left   = Questions::unanswered($test['questions']);
        $same   = $count - count(array_unique(array_column($test['questions'], 'q')));
        $wrong  = [];
        foreach ($left === 0 ? $test['questions'] : [] as $n => $q) {
            $right = togri($q);
            $sums += (int) ($right !== null);
            if ($right === false) {
                $wrong[] = $n + 1;
            }
        }
        $ok     = $wrong === [] && $count === $wanted && $left === 0 && $same === 0 && $test['skipped'] === 0;
        echo ($ok ? 'OK    ' : 'XATO  ') . "{$name}: {$count}/{$wanted} savol, javobsiz {$left}, takror {$same}" . ($wrong === [] ? '' : ', JAVOBI XATO: ' . implode(', ', $wrong)) . "\n";
    } catch (InvalidArgumentException $e) {
        $ok = false;
        echo "XATO  {$name}: {$e->getMessage()}\n";
    }
    $bad += (int) !$ok;
}
echo count($files) . " ta fayl, {$sums} ta misol qayta hisoblandi, {$bad} ta xato\n";
exit($bad === 0 ? 0 : 1);

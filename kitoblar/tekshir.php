<?php
// Hamma testlarni botning o'z o'quvchisi bilan tekshiradi: php kitoblar/tekshir.php
require dirname(__DIR__) . '/src/Questions.php';
require dirname(__DIR__) . '/src/FileImport.php';

$bad   = 0;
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
        $ok     = $count === $wanted && $left === 0 && $same === 0 && $test['skipped'] === 0;
        echo ($ok ? 'OK    ' : 'XATO  ') . "{$name}: {$count}/{$wanted} savol, javobsiz {$left}, takror {$same}\n";
    } catch (InvalidArgumentException $e) {
        $ok = false;
        echo "XATO  {$name}: {$e->getMessage()}\n";
    }
    $bad += (int) !$ok;
}
echo count($files) . ' ta fayl, ' . $bad . " ta xato\n";
exit($bad === 0 ? 0 : 1);

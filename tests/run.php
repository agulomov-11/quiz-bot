<?php
// Hamma testlar: php tests/run.php
// Soxta Telegram, soxta AI va vaqtinchalik baza bilan ishlaydi: haqiqiy bazaga, tokenga va pulga tegmaydi.
require dirname(__DIR__) . '/src/load.php';
date_default_timezone_set('Asia/Tashkent');
set_error_handler(function ($n, $m, $f, $l) { if (!(error_reporting() & $n)) return false; throw new ErrorException("$m ($f:$l)"); });

$count = $bad = 0;
function check(string $name, bool $ok, mixed $got = null): void
{
    global $count, $bad;
    $count++;
    if (!$ok) {
        $bad++;
        echo "XATO  {$name}  " . json_encode($got, JSON_UNESCAPED_UNICODE) . "\n";
    }
}
function fails(callable $f, string $class = InvalidArgumentException::class): bool
{
    try { $f(); return false; } catch (Throwable $e) { return $e instanceof $class; }
}
/** Bitta savolni qisqa yozuvda: "savol|a|b*|c" */
function brief(array $qs): array
{
    return array_map(fn($q) => implode('|', [$q['q'], ...array_map(fn($o, $i) => $o . ($i === $q['c'] ? '*' : ''), $q['o'], array_keys($q['o']))]), $qs);
}
function zip(array $files): string
{
    $body = $dir = '';
    foreach ($files as $name => $text) {
        $z = gzdeflate($text);
        $h = pack('vvvvvVVVvv', 20, 0, 8, 0, 0, crc32($text), strlen($z), strlen($text), strlen($name), 0);
        $dir  .= "PK\x01\x02" . pack('v', 20) . $h . pack('vvvVV', 0, 0, 0, 0, strlen($body)) . $name;
        $body .= "PK\x03\x04" . $h . $name . $z;
    }
    return $body . $dir . "PK\x05\x06" . pack('vvvvVVv', 0, 0, count($files), count($files), strlen($dir), strlen($body), 0);
}

// ---------- Matn ----------
$text = fn(string $t) => brief(FileImport::fromText($t)[0]);
foreach ([
    'oddiy'             => ["1. Qaysi biri meva?\nA) Sabzi\nB) Olma\nC) Non\nJavob: B\n\n2) 2+2=?\nA) 3\nB) 4\nJavob: 4", ['Qaysi biri meva?|Sabzi|Olma*|Non', '2+2=?|3|4*']],
    'yulduzcha'         => ["1. Poytaxt?\n*A) Toshkent\nB) Andijon\n2. Rang?\nA) Ko'k\nB) Tosh +", ['Poytaxt?|Toshkent*|Andijon', "Rang?|Ko'k|Tosh*"]],
    'bitta qatorda'     => ["1. 5-3=? A) 1 B) 2 C) 3\nJavob: B\n2. 1+1=? a) 2 b) 3\njavob: a", ['5-3=?|1|2*|3', '1+1=?|2*|3']],
    'kalit oxirida'     => ["1. X?\nA) p\nB) q\n2. Y?\nA) r\nB) s\n\nJavoblar: 1-A, 2-B", ['X?|p*|q', 'Y?|r|s*']],
    'kalit ustunda'     => ["1. X?\nA) p\nB) q\n2. Y?\nA) r\nB) s\nJavoblar\n1. B\n2. A", ['X?|p|q*', 'Y?|r*|s']],
    'kirillcha'         => ["1. Қайси?\nА) бир\nБ) икки\nВ) уч\nJavob: В", ['Қайси?|бир|икки|уч*']],
    'kirill harfli ABC' => ["1. X?\nА) p\nВ) q\nС) r\nJavob: B", ['X?|p|q*|r']],
    'minus plyus'       => ["1. Hayvon?\n- stol\n+ mushuk\n- tosh", ['Hayvon?|stol|mushuk*|tosh']],
    'manfiy son'        => ["1. 3-5=?\nA) -2\nB) 2\nJavob: A", ['3-5=?|-2*|2']],
    'HEMIS'             => ["Savol bir\n====\n# to'g'ri\n====\nxato\n++++\nSavol ikki\n====\na\n====\n#b\n++++\n", ["Savol bir|to'g'ri*|xato", 'Savol ikki|a|b*']],
    'raqamsiz'          => ["Matematika testi\n\nNechta oyoq?\nA) 2\nB) 4\n\nQaysi rang?\nA) qizil\nB) non", ['Nechta oyoq?|2|4', 'Qaysi rang?|qizil|non']],
    'uzun savol'        => ["1. Alida 3 olma bor.\nU yana 2 ta oldi. Nechta bo'ldi?\nA) 5\nB) 6\nTo'g'ri javob: A", ["Alida 3 olma bor. U yana 2 ta oldi. Nechta bo'ldi?|5*|6"]],
    'javobsiz'          => ["1. X?\nA) p\nB) q", ['X?|p|q']],
    'qavsda'            => ["1. X?\nA) p\nB) q (to'g'ri)", ['X?|p|q*']],
    'CRLF'              => ["1. X?\r\nA) p\r\nB) q\r\nJavob: A\r\n", ['X?|p*|q']],
    'oddiy insho'       => ["Bugun havo yaxshi. Biz bog'ga bordik.\nKeyin uyga qaytdik.", []],
] as $name => [$in, $want]) {
    check("matn: {$name}", $text($in) === $want, $text($in));
}
check('matn: tashlab ketilgan sanaladi', FileImport::fromText("1. X?\nA) p\n2. Y?\nA) r\nB) s")[1] === 1);
check('fayl: savolsiz', fails(fn() => FileImport::read('a.txt', 'salom')));
check('fayl: eski doc', fails(fn() => FileImport::read('a.doc', 'x')));
check('fayl: exe', fails(fn() => FileImport::read('a.exe', 'x')));
check('fayl: katta', fails(fn() => FileImport::read('a.txt', str_repeat('a', FileImport::MAX_BYTES + 1))));
check('fayl: 1251', brief(FileImport::read('t.txt', mb_convert_encoding("1. Что?\nА) да\nБ) нет\nОтвет: Б", 'Windows-1251', 'UTF-8'))['questions']) === ['Что?|да|нет*']);
check('fayl: UTF-16', brief(FileImport::read('t.txt', "\xFF\xFE" . mb_convert_encoding("1. X?\nA) p\nB) q", 'UTF-16LE', 'UTF-8'))['questions']) === ['X?|p|q']);

// ---------- Word ----------
$W = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"';
$p = fn($t, $num = '', $b = false) => '<w:p>' . ($num !== '' ? "<w:pPr><w:numPr><w:ilvl w:val=\"{$num[0]}\"/><w:numId w:val=\"1\"/></w:numPr></w:pPr>" : '') . '<w:r>' . ($b ? '<w:rPr><w:b/></w:rPr>' : '') . "<w:t>{$t}</w:t></w:r></w:p>";
$docx = fn($body) => zip([
    'word/document.xml'  => "<?xml version=\"1.0\"?><w:document {$W}><w:body>{$body}</w:body></w:document>",
    'word/numbering.xml' => "<w:numbering {$W}><w:abstractNum w:abstractNumId=\"0\"><w:lvl w:ilvl=\"0\"><w:numFmt w:val=\"decimal\"/></w:lvl><w:lvl w:ilvl=\"1\"><w:numFmt w:val=\"upperLetter\"/></w:lvl></w:abstractNum><w:num w:numId=\"1\"><w:abstractNumId w:val=\"0\"/></w:num></w:numbering>",
]);
$r = FileImport::read('Ona tili.docx', $docx($p('Birinchi?', '0') . $p('ha', '1') . $p("yo'q", '1', true) . $p('Ikkinchi?', '0', true) . $p('bir', '1', true) . $p('ikki', '1')));
check('word: avto raqam va qalin javob', brief($r['questions']) === ["Birinchi?|ha|yo'q*", 'Ikkinchi?|bir*|ikki'] && $r['title'] === 'Ona tili', $r);
$r = FileImport::read('a.docx', $docx($p('1. X?', '', true) . $p('A) p', '', true) . $p('B) q', '', true)));
check('word: hammasi qalin bo\'lsa taxmin qilinmaydi', brief($r['questions']) === ['X?|p|q'], $r);
$r = FileImport::read('a.docx', $docx($p('1. X?') . $p('A) p') . $p('B) q', '', true) . $p('Javob: A')));
check('word: aniq javob qalindan ustun', brief($r['questions']) === ['X?|p*|q'], $r);
$styled = fn($s, $t) => "<w:p><w:pPr><w:pStyle w:val=\"{$s}\"/></w:pPr><w:r><w:t>{$t}</w:t></w:r></w:p>";
$r = FileImport::read('a.docx', zip([
    'word/document.xml'  => "<w:document {$W}><w:body>" . $styled('Heading1', 'Matematika') . $styled('ListNumber', 'X?') . $p('A) p') . $p('B) q') . $styled('ListNumber', 'Y?') . $p('A) r') . $p('B) s') . $p('Javoblar: 1-B, 2-A') . '</w:body></w:document>',
    'word/styles.xml'    => "<w:styles {$W}><w:style w:styleId=\"ListNumber\"><w:pPr><w:numPr><w:numId w:val=\"1\"/></w:numPr></w:pPr></w:style></w:styles>",
    'word/numbering.xml' => "<w:numbering {$W}><w:abstractNum w:abstractNumId=\"0\"><w:lvl w:ilvl=\"0\"><w:numFmt w:val=\"decimal\"/></w:lvl></w:abstractNum><w:num w:numId=\"1\"><w:abstractNumId w:val=\"0\"/></w:num></w:numbering>",
]));
check('word: stildagi raqam va sarlavha', brief($r['questions']) === ['X?|p|q*', 'Y?|r*|s'], $r);
check('word: DOCTYPE rad', fails(fn() => FileImport::read('a.docx', zip(['word/document.xml' => '<!DOCTYPE a [<!ENTITY x SYSTEM "file:///etc/passwd">]><a>&x;</a>']))));
check('word: buzilgan', fails(fn() => FileImport::read('a.docx', 'PK salom')) && fails(fn() => FileImport::read('a.docx', substr($docx($p('1. X?')), 0, 200))));
check('word: bomba', fails(fn() => FileImport::read('a.docx', zip(['word/document.xml' => str_repeat(' ', 25_000_000)]))));

// ---------- Excel va CSV ----------
$xlsx = function (array $rows): string {
    $s = [];
    $x = '';
    foreach ($rows as $i => $row) {
        $x .= '<row>';
        foreach ($row as $j => $v) {
            $ref = chr(65 + $j) . ($i + 1);
            if (is_int($v)) { $x .= "<c r=\"{$ref}\"><v>{$v}</v></c>"; }
            elseif ($v !== '') { $s[] = "<si><t>{$v}</t></si>"; $x .= "<c r=\"{$ref}\" t=\"s\"><v>" . (count($s) - 1) . '</v></c>'; }
        }
        $x .= '</row>';
    }
    $ns = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
    return zip(['xl/worksheets/sheet1.xml' => "<worksheet {$ns}><sheetData>{$x}</sheetData></worksheet>", 'xl/sharedStrings.xml' => "<sst {$ns}>" . implode('', $s) . '</sst>']);
};
foreach ([
    'sarlavhali'    => [[['Savol', 'A', 'B', 'C', "To'g'ri javob"], ['2+2', 3, 4, 5, 'B'], ['Meva?', 'olma', 'tosh', '', 'A']], ['2+2|3|4*|5', 'Meva?|olma*|tosh']],
    'javob 1..3'    => [[['№', 'Savol', 'Javob 1', 'Javob 2', "To'g'ri"], [1, 'X?', 'p', 'q', 2]], ['X?|p|q*']],
    'sarlavhasiz'   => [[['X?', 'p', 'q', 'r', 'C'], ['2+3', 4, 5, 6, 5]], ['X?|p|q|r*', '2+3|4|5*|6']],
    'tartib raqami' => [[[1, 'X?', 'p', 'q'], [2, 'Y?', 'r', 's']], ['X?|p|q', 'Y?|r|s']],
] as $name => [$rows, $want]) {
    $got = brief(FileImport::read('a.xlsx', $xlsx($rows))['questions']);
    check("excel: {$name}", $got === $want, $got);
}
check('csv', brief(FileImport::read('a.csv', "\xEF\xBB\xBFSavol;A;B;Javob\n\"X; Y?\";p;q;q\n")['questions']) === ['X; Y?|p|q*']);

// ---------- Imzo ----------
function sign(array $f, string $token): string
{
    ksort($f);
    $s = implode("\n", array_map(fn($k, $v) => "$k=$v", array_keys($f), $f));
    return http_build_query($f + ['hash' => hash_hmac('sha256', $s, hash_hmac('sha256', $token, 'WebAppData', true))]);
}
$now = 1_800_000_000;
$u   = json_encode(['id' => 5, 'first_name' => "O'g'il"]);
check('imzo: to\'g\'ri', InitData::user(sign(['auth_date' => $now, 'user' => $u], 'T'), 'T', $now)['id'] === 5);
check('imzo: begona token', InitData::user(sign(['auth_date' => $now, 'user' => $u], 'B'), 'T', $now) === null);
check('imzo: eskirgan', InitData::user(sign(['auth_date' => $now - 90000, 'user' => $u], 'T'), 'T', $now) === null);

// ---------- Sahifa ----------
$tmp = sys_get_temp_dir() . '/quiz-test-' . getmypid();
mkdir($tmp);
$config = ['admin_id' => '900', 'ai_key' => 'k', 'ai_per_day' => 3, 'ai_per_teacher' => 1] + require dirname(__DIR__) . '/config.example.php';
$db  = new Database("{$tmp}/q.sqlite");
$api = new PageApi($db, $config, "{$tmp}/jobs", 'quiz_bot');
$do  = fn(int $id, string $action, array $in = []) => $api->handle(['id' => $id, 'username' => "u{$id}", 'first_name' => "T{$id}"], ['action' => $action] + $in);
$doc = fn(string $n, string $d) => ['file' => ['name' => $n, 'data' => base64_encode($d)]];

// Egasining birinchi sinfi o'zi ochiladi, 901 esa taklif bilan o'qituvchi bo'ladi
$h  = $do(900, 'load');
$A  = $h['class']['id'];
check('egasi: bitta sinf tayyor', count($h['classes']) === 1 && $h['class']['name'] === 'Mening sinfim' && strlen($h['class']['code']) === 6 && isset($h['teachers']), $h);
check('begona odam: kod so\'raladi', $do(1, 'load')['role'] === 'guest' && !$do(1, 'name', ['name' => 'Ali Valiyev'])['ok']);
check('noto\'g\'ri kod', !$do(1, 'join', ['code' => 'YOQYOQ'])['ok'] && !$do(1, 'join', ['code' => ['x']])['ok']);
check('kod kichik harfda ham bo\'ladi', $do(1, 'join', ['code' => strtolower($h['class']['code'])])['role'] === 'child');
$do(2, 'join', ['code' => $h['class']['code']]);
$inv = $do(900, 'invite')['invite'];
check('taklif bir marta ishlaydi', $db->useInvite($inv, 901, 'Ikkinchi ustoz') && !$db->useInvite($inv, 902, 'x') && !$db->useInvite('yoq', 902, 'x'));
$B2 = $do(901, 'load');
$B  = $B2['class']['id'];
check('ikkinchi o\'qituvchi: o\'z sinfi, egasi bo\'limisiz', $B !== $A && $B2['children'] === [] && !isset($B2['teachers']), $B2);
check('faqat egasi taklif qiladi va to\'xtatadi', !$do(901, 'invite')['ok'] && !$do(901, 'teacher_active', ['teacher' => 900, 'on' => false])['ok'] && !$do(900, 'teacher_active', ['teacher' => 900, 'on' => false])['ok']);

check('yangi bola: ism so\'raladi', $do(1, 'load')['name'] === null);
check('ismsiz yecholmaydi', !$do(1, 'start', ['test' => 1])['ok']);
check('bo\'sh ism rad', !$do(1, 'name', ['name' => ' 12 '])['ok']);
$do(1, 'name', ['name' => ' Ali   Valiyev ']);
check('ism tozalanadi', $do(1, 'load')['name'] === 'Ali Valiyev');
foreach (['test', 'save', 'publish', 'delete', 'announce', 'results', 'child', 'mistakes', 'block', 'import', 'ai', 'library', 'library_add', 'job', 'class', 'class_add', 'class_rename', 'invite', 'teacher_active', 'yoq', ''] as $a) {
    check("bola uchun yopiq: {$a}", !$do(1, $a, ['class' => $A, 'name' => 'x', 'teacher' => 901, 'test' => 1, 'child' => 1, 'attempt' => 1, 'job' => 1, 'on' => true])['ok']);
}
$r = $do(900, 'import', ['class' => $A] + $doc('Mevalar.txt', "1. Meva?\nA) olma\nB) tosh\nC) non\nJavob: A\n2. Rang?\nA) qizil\nB) stol"));
$t = $r['test'];
check('import', $r['ok'] && count($t['questions']) === 2 && !$t['published'], $r);
check('javobsiz ochilmaydi', !$do(900, 'publish', ['test' => $t['id'], 'on' => true])['ok']);
$t['questions'][1]['c'] = 0;
check('saqlash', $do(900, 'save', ['test' => $t['id'], 'title' => 'Mevalar', 'questions' => $t['questions']])['ok']);
check('yopiq test bolada yo\'q', $do(1, 'load')['tests'] === [] && !$do(1, 'start', ['test' => $t['id']])['ok']);
check('ochish', $do(900, 'publish', ['test' => $t['id'], 'on' => true])['test']['published']);
foreach ([
    'bitta variant' => [['q' => 'x', 'o' => ['a'], 'c' => 0]], 'bo\'sh variant' => [['q' => 'x', 'o' => ['a', ' '], 'c' => 0]],
    'takror' => [['q' => 'x', 'o' => ['a', 'a'], 'c' => 0]], 'javob chegaradan tashqari' => [['q' => 'x', 'o' => ['a', 'b'], 'c' => 5]],
    'ochiq testda javobsiz' => [['q' => 'x', 'o' => ['a', 'b'], 'c' => null]], 'bo\'sh ro\'yxat' => [], 'matn' => 'x',
] as $name => $q) {
    check("saqlash rad: {$name}", !$do(900, 'save', ['test' => $t['id'], 'title' => 'x', 'questions' => $q])['ok']);
}

$s = $do(1, 'start', ['test' => $t['id']]);
check('to\'g\'ri javob oldindan yuborilmaydi', array_keys($s['questions'][0]) === ['q', 'o'], $s);
$right = fn($s, $n) => array_search(array_values(array_intersect($s['questions'][$n]['o'], ['olma', 'qizil']))[0], $s['questions'][$n]['o'], true); // qayta yechganda tartibi boshqa
check('sakrab javob berib bo\'lmaydi', !$do(1, 'answer', ['attempt' => $s['attempt'], 'n' => 1, 'option' => 0])['ok']);
check('begona urinish', !$do(2, 'answer', ['attempt' => $s['attempt'], 'n' => 0, 'option' => 0])['ok']);
$wrong = $right($s, 0) === 0 ? 1 : 0;
$a = $do(1, 'answer', ['attempt' => $s['attempt'], 'n' => 0, 'option' => $wrong]);
check('xato javob', $a['ok'] && $a['score'] === 0 && $a['correct'] === $right($s, 0) && !$a['done'], $a);
$a = $do(1, 'answer', ['attempt' => $s['attempt'], 'n' => 0, 'option' => $right($s, 0)]);
check('javobni almashtirib bo\'lmaydi', $a['picked'] === $wrong && $a['score'] === 0, $a);
$again = $do(1, 'start', ['test' => $t['id']]);
check('davom ettirish', $again['attempt'] === $s['attempt'] && $again['answered'] === 1 && $again['questions'] === $s['questions']);
$a = $do(1, 'answer', ['attempt' => $s['attempt'], 'n' => 1, 'option' => $right($s, 1)]);
check('tugadi', $a['done'] && $a['score'] === 1 && $a['stars'] === 1, $a);
check('tugagandan keyin yozilmaydi', !$do(1, 'answer', ['attempt' => $s['attempt'], 'n' => 2, 'option' => 0])['ok']);
$s2 = $do(1, 'start', ['test' => $t['id']]);
foreach ([0, 1] as $n) $a = $do(1, 'answer', ['attempt' => $s2['attempt'], 'n' => $n, 'option' => $right($s2, $n)]);
check('ikkinchi urinish 3 yulduz', $a['stars'] === 3 && $do(1, 'load')['tests'][0]['stars'] === 3);

$do(2, 'name', ['name' => 'Vali']);
$sa = $do(900, 'start', ['test' => $t['id']]);
foreach ([0, 1] as $n) $do(900, 'answer', ['attempt' => $sa['attempt'], 'n' => $n, 'option' => 0]);
$r = $do(900, 'results', ['test' => $t['id']]);
check('natijalar: hamma bola, o\'qituvchisiz', array_column($r['rows'], 'tries', 'name') === ['Ali Valiyev' => 2, 'Vali' => 0] && $r['rows'][0]['first'] === 50 && $r['rows'][0]['best'] === 100, $r);
$h = $do(900, 'load');
check('o\'qituvchi bosh sahifasi', $h['tests'][0]['solved'] === 1 && count($h['children']) === 2, $h);
$c = $do(900, 'child', ['class' => $A, 'child' => 1]);
$m = $do(900, 'mistakes', ['attempt' => $c['attempts'][1]['id']]);
// Begona o'qituvchi hech qaysi yo'l bilan bu sinfga kira olmaydi
$T = ['test' => $t['id']];
foreach ([
    ['test', $T], ['save', $T + ['title' => 'x', 'questions' => $t['questions']]], ['publish', $T + ['on' => false]], ['delete', $T], ['announce', $T],
    ['results', $T], ['start', $T], ['class', ['class' => $A]], ['class_rename', ['class' => $A, 'name' => 'x']], ['child', ['class' => $A, 'child' => 1]],
    ['offers', ['class' => $A, 'to' => $B]], ['offers', ['class' => $B, 'to' => $A]], ['offer', ['class' => $A, 'to' => $B, 'child' => 1, 'on' => true]],
    ['child', ['class' => $B, 'child' => 1]], ['mistakes', ['attempt' => $c['attempts'][1]['id']]], ['block', ['class' => $A, 'child' => 1, 'on' => true]],
    ['import', ['class' => $A] + $doc('a.txt', "1. X?\nA) p\nB) q")], ['ai', ['class' => $A, 'topic' => 'x', 'grade' => 1, 'count' => 5, 'language' => 'uz']],
] as [$action, $in]) {
    check("begona o'qituvchi: {$action}", !$do(901, $action, $in)['ok']);
}
$do(901, 'block', ['class' => $B, 'child' => 1, 'on' => true]);
check('begona sinfdan chiqarish ta\'sir qilmaydi', $do(1, 'load')['ok'] && count($do(1, 'load')['tests']) === 1);

// ---------- Tayyor testlar ----------
$ready = (new Library(dirname(__DIR__) . '/kitoblar'))->all();

// Ingliz tili ovozlari: ro'yxatdagi har matnning fayli bor, testdagi inglizcha variantlar ovozsiz qolmagan
if (glob(dirname(__DIR__) . '/page/ovoz/*.mp3') === []) echo "ovoz fayllari yo'q: ovoz testlari o'tkazib yuborildi (make-voices.ps1)\n"; else {
$lines = file(dirname(__DIR__) . '/page/ovoz/royxat.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
check('ovoz: har matnning fayli bor', array_filter($lines, fn($x) => PageApi::sound($x) === null) === []);
check('ovoz: ortiqcha fayl yo\'q', count(glob(dirname(__DIR__) . '/page/ovoz/*.mp3')) === count(array_unique(array_map(PageApi::sound(...), $lines))));
check('ovoz: o\'zbekcha matn va yo\'lda yo\'q', array_filter(array_map(PageApi::sound(...), ['Mushuk', "Yo'q", '🍎', '', '../config', '10'])) === []);
$half = [];
foreach ($ready as $key => $r) {
    if (!str_starts_with($key, '1-sinf/ingliz-tili/')) continue;
    foreach ($r['questions'] as $i => $q) {
        $n = count(array_filter(array_map(PageApi::sound(...), $q['o'])));
        if ($n !== 0 && $n !== count($q['o'])) $half[] = "{$key} #" . ($i + 1); // bir variantda ovoz bo'lib, boshqasida bo'lmasa, javobni sezdirib qo'yadi
    }
}
check('ovoz: variantlarning hammasida yoki hech birida', $half === [], $half);
$r = $ready['1-sinf/ingliz-tili/05-animals'];
$db->addReady($A, ['1-sinf/ingliz-tili/05-animals' => $r]);
$en = array_values(array_filter($do(900, 'load', ['class' => $A])['tests'], fn($x) => $x['title'] === $r['title']))[0];
$sq = $do(900, 'start', ['test' => $en['id']])['questions'][0];
check('ovoz: savol bilan boradi, javobni aytmaydi', count(array_filter($sq['os'])) === 3 && !isset($sq['c']), $sq);
$do(900, 'delete', ['test' => $en['id']]);
}
$keys  = array_keys($ready);
check('tayyor testlar o\'qiladi, hammasida javob bor', count($ready) >= 38 && array_sum(array_map(fn($t) => Questions::unanswered($t['questions']), $ready)) === 0, count($ready));
check('mavzu nomi fayl ichidan', $ready['1-sinf/matematika/08-qoshish-10']['title'] === "12. Qo'shish (10 ichida)" && str_ends_with($ready['1-sinf/matematika/01-narsalar-farqi']['group'], ': Boshlanish'));
// Alohida baza: asosiy testning sinflari va sanog'iga aralashmasin
$api2 = new PageApi(new Database("{$tmp}/ready.sqlite"), ['admin_id' => '900,901'] + $config, "{$tmp}/jobs");
$do2  = fn(int $id, string $action, array $in = []) => $api2->handle(['id' => $id, 'first_name' => 'T'], ['action' => $action] + $in);
$foreign = $do2(900, 'load')['class']['id'];
$L  = $do2(901, 'class_add', ['name' => 'Tayyor'])['class']['id'];
$do2(901, 'library_add', ['class' => $L, 'keys' => [$keys[2], $keys[0], 'yoq', 5]]);
$h2  = $do2(901, 'library_add', ['class' => $L, 'keys' => [$keys[1], $keys[0]]]);
check('tayyor test ikki marta qo\'shilmaydi, tartibi kitobdagidek, yopiq', array_column($h2['tests'], 'title') === [$ready[$keys[0]]['title'], $ready[$keys[1]]['title'], $ready[$keys[2]]['title']] && !array_filter(array_column($h2['tests'], 'published')), $h2['tests']);
check('qo\'shilgani belgilanadi', array_keys(array_filter(array_column($do2(901, 'library', ['class' => $L])['library'], 'added', 'key'))) === array_slice($keys, 0, 3));
$do2(901, 'delete', ['test' => $h2['tests'][0]['id']]);
check('o\'chirilganini qayta qo\'shsa bo\'ladi', count($do2(901, 'library_add', ['class' => $L, 'keys' => [$keys[0]]])['tests']) === 3);
check('noma\'lum kalit', !$do2(901, 'library_add', ['class' => $L, 'keys' => ['../config']])['ok'] && !$do2(901, 'library_add', ['class' => $L, 'keys' => 'x'])['ok']);
// kitobdagi tuzatish sinfdagi nusxaga o'tadi
$rdb = new Database("{$tmp}/ready.sqlite");
[$r1, $r2] = $rdb->tests($L);
$rdb->saveTest($r2['id'], 'Oʻzim', $r2['questions']);
$begun = $rdb->tests($L)[0];
$fix = $ready;
foreach ([$r1, $r2] as $copy) $fix[$copy['source']]['questions'][0]['q'] = 'Tuzatildi?';
check('tuzatish faqat tahrirlanmagan testga o\'tadi', $rdb->refreshReady($fix) === 1 && $rdb->test($r1['id'])['questions'][0]['q'] === 'Tuzatildi?' && $rdb->test($r1['id'])['version'] === $begun['version'] && $rdb->test($r2['id'])['title'] === 'Oʻzim');
check('o\'zgarish bo\'lmasa, yozilmaydi', $rdb->refreshReady($fix) === 0);
$who = [];
foreach ($ready as $k => $lib) foreach ($lib['questions'] as $n => $q) if (preg_match('/\bkim\b/ui', $q['q']) && preg_match('/[\x{1F400}-\x{1F43F}\x{1F980}-\x{1F9AE}]/u', $q['q'])) $who[] = "{$k} #" . ($n + 1);
check('hayvonga «kim» deyilmaydi', $who === [], $who);
foreach (['library', 'library_add'] as $x) check("begona sinf: {$x}", !$do2(901, $x, ['class' => $foreign, 'keys' => $keys])['ok']);

// ---------- Fanlar ----------
check('matematikada faqat matematika', $ready['1-sinf/matematika/01-narsalar-farqi']['subject'] === 'boshlangich' && $ready['1-sinf/matematika/30-shakllar']['subject'] === 'boshlangich'
    && $ready['1-sinf/matematika/08-qoshish-10']['subject'] === 'matematika' && $ready['1-sinf/boshlangich/01-ranglar']['subject'] === 'boshlangich');
$parts = [];
foreach ((new Library(dirname(__DIR__) . '/kitoblar'))->index() as $k => $x) if ($x['part'] !== null && str_contains($k, '/matematika/')) $parts[$x['part']][$x['no']] = $k;
check('matematika: qo\'shish va ayirishda 5 tadan test', array_map(fn($p) => array_map(fn($k) => preg_replace('/^.*\((\d+) ichida\)$/u', '$1', $ready[$k]['title']), (function ($a) { ksort($a); return array_values($a); })($parts[$p])), ["Qo'shish", 'Ayirish']) === array_fill(0, 2, ['10', '30', '50', '70', '100']), $parts);
$nos = array_merge(...array_map(array_keys(...), array_values($parts)));
sort($nos);
$runs = array_map(fn($p) => max(array_keys($p)) - min(array_keys($p)) + 1 === count($p), $parts);
check('matematika: raqamlar takrorsiz, bo\'limlar ajralib turadi', $nos === range(1, count($nos)) && !in_array(false, $runs, true), $nos);
$ona = array_values(array_filter((new Library(dirname(__DIR__) . '/kitoblar'))->index(), fn($k) => str_contains($k, '/ona-tili-va-oqish/'), ARRAY_FILTER_USE_KEY));
$seen = array_values(array_filter(array_column($ona, 'part'), fn($x, $i) => $i === 0 || $ona[$i - 1]['part'] !== $x, ARRAY_FILTER_USE_BOTH));
check('ona tili: raqamlar takrorsiz, bo\'limlar ajralib turadi', array_column($ona, 'no') === range(1, count($ona)) && count($seen) === count(array_unique($seen)), $seen);
$eng = array_values(array_filter((new Library(dirname(__DIR__) . '/kitoblar'))->index(), fn($k) => str_contains($k, '/ingliz-tili/'), ARRAY_FILTER_USE_KEY));
usort($eng, fn($a, $b) => $a['no'] <=> $b['no']);
$seen = array_values(array_filter(array_column($eng, 'part'), fn($x, $i) => $i === 0 || $eng[$i - 1]['part'] !== $x, ARRAY_FILTER_USE_BOTH));
check('ingliz tili: raqamlar takrorsiz, bo\'limlar ajralib turadi', array_column($eng, 'no') === range(1, count($eng)) && count($seen) === count(array_unique($seen)), $seen);
$pc = $do2(901, 'class_add', ['name' => 'Bolim'])['class']['id'];
$do2(901, 'import', ['class' => $pc, 'subject' => 'matematika', 'file' => ['name' => 'a.txt', 'data' => base64_encode("Mavzu: Oz testim\n1. 2 + 2 = ?\nA) 4\nB) 5\nJavob: A")]]);
$ph = $do2(901, 'library_add', ['class' => $pc, 'keys' => $keys])['tests'];
$pm = array_values(array_filter($ph, fn($x) => $x['subject'] === 'matematika'));
check('matematika: ekranda bo\'lim tartibida, o\'zining testi birinchi', array_map(fn($x) => (int) $x['title'], array_filter($pm, fn($x) => $x['part'] !== null)) === array_combine(array_keys(array_filter($pm, fn($x) => $x['part'] !== null)), $nos) && count($pm) - count($nos) <= 1 && count($ph) >= count($keys), array_column($pm, 'title'));
check('hamma tayyor testning fani ma\'lum', array_diff(array_column($ready, 'subject'), array_keys(PageApi::SUBJECTS)) === []);
$raw = new PDO("sqlite:{$tmp}/ready.sqlite");
$raw->exec('UPDATE tests SET subject = NULL');
$rdb->refreshReady($fix);
check('eski nusxalarga fani yoziladi', (int) $raw->query('SELECT COUNT(*) FROM tests WHERE source IS NOT NULL AND subject IS NULL')->fetchColumn() === 0);
$raw = null;
$sv = fn(array $x) => $do(900, 'save', ['test' => $t['id'], 'title' => 'Mevalar', 'questions' => $t['questions']] + $x);
$v  = $db->test($t['id'])['version'];
check('fan almashadi, savollar versiyasi oshmaydi', $sv(['subject' => 'matematika'])['test']['subject'] === 'matematika' && $db->test($t['id'])['version'] === $v && !$sv(['subject' => 'yoq'])['ok'] && !$sv(['subject' => ['x']])['ok']);

// ---------- Reyting va statistika ----------
$rt = $do(1, 'rating', ['class' => $A]);
check('reyting: faqat ism va ball', $rt['ok'] && count($rt['rows']) === 1 && array_keys($rt['rows'][0]) === ['name', 'points', 'tests', 'percent', 'place', 'me'] && $rt['rows'][0]['points'] === 2 && $rt['rows'][0]['me'], $rt);
check('reyting: fan bo\'yicha', count($do(1, 'rating', ['class' => $A, 'subject' => 'matematika'])['rows']) === 1 && $do(1, 'rating', ['class' => $A, 'subject' => 'ingliz-tili'])['rows'] === []);
check('reyting: davrlar', count(array_filter(['day', 'week', 'month', 'all'], fn($p) => count($do(1, 'rating', ['class' => $A, 'period' => $p])['rows'] ?? []) === 1)) === 4 && !$do(1, 'rating', ['class' => $A, 'period' => 'x'])['ok']);
check('reyting: begona sinf yopiq', !$do(1, 'rating', ['class' => $B])['ok'] && !$do(901, 'rating', ['class' => $A])['ok'] && $do(900, 'rating', ['class' => $A])['ok'] && !$do(77, 'rating', ['class' => $A])['ok']);
$st = $do(1, 'stats');
check('bolaning statistikasi', $st['year']['points'] === 2 && $st['subjects'][0]['id'] === 'matematika' && count($st['week']) === 7 && end($st['week'])['tests'] === 2 && count($st['attempts']) === 2, $st);
$sd = fn(string ...$d) => array_map(fn($x) => ['finished_at' => "{$x} 10:00:00"], $d);
$t0 = strtotime('2026-12-22 12:00:00');
check('ketma-ket kunlar', PageApi::streak($sd('2026-12-20', '2026-12-21', '2026-12-22'), $t0) === 3 && PageApi::streak($sd('2026-12-20', '2026-12-21'), $t0) === 2 && PageApi::streak($sd('2026-12-20'), $t0) === 0 && PageApi::streak([], $t0) === 0);

// ---------- O'quv yili bali ----------
$Y  = PageApi::yearStart();
$at = fn(int $test, int $score, string $when) => ['test_id' => $test, 'score' => $score, 'total' => 10, 'finished_at' => $when];
check('o\'quv yili boshi', PageApi::yearStart(strtotime('2026-12-22')) === '2026-09-01' && PageApi::yearStart(strtotime('2027-05-20')) === '2026-09-01' && PageApi::yearStart(strtotime('2027-09-01')) === '2027-09-01');
$m1 = substr($Y, 0, 4) . '-10'; $m2 = substr($Y, 0, 4) . '-11';
$pt = PageApi::points([$at(1, 9, '2020-05-01 10:00:00'), $at(1, 6, "{$m1}-02 10:00:00"), $at(1, 4, "{$m1}-03 10:00:00"), $at(2, 0, "{$m1}-04 10:00:00"), $at(1, 8, "{$m2}-01 10:00:00")]);
check('ball: eng yaxshisi, oylar yig\'indisi teng, o\'tgan yil kirmaydi', $pt === ['points' => 8, 'tests' => 2, 'percent' => 40, 'months' => [$m1 => 6, $m2 => 2]], $pt);
check('ball: hali yechmagan', PageApi::points([]) === ['points' => 0, 'tests' => 0, 'percent' => null, 'months' => []]);
$row = array_column($do(900, 'load')['children'], null, 'id')[1];
check('ball ro\'yxatda va bolaning o\'zida', $row['points'] === 2 && $row['tests'] === 1 && $row['percent'] === 100 && $do(1, 'load')['points'] === 2 && $do(900, 'child', ['class' => $A, 'child' => 1])['year']['points'] === 2, $row);

$tb = $do(901, 'import', ['class' => $B] + $doc('Begona.txt', "1. X?\nA) p\nB) q\nJavob: A"))['test'];
$do(901, 'publish', ['test' => $tb['id'], 'on' => true]);
check('bola boshqa sinf testini ko\'rmaydi', count($do(1, 'load')['tests']) === 1 && !$do(1, 'start', ['test' => $tb['id']])['ok']);
$do(1, 'join', ['code' => $B2['class']['code']]);
check('ikki sinfdagi bola ikkalasini ko\'radi', array_column($do(1, 'load')['tests'], 'class') === ['Mening sinfim', 'Mening sinfim'] && $do(1, 'start', ['test' => $tb['id']])['ok']);
check('o\'qituvchi bolaning boshqa sinfdagi natijasini ko\'rmaydi', $do(901, 'child', ['class' => $B, 'child' => 1])['attempts'] === []);
check('sinf qo\'shish va nomlash', ($n = $do(901, 'class_add', ['name' => '2-B']))['class']['name'] === '2-B' && $do(901, 'load')['class']['name'] === '2-B'
    && $do(901, 'class_rename', ['class' => $n['class']['id'], 'name' => '3-B'])['class']['name'] === '3-B' && !$do(901, 'class_add', ['name' => ' '])['ok']);
$tl = array_column($do(900, 'load')['teachers'], null, 'id');
check('egasi o\'qituvchilarni sanoq bilan ko\'radi', $tl[901]['classes'] === 2 && $tl[901]['children'] === 1 && $tl[900]['owner'], $tl);
$do(900, 'teacher_active', ['teacher' => 901, 'on' => false]);
check('to\'xtatilgan o\'qituvchi kira olmaydi', !$do(901, 'test', ['test' => $tb['id']])['ok'] && $do(901, 'load')['role'] === 'guest');
$do(900, 'teacher_active', ['teacher' => 901, 'on' => true]);
check('qaytarilgan o\'qituvchi', $do(901, 'test', ['test' => $tb['id']])['ok']);

check('xatolari', count($c['attempts']) === 2 && count($m['wrong']) === 1 && $m['wrong'][0]['correct'] === 'olma', $m);

// Test o'zgarsa, eski natija joyida, yarim qolgan urinish yangidan boshlanadi
$half = $do(2, 'start', ['test' => $t['id']]);
$t['questions'][] = ['q' => 'Yangi?', 'o' => ['a', 'b'], 'c' => 1];
$do(900, 'save', ['test' => $t['id'], 'title' => 'Mevalar', 'questions' => $t['questions']]);
check('o\'zgargan test yangidan', ($n = $do(2, 'start', ['test' => $t['id']]))['attempt'] !== $half['attempt'] && count($n['questions']) === 3);
check('eski natija o\'zgarmaydi', $do(900, 'results', ['test' => $t['id']])['rows'][0]['best'] === 100);

$do(900, 'block', ['class' => $A, 'child' => 2, 'on' => true]);
check('chiqarilgan bola kira olmaydi', !$do(2, 'load')['ok'] && !$do(2, 'name', ['name' => 'Boshqa'])['ok'] && !$do(2, 'join', ['code' => $h['class']['code']])['ok'] && !$do(2, 'start', $T)['ok'] && count($do(900, 'results', ['test' => $t['id']])['rows']) === 1);
$do(900, 'block', ['class' => $A, 'child' => 2, 'on' => false]);
check('qaytarish', $do(2, 'load')['ok']);

// ---------- AI navbati ----------
$ask = ['class' => $A, 'topic' => 'Qo\'shish', 'grade' => 1, 'count' => 5, 'language' => 'uz'];
check('AI: mavzusiz rad', !$do(900, 'ai', ['topic' => ' '] + $ask)['ok']);
check('AI: noto\'g\'ri son', !$do(900, 'ai', ['count' => 500] + $ask)['ok']);
check('AI: yaroqsiz fayl', !$do(900, 'ai', $ask + $doc('a.docx', 'x'))['ok']);
$j = $do(900, 'ai', $ask + $doc('b.png', 'rasm'));
check('AI: navbatga tushdi', $j['ok'] && $do(900, 'job', ['job' => $j['job']])['status'] === 'new', $j);
check('AI: begona ish ko\'rinmaydi', !$do(901, 'job', ['job' => $j['job']])['ok']);
$do(900, 'ai', $ask);
$askB = ['class' => $B] + $ask;
check('AI: o\'qituvchi chegarasi', $do(901, 'ai', $askB)['ok'] && !$do(901, 'ai', $askB)['ok']);
check('AI: kunlik chegara', !$do(900, 'ai', $ask + $doc('b.png', 'rasm'))['ok'] && count(glob("{$tmp}/jobs/*")) === 1);
$job = $db->takeJob();
check('AI: ish olinadi', (int) $job['id'] === $j['job'] && file_get_contents($job['params']['path']) === 'rasm');
$db->failRunning();
check('AI: to\'xtab qolgan ish xato bo\'ladi', $do(900, 'job', ['job' => $j['job']])['status'] === 'error');

// ---------- AI so'rovi (soxta server) ----------
if (is_file(dirname(__DIR__) . '/vendor/autoload.php')) {
    require dirname(__DIR__) . '/vendor/autoload.php';
    restore_error_handler();
    $sent = null;
    $ai = function (array|int $reply, string $stop = 'end_turn') use (&$sent, $config) {
        $body = is_int($reply)
            ? ['type' => 'error', 'error' => ['type' => 'x', 'message' => 'x']]
            : ['id' => 'm', 'type' => 'message', 'role' => 'assistant', 'model' => 'x', 'stop_reason' => $stop, 'stop_sequence' => null,
               'content' => [['type' => 'text', 'text' => json_encode($reply)]], 'usage' => ['input_tokens' => 1, 'output_tokens' => 1]];
        $http = new GuzzleHttp\Client(['handler' => function ($req) use (&$sent, $body, $reply) {
            $sent = [$req->getHeaderLine('anthropic-beta'), json_decode((string) $req->getBody(), true), $req->getHeaderLine('x-api-key')];
            return GuzzleHttp\Promise\Create::promiseFor(new GuzzleHttp\Psr7\Response(is_int($reply) ? $reply : 200, ['Content-Type' => 'application/json'], json_encode($body)));
        }]);
        return new AiMaker($config, new Anthropic\Client(apiKey: 'k', requestOptions: ['transporter' => $http, 'maxRetries' => 0]));
    };
    $q = ['question' => '🍎🍎 Nechta?', 'options' => ['1', '2', '3'], 'correct_index' => 1];
    $p = $ask + ['file' => null, 'path' => null];
    $r = $ai(['title' => 'Sanash', 'questions' => [$q, ['options' => ['1', '1']] + $q, ['correct_index' => 9] + $q]])->make($p, null);
    check('AI: yaroqsiz savollar tashlanadi', brief($r['questions']) === ['🍎🍎 Nechta?|1|2*|3'] && $r['title'] === 'Sanash', $r);
    check('AI: so\'rov tuzilishi', $sent[1]['model'] === 'claude-opus-5-6' && $sent[1]['max_tokens'] === 16000 && $sent[1]['fallbacks'] === 'default'
        && $sent[1]['output_config']['format']['type'] === 'json_schema' && $sent[1]['output_config']['effort'] === 'medium' && str_contains($sent[0], 'server-side-fallback'), $sent);
    $ai(['title' => 'x', 'questions' => [$q]])->make(['file' => 'k.PDF'] + $p, 'pdfdata');
    check('AI: PDF', $sent[1]['messages'][0]['content'][0] === ['type' => 'document', 'source' => ['type' => 'base64', 'data' => base64_encode('pdfdata'), 'media_type' => 'application/pdf']]
        || $sent[1]['messages'][0]['content'][0]['source']['media_type'] === 'application/pdf', $sent[1]['messages']);
    $ai(['title' => 'x', 'questions' => [$q]])->make(['file' => 'rasm.jpg'] + $p, 'img');
    check('AI: rasm', $sent[1]['messages'][0]['content'][0]['source']['media_type'] === 'image/jpeg');
    check('AI: rad etdi', fails(fn() => $ai(['title' => 'x'], 'refusal')->make($p, null), RuntimeException::class));
    check('AI: yarim javob', fails(fn() => $ai(['title' => 'x', 'questions' => [$q]], 'max_tokens')->make($p, null), RuntimeException::class));
    foreach ([401 => 'kaliti', 429 => 'band', 500 => 'javob bermadi'] as $code => $word) {
        $msg = '';
        try { $ai($code)->make($p, null); } catch (RuntimeException $e) { $msg = $e->getMessage(); }
        check("AI: {$code}", str_contains($msg, $word), $msg);
    }
} else {
    echo "vendor/ yo'q: AI testlari o'tkazib yuborildi (composer install)\n";
}

// ---------- Chat ----------
class Fake extends Telegram
{
    public array $log = [];
    public ?string $file = null;
    public function __construct() {}
    public function request(string $m, array $p = []): array { $this->log[] = $p; return ['ok' => true]; }
    public function download(string $id, int $max): ?string { return $this->file; }
}
$tg  = new Fake;
$bot = new QuizBot($tg, $db, $config, $tmp);
$say = function (int $id, array $m) use ($tg, $bot) { $tg->log = []; $bot->handleUpdate(['message' => $m + ['from' => ['id' => $id], 'chat' => ['id' => $id, 'type' => 'private']]]); return $tg->log; };
check('chat: sahifa yo\'q', str_contains($say(1, ['text' => '/start'])[0]['text'], 'yoqilmoqda') && !isset($tg->log[0]['reply_markup']));
file_put_contents("{$tmp}/api-url.txt", 'https://a-b.trycloudflare.com');
$code = $h['class']['code'];
check('chat: noto\'g\'ri havola', str_contains($say(7, ['text' => '/start sYOQYOQ'])[0]['text'], 'eskirgan') && $db->memberships(7) === []);
check('chat: havola', $say(7, ['text' => "/start s{$code}_7"])[0]['reply_markup']['inline_keyboard'][0][0]['web_app']['url'] === 'https://a-b.trycloudflare.com/?t=7');
check('chat: havola sinfga qo\'shadi', $db->memberships(7) === [['class_id' => $A, 'blocked' => 0]]);
$say(900, ['text' => "/start s{$code}"]);
check('chat: o\'qituvchi bola bo\'lib qo\'shilmaydi', $db->memberships(900) === []);
check('chat: taklif', str_contains($say(903, ['text' => '/start o' . $db->addInvite()])[0]['text'], 'ustoz') && PageApi::isTeacher($config, $db, 903));
check('chat: soxta taklif', str_contains($say(904, ['text' => '/start o' . str_repeat('a', 24)])[0]['text'], 'taklif') && !PageApi::isTeacher($config, $db, 904));
check('chat: myid', str_contains($say(1, ['text' => '/myid'])[0]['text'], '<code>1</code>'));
$tg->file = "1. X?\nA) p\nB) q";
$before = count($db->tests($A));
$say(1, ['document' => ['file_id' => 'f', 'file_name' => 'a.txt']]);
check('chat: bolaning fayli olinmaydi', count($db->tests($A)) === $before);
check('chat: o\'qituvchi fayli', str_contains($say(900, ['document' => ['file_id' => 'f', 'file_name' => '<b>.txt']])[0]['text'], '&lt;b&gt;') && count($db->tests($A)) === $before + 1, $tg->log);
$tg->log = [];
$bot->handleUpdate(['message' => ['from' => ['id' => 1], 'chat' => ['id' => -5, 'type' => 'group'], 'text' => '/start']]);
check('chat: guruhda jim', $tg->log === []);
$db->backup("{$tmp}/copy.sqlite");
check('nusxa', count((new Database("{$tmp}/copy.sqlite"))->children($A)) === 2);

// ---------- Mashqlar ----------
$calc = function (string $e): int { $t = strtr($e, ['−' => '-', '×' => '*', ':' => '/', ' ' => '']); return preg_match('~^[\d+*/-]+$~', $t) ? (int) eval("return {$t};") : -1; };
$badSums = [];
foreach (array_keys(Misol::TOPICS) as $k) foreach ([1, 2, 3] as $lv) {
    $set = (new Misol)->set($k, $lv, 10);
    if (count($set) !== 10 || count(array_unique(array_column($set, 'q'))) !== 10) $badSums[] = "{$k} {$lv}: soni";
    foreach ($set as $q) {
        $a = $q['o'][$q['c']];
        $ok = count(array_unique($q['o'])) === ($lv === 1 || $k === 'taqqoslash' ? 3 : 4) && match (true) {
            (bool) preg_match('/^(.+) = \?$/u', $q['q'], $x) => $calc($x[1]) === (int) $a,
            (bool) preg_match('/\? (.+) = (\d+)$/u', $q['q'], $x) => $calc(str_replace('□', $a, $x[1])) === (int) $x[2],
            (bool) preg_match('/\? (.+) □ (.+)$/u', $q['q'], $x) => ['<', '=', '>'][($calc($x[1]) <=> $calc($x[2])) + 1] === $a,
            default => false,
        };
        if (!$ok) $badSums[] = $q;
    }
}
check('misollar: javobi to\'g\'ri, takrorsiz', $badSums === [], $badSums);
check('misollar: qiyini o\'nlikdan o\'tadi', array_filter((new Misol)->set('qoshish', 3, 10), fn($q) => !preg_match('/^\d(\d) \+ \d(\d) =/', $q['q'], $x) || $x[1] + $x[2] < 10) === []);
check('misollar: daraja', Misol::nextLevel(2, 9, 10) === 3 && Misol::nextLevel(3, 10, 10) === 3 && Misol::nextLevel(2, 5, 10) === 1 && Misol::nextLevel(1, 0, 10) === 1 && Misol::nextLevel(2, 7, 10) === 2);

$db3  = new Database("{$tmp}/drill.sqlite");
$api3 = new PageApi($db3, ['admin_id' => '900'] + $config, "{$tmp}/jobs", 'quiz_bot');
$do3  = fn(int $id, string $action, array $in = []) => $api3->handle(['id' => $id, 'first_name' => 'T'], ['action' => $action] + $in);
$c3   = $do3(900, 'load')['class'];
$db3->addReady($c3['id'], array_intersect_key($ready, array_flip(['1-sinf/matematika/08-qoshish-10', '1-sinf/ingliz-tili/02-colours', '2-sinf/matematika/' . basename(glob(dirname(__DIR__) . '/kitoblar/2-sinf/matematika/testlar/*.txt')[0], '.txt')])));
foreach ($db3->tests($c3['id']) as $x) $db3->publish((int) $x['id'], true);
foreach ([1, 2] as $id) { $do3($id, 'join', ['code' => $c3['code']]); }
check('mashq: ismsiz bo\'lmaydi', !$do3(1, 'drill', ['kind' => 'kunlik'])['ok']);
foreach ([1, 2] as $id) $do3($id, 'name', ['name' => "Bola Raqam{$id}x"]);
$key = fn(int $attempt) => json_decode((new PDO("sqlite:{$tmp}/drill.sqlite"))->query("SELECT questions FROM drills WHERE id = {$attempt}")->fetchColumn(), true);
$solve = function (int $id, array $g, int $wrong) use ($do3, $key) {
    foreach ($key($g['attempt']) as $n => $q) $a = $do3($id, 'drill_answer', ['attempt' => $g['attempt'], 'n' => $n, 'option' => $n < $wrong ? ($q['c'] + 1) % count($q['o']) : $q['c']]);
    return $a;
};
$g1 = $do3(1, 'drill', ['kind' => 'kunlik']);
$g2 = $do3(2, 'drill', ['kind' => 'kunlik']);
$qs = fn($g) => array_column($g['questions'], 'q');
check('kunlik: 10 ta, hammaga bir xil, javobsiz', count($g1['questions']) === 10 && $qs($g1) === $qs($g2) && array_filter($g1['questions'], fn($q) => isset($q['c']) || isset($q['f'])) === [], $g1);
check('kunlik: 2-sinf savollari kirmaydi', array_filter($qs($g1), fn($q) => str_contains($q, '×') || str_contains($q, ' : ')) === []);
check('kunlik: davom etadi', $do3(1, 'drill', ['kind' => 'kunlik'])['attempt'] === $g1['attempt']);
check('mashq: begona urinish', !$do3(2, 'drill_answer', ['attempt' => $g1['attempt'], 'n' => 0, 'option' => 0])['ok'] && !$do3(1, 'drill', ['kind' => 'yoq'])['ok'] && !$do3(1, 'drill', ['kind' => 'misol', 'topic' => 'yoq'])['ok'] && !$do3(1, 'drill', ['kind' => 'misol', 'topic' => ['x']])['ok']);
$end = $solve(1, $g1, 3);
$l1  = $do3(1, 'load');
check('kunlik: ball beradi, kuniga bitta', $end['done'] && $end['score'] === 7 && $l1['points'] === 7 && $l1['solved'] === 0 && $l1['daily']['done'] && $l1['streak'] === 1 && !$do3(1, 'drill', ['kind' => 'kunlik'])['ok'], $l1['daily']);
check('kunlik: reytingda', $do3(2, 'rating', ['class' => $c3['id']])['rows'][0]['points'] === 7 && $do3(2, 'rating', ['class' => $c3['id'], 'subject' => 'boshlangich'])['rows'] === []);
check('xatolar yig\'iladi', $l1['wrong'] === 3 && $do3(2, 'load')['wrong'] === 0 && !$do3(2, 'drill', ['kind' => 'xato'])['ok']);
$gx = $do3(1, 'drill', ['kind' => 'xato']);
$solve(1, $gx, 1);
$l1 = $do3(1, 'load');
check('xatolar: tuzatilgani chiqadi, ball bermaydi', count($gx['questions']) === 3 && $l1['wrong'] === 1 && $l1['fixed'] === 2 && $l1['points'] === 7, $l1['wrong']);
$gm = $do3(1, 'drill', ['kind' => 'misol', 'topic' => 'qoshish']);
$em = $solve(1, $gm, 0);
$gm2 = $do3(1, 'drill', ['kind' => 'misol', 'topic' => 'qoshish']);
check('misollar: daraja oshadi, savollar yangi, ball bermaydi', $gm['level'] === 2 && $em['level'] === 3 && $em['level_name'] === 'Qiyin' && $gm2['level'] === 3 && array_intersect($qs($gm), $qs($gm2)) === [] && $do3(1, 'load')['points'] === 7 && $do3(1, 'load')['sums'] === 10);
check('o\'qituvchi: kunlik ball bolaning kartasida', $do3(900, 'child', ['class' => $c3['id'], 'child' => 1])['year']['points'] === 7 && $do3(900, 'child', ['class' => $c3['id'], 'child' => 1])['attempts'] === []);
check('eng uzun ketma-ketlik', PageApi::bestStreak(array_map(fn($d) => ['finished_at' => "{$d} 10:00:00"], ['2026-12-01', '2026-12-02', '2026-12-03', '2026-12-03', '2026-12-20'])) === 3 && PageApi::bestStreak([]) === 0);

// ---------- Haftalik natija ----------
$wk = $do3(1, 'week')['weeks'];
check('hafta: kunlik va mashqlar', count($wk) === 2 && $wk[0]['tests'] === 1 && $wk[0]['drills'] === 2 && $wk[0]['active'] === 1 && $wk[0]['percent'] === 83 && array_sum($wk[0]['days']) === 3 && $wk[1]['active'] === 0 && $wk[1]['percent'] === null, $wk);
$row = fn($id, $s, $at, $sub) => ['test_id' => $id, 'score' => $s, 'total' => 15, 'finished_at' => $at, 'title' => "{$id}. Test {$id}", 'subject' => $sub];
$wk  = Report::week([$row(1, 3, '2026-12-20 23:59:59', 'matematika'), $row(5, 5, '2026-12-21 00:00:00', 'matematika'), $row(6, 2, '2026-12-22 10:00:00', 'ingliz-tili'), $row(6, 14, '2026-12-27 23:00:00', 'ingliz-tili'), $row(7, 1, '2026-12-28 00:00:00', null)], [], '2026-12-21');
check('hafta: chegarasi, fanlar, takrorlash kerak', $wk['tests'] === 3 && $wk['active'] === 3 && $wk['to'] === '2026-12-27' && array_column($wk['subjects'], 'percent', 'id') === ['matematika' => 33, 'ingliz-tili' => 53] && array_column($wk['weak'], 'title') === ['5. Test 5'], $wk);
check('hafta: ismsiz va begona ko\'rmaydi', $do3(77, 'week')['ok'] === false);

// ---------- Tezlik o'yini va «Eshitib top» ----------
$sg = $do3(2, 'drill', ['kind' => 'tez']);
$kq = $key($sg['attempt']);
$truth = fn(array $q) => $calc(str_replace(' = ?', '', $q['q']));
check('tezlik: 80 ta oddiy misol, javobsiz', count($sg['questions']) === 80 && $sg['seconds'] === 60 && array_filter($sg['questions'], fn($q) => isset($q['c']) || !preg_match('/^\d+ [+−] \d+ = \?$/u', $q['q'])) === [] && array_filter($kq, fn($q) => $truth($q) !== (int) $q['o'][$q['c']]) === [], $sg['questions'][0]);
$rs = fn(int $n, int $bad) => array_map(fn($q, $i) => $i < $bad ? ($q['c'] + 1) % count($q['o']) : $q['c'], array_slice($kq, 0, $n), range(0, $n - 1));
check('tezlik: noto\'g\'ri so\'rovlar', !$do3(1, 'speed_end', ['attempt' => $sg['attempt'], 'picks' => [0]])['ok'] && !$do3(2, 'speed_end', ['attempt' => $sg['attempt'], 'picks' => ['x']])['ok'] && !$do3(2, 'speed_end', ['attempt' => $sg['attempt'], 'picks' => 'x'])['ok'] && !$do3(2, 'speed_end', ['attempt' => $sg['attempt'], 'picks' => [9]])['ok'] && !$do3(2, 'drill_answer', ['attempt' => $sg['attempt'], 'n' => 0, 'option' => 0])['ok']);
$before = [$do3(2, 'load')['points'], $do3(2, 'load')['wrong']];
$se = $do3(2, 'speed_end', ['attempt' => $sg['attempt'], 'picks' => $rs(12, 2)]);
check('tezlik: server o\'zi sanaydi, rekord, ball va xatolarga ta\'sir qilmaydi', $se['score'] === 10 && $se['best'] === 10 && $se['class'] === 10 && $do3(1, 'load')['speed'] === ['best' => 0, 'class' => 10] && [$do3(2, 'load')['points'], $do3(2, 'load')['wrong']] === $before && !$do3(2, 'speed_end', ['attempt' => $sg['attempt'], 'picks' => []])['ok'], $se);
$sg = $do3(2, 'drill', ['kind' => 'tez']);
(new PDO("sqlite:{$tmp}/drill.sqlite"))->exec("UPDATE drills SET started_at = '" . date('Y-m-d H:i:s', time() - 300) . "' WHERE id = {$sg['attempt']}");
check('tezlik: vaqti o\'tgani hisoblanmaydi, yangisi ochiladi', !$do3(2, 'speed_end', ['attempt' => $sg['attempt'], 'picks' => [0]])['ok'] && $do3(2, 'drill', ['kind' => 'tez'])['questions'] !== $sg['questions'] && $do3(2, 'load')['speed']['best'] === 10);
$lg = $do3(2, 'drill', ['kind' => 'tingla']);
if ($lg['ok']) { // ovoz fayllari GitHub'da yo'q
    check('eshitib top: rasmlar har xil, so\'z matnda ko\'rinmaydi', count($lg['questions']) === 10 && array_filter($lg['questions'], fn($q) => count(array_unique($q['o'])) !== 4 || !is_string($q['s']) || !$q['pics'] || isset($q['c']) || preg_match('/[a-z]/i', implode('', $q['o']))) === [], $lg['questions'][0]);
    $le = $do3(2, 'drill_answer', ['attempt' => $lg['attempt'], 'n' => 0, 'option' => 0]);
    check('eshitib top: javobdan keyin so\'z chiqadi', is_string($le['word']) && PageApi::sound($le['word']) === $lg['questions'][0]['s'], $le);
}
check('sinf maqsadi', PageApi::teamGoal(0) === 300 && PageApi::teamGoal(1000) === 1100 && PageApi::teamGoal(1001) === 1150 && $do3(1, 'load')['contest']['team'] === ['points' => $do3(1, 'load')['points'] + $do3(2, 'load')['points'], 'goal' => 300], $do3(1, 'load')['contest']);

// ---------- Kuchli bolani boshqa sinfga taklif ----------
$c4 = $do3(900, 'class_add', ['name' => '2-sinf'])['class'];
$db3->addReady($c4['id'], array_intersect_key($ready, array_flip(['2-sinf/ingliz-tili/ingliz-01', '2-sinf/ingliz-tili/01-ingliz-01'])));
foreach ($db3->tests($c4['id']) as $x) $db3->publish((int) $x['id'], true);
$of = ['class' => $c3['id'], 'to' => $c4['id']];
$l4 = $do3(900, 'offers', $of)['rows'];
check('taklif: ro\'yxat', array_column($l4, 'state', 'id') === [1 => ''] && $l4[0]['advised'], $l4);
check('taklif: noto\'g\'ri so\'rovlar', !$do3(900, 'offers', ['class' => $c3['id'], 'to' => $c3['id']])['ok'] && !$do3(900, 'offer', $of + ['child' => 77, 'on' => true])['ok'] && !$do3(1, 'offer', $of + ['child' => 1, 'on' => true])['ok'] && !$do3(1, 'offer_accept', ['class' => $c4['id']])['ok']);
$l4 = $do3(900, 'offer', $of + ['child' => 1, 'on' => true])['rows'];
$do3(900, 'offer', $of + ['child' => 1, 'on' => true]);
$j4 = $db3->takeJob();
check('taklif: bitta xabar, bolaga ko\'rinadi', $l4[0]['state'] === 'offered' && $j4['kind'] === 'offer' && $j4['params'] === ['class' => $c4['id'], 'child' => 1] && $db3->takeJob() === null && $do3(1, 'load')['offers'] === [['class' => $c4['id'], 'name' => '2-sinf', 'tests' => 1]] && $do3(2, 'load')['offers'] === []);
$do3(900, 'offer', $of + ['child' => 1, 'on' => false]);
check('taklif: qaytarib olinsa, qabul qilib bo\'lmaydi', $do3(1, 'load')['offers'] === [] && !$do3(1, 'offer_accept', ['class' => $c4['id']])['ok']);
$do3(900, 'offer', $of + ['child' => 1, 'on' => true]);
$was = $do3(1, 'load');
$h4  = $do3(1, 'offer_accept', ['class' => $c4['id']]);
check('taklif: qabul qilsa, ikkala sinf ham, ball joyida', array_column($h4['classes'], 'name') === ['Mening sinfim', '2-sinf'] && count($h4['tests']) === count($was['tests']) + 1 && $h4['points'] === $was['points'] && $h4['offers'] === [] && array_column($h4['contests'], 'class') === [$c3['id'], $c4['id']] && $h4['contest'] === $h4['contests'][0] && $h4['contests'][1]['place'] === null, $h4['classes']);
check('taklif: qo\'shilgani belgilanadi, 1-sinf reytingi aralashmaydi', $do3(900, 'offers', $of)['rows'][0]['state'] === 'in' && $do3(1, 'rating', ['class' => $c4['id']])['rows'] === [] && !$db3->offer($c4['id'], 1));

// ---------- Eslatma ----------
$rem = new class extends Telegram {
    public array $to = [];
    public function __construct() {}
    public function sendMessage(int $chatId, string $text, ?array $markup = null): array { $this->to[] = $chatId; return []; }
};
$rdb2 = new Database("{$tmp}/remind.sqlite");
$rdb2->ensureTeacher(900, 'E'); $rc = $rdb2->classes(900)[0];
foreach ([1, 2, 3, 4, 5, 900] as $id) { $rdb2->join($id, $rc['code']); $rdb2->savePlayer($id, "Bola {$id}", null); }
$rdb2->blockChild((int) $rc['id'], 5, true);
$rq = new PDO("sqlite:{$tmp}/remind.sqlite");
$at = strtotime('2026-12-25 18:30:00');
$rq->exec("UPDATE players SET created_at = '2026-11-01 10:00:00'");
foreach ([1 => '2026-12-21 10:00:00', 2 => '2026-12-24 10:00:00', 3 => '2026-12-01 10:00:00', 5 => '2026-12-21 10:00:00', 900 => '2026-12-21 10:00:00'] as $id => $when) $rq->exec("INSERT INTO drills (user_id, class_id, kind, day, questions, total, started_at, finished_at) VALUES ({$id}, 1, 'misol', 'x', '[]', 1, '{$when}', '{$when}')");
$rq->exec("UPDATE players SET created_at = '2026-12-20 10:00:00' WHERE user_id = 4"); // kirgan, lekin hali boshlamagan
$go = fn(string $time, array $c = []) => QuizBot::remind($rem, $rdb2, $c, 'https://x.example/', strtotime($time));
check('eslatma: faqat kechqurun va yoqilgan bo\'lsa', $go('2026-12-25 16:59:00') === 0 && $go('2026-12-25 20:00:00') === 0 && $go('2026-12-25 18:30:00', ['reminders' => false]) === 0 && $rem->to === []);
check('eslatma: 3–14 kun kirmaganlarga, bir marta', $go('2026-12-25 18:30:00') === 2 && $rem->to === [1, 4] && $go('2026-12-25 18:40:00') === 0 && $go('2026-12-26 18:30:00') === 0, $rem->to);
$rq->exec("UPDATE drills SET finished_at = '2026-12-26 10:00:00' WHERE user_id = 1");
check('eslatma: qaytib kelib yana yo\'qolsa, yana bitta', $go('2026-12-30 18:30:00') === 2 && $rem->to === [1, 4, 1, 2], $rem->to);
$rq = null; unset($rdb2);unset($db3, $api3);

// ---------- Qayta yechganda yangi savollar ----------
$faults = [];
foreach ($ready as $k => $t) {
    foreach ($t['questions'] as $q) {
        $own = Misol::parts($q);
        $new = $own === null ? null : (new Misol)->like($t['questions'], $q);
        if ($new === null) { continue; }
        $n = Misol::parts($new);
        $same = array_filter(array_map(Misol::parts(...), $t['questions']), fn($p) => $p !== null && $p[1] === $own[1]);
        if ($n === null || ($n[1] === '+' ? $n[0] + $n[2] : $n[0] - $n[2]) !== $n[3] || $n[3] > max(array_column($same, 3)) || count(array_unique($new['o'])) !== min(4, max(3, count($q['o'])))) { $faults[] = [$k, $new]; }
    }
}
check('yangi misol: to\'g\'ri va mavzudan chiqmaydi', $faults === [], array_slice($faults, 0, 3));
$dbn = new Database("{$tmp}/renew.sqlite");
$apn = new PageApi($dbn, ['admin_id' => '900', 'contest_from' => '2000-01-01'] + $config, "{$tmp}/jobs", 'quiz_bot');
$don = fn(int $id, string $action, array $in = []) => $apn->handle(['id' => $id, 'first_name' => 'T'], ['action' => $action] + $in);
$cn  = $don(900, 'load')['class'];
$sql = new PDO("sqlite:{$tmp}/renew.sqlite");
$dbn->addReady($cn['id'], array_filter($ready, fn($t, $k) => str_contains($k, '1-sinf/matematika/') || str_contains($k, '1-sinf/ona-tili'), ARRAY_FILTER_USE_BOTH));
foreach ($dbn->tests($cn['id']) as $x) { $dbn->publish((int) $x['id'], true); }
$do1 = function (int $id, int $test, int $wrong = 0) use ($don, $sql) {
    $g = $don($id, 'start', ['test' => $test]);
    foreach (json_decode($sql->query("SELECT questions FROM attempts WHERE id = {$g['attempt']}")->fetchColumn(), true) as $n => $q) { $don($id, 'answer', ['attempt' => $g['attempt'], 'n' => $n, 'option' => $n < $wrong ? ($q['c'] + 1) % count($q['o']) : $q['c']]); }
    return $g;
};
foreach ([1 => 'Ali Bir', 2 => 'Vali Ikki', 3 => 'Lola Uch', 4 => 'Nodir Tort', 5 => 'Sora Besh'] as $id => $name) { $don($id, 'join', ['code' => $cn['code']]); $don($id, 'name', ['name' => $name]); }
$src = array_column($dbn->tests($cn['id']), null, 'source');
$faults = [];
foreach (['1-sinf/matematika/08-qoshish-10', '1-sinf/matematika/61-qiyin-otib-qoshish', '1-sinf/matematika/67-qiyin-masalalar', array_values(array_filter(array_keys($src), fn($k) => str_contains($k, 'ona-tili')))[5]] as $k) {
    $id = (int) $src[$k]['id'];
    $a  = array_column($do1(1, $id)['questions'], 'q');
    $b  = $do1(1, $id)['questions'];
    $c2 = array_column($do1(1, $id)['questions'], 'q');
    $orig = array_column($src[$k]['questions'], 'q');
    sort($orig); $a2 = $a; sort($a2);
    if ($a2 !== $orig || count($b) !== count($a) || count(array_intersect(array_column($b, 'q'), $a)) > 4 || $c2 === array_column($b, 'q') || isset($b[0]['c'])) { $faults[$k] = array_intersect(array_column($b, 'q'), $a); }
}
check('birinchi safar asl test, keyin yangi savollar', $faults === [], $faults);
$g1 = $don(1, 'start', ['test' => $id]); $g2 = $don(1, 'start', ['test' => $id]);
check('yarim qolgan urinish almashib ketmaydi', $g1 === $g2);
$own = $don(900, 'import', ['class' => $cn['id']] + $doc('O.txt', "1. Meva?\nA) olma\nB) tosh\nJavob: A\n2. Rang?\nA) qizil\nB) stol\nJavob: A"))['test']['id'];
$don(900, 'publish', ['test' => $own, 'on' => true]);
$do1(1, $own); $q2 = array_column($do1(1, $own)['questions'], 'q'); sort($q2);
check('o\'qituvchining o\'z testiga begona savol kirmaydi', $q2 === ['Meva?', 'Rang?'], $q2);

// ---------- Haftalik musobaqa ----------
$sql->exec('DELETE FROM attempts');
$w1 = date('Y-m-d', strtotime('monday this week -7 day'));
$tid = fn(int $i) => (int) array_values($src)[$i]['id'];
$do1(1, $tid(0)); $do1(2, $tid(0)); $do1(3, $tid(0), 5); $do1(4, $tid(0), 9);
$sql->exec("UPDATE attempts SET finished_at = '{$w1} 10:00:00'");
foreach ([1, 2, 3] as $i) { $do1(5, $tid($i), 14); $sql->exec("UPDATE attempts SET finished_at = '" . date('Y-m-d', strtotime("{$w1} +{$i} day")) . " 10:00:00' WHERE user_id = 5 AND test_id = " . $tid($i)); }
$h1 = $don(1, 'load');
check('musobaqa: g\'oliblar, teng ball bitta o\'rin, tirishqoq', array_map(fn($w) => [$w['name'], $w['place']], $h1['contest']['winners']) === [['Ali Bir', 1], ['Vali Ikki', 1], ['Lola Uch', 3], ['Sora Besh', 0]], $h1['contest']['winners']);
check('musobaqa: yangi hafta noldan, umumiy ball joyida', $h1['contest']['place'] === null && $h1['contest']['points'] === 0 && $h1['points'] > 0 && $h1['medals'] === [0, 1, 0, 0], $h1['contest']);
$do1(1, $tid(4), 3); $do1(2, $tid(4));
$h1 = $don(1, 'load')['contest'];
check('musobaqa: o\'rin va farq', $h1['place'] === 2 && $h1['next'] === 1 && $h1['gap'] === 3 && $don(2, 'load')['contest']['gap'] === 0, $h1);
$do1(2, $tid(4)); $rw = $don(1, 'rating', ['class' => $cn['id'], 'period' => 'week']);
check('musobaqa: bitta test haftada bir marta', $rw['rows'][0]['points'] === count($src[array_keys($src)[4]]['questions']) && count($rw['winners']) === 4 && $rw['left'] === 7 - (int) date('N'));
check('musobaqa: bola boshqaning ID sini ko\'rmaydi', !str_contains(json_encode([$rw, $h1]), 'user_id') && !isset($rw['rows'][0]['id']) && !isset($don(1, 'rating', ['class' => $cn['id']])['winners']));
$sql->exec('DELETE FROM attempts WHERE user_id = 1');
$ws = $don(900, 'winners', ['class' => $cn['id']])['weeks'];
check('musobaqa: g\'oliblar saqlanib qoladi, bolaga yopiq', count($ws) === 1 && $ws[0]['from'] === $w1 && $ws[0]['winners'][0]['name'] === 'Ali Bir' && !$don(1, 'winners', ['class' => $cn['id']])['ok'], $ws);
unset($dbn, $apn, $sql);

// ---------- Boshqa sinfni faqat ko'rish ----------
$dbv = new Database("{$tmp}/viewer.sqlite");
$apv = new PageApi($dbv, ['admin_id' => '900'] + $config, "{$tmp}/jobs", 'quiz_bot');
$dov = fn(int $id, string $action, array $in = []) => $apv->handle(['id' => $id, 'first_name' => 'T'], ['action' => $action] + $in);
$cv  = $dov(900, 'load')['class'];
$tv  = $dov(900, 'import', ['class' => $cv['id']] + $doc('V.txt', "1. Meva?\nA) olma\nB) tosh\nJavob: A"))['test']['id'];
$dov(900, 'publish', ['test' => $tv, 'on' => true]);
$dov(1, 'join', ['code' => $cv['code']]);
$dov(1, 'name', ['name' => 'Ali Valiyev']);
$dov(1, 'answer', ['attempt' => $av = $dov(1, 'start', ['test' => $tv])['attempt'], 'n' => 0, 'option' => 0]);
foreach ([901, 902] as $x) { $dbv->ensureTeacher($x, 'Ustoz'); }
$reads = [['class', ['class' => $cv['id']]], ['test', ['test' => $tv]], ['results', ['test' => $tv]], ['rating', ['class' => $cv['id']]], ['winners', ['class' => $cv['id']]], ['child', ['class' => $cv['id'], 'child' => 1]], ['mistakes', ['attempt' => $av]], ['start', ['test' => $tv]]];
check('ko\'rish: ruxsatsiz yopiq', array_filter($reads, fn($x) => $dov(901, ...$x)['ok']) === []);
$dbv->addViewer($cv['id'], 901);
check('ko\'rish: ruxsat bilan ochiq', array_filter($reads, fn($x) => !$dov(901, ...$x)['ok']) === []);
check('ko\'rish: boshqa o\'qituvchiga baribir yopiq', array_filter($reads, fn($x) => $dov(902, ...$x)['ok']) === []);
$hv = $dov(901, 'load');
check('ko\'rish: oxirgi sinf, kodsiz', $hv['class']['id'] === $cv['id'] && $hv['class']['view'] && $hv['class']['code'] === null && count($hv['children']) === 1 && array_column($hv['classes'], 'view') === [false, true] && !$dov(900, 'load')['class']['view'], $hv['class']);
foreach ([
    ['save', ['test' => $tv, 'title' => 'x', 'questions' => []]], ['publish', ['test' => $tv, 'on' => false]], ['delete', ['test' => $tv]], ['announce', ['test' => $tv]],
    ['class_rename', ['class' => $cv['id'], 'name' => 'x']], ['block', ['class' => $cv['id'], 'child' => 1, 'on' => true]], ['library', ['class' => $cv['id']]], ['library_add', ['class' => $cv['id'], 'keys' => $keys]],
    ['offers', ['class' => $cv['id'], 'to' => $dov(901, 'class_add', ['name' => 'Oz'])['class']['id']]],
    ['import', ['class' => $cv['id']] + $doc('a.txt', "1. X?\nA) p\nB) q")], ['ai', ['class' => $cv['id'], 'topic' => 'x', 'grade' => 1, 'count' => 5, 'language' => 'uz']],
] as [$action, $in]) {
    check("faqat ko'radi: {$action}", !$dov(901, $action, $in)['ok']);
}
check('ko\'rish: chatdagi fayl o\'z sinfiga tushadi', $dbv->currentClass(901)['teacher_id'] === 901);
$dbv->addViewer($cv['id'], 902, true);
$h2 = $dov(902, 'class', ['class' => $cv['id']]);
check('teng ustoz: to\'liq ochiq', $h2['ok'] && !$h2['class']['view'] && $h2['class']['code'] === $cv['code'] && array_column($h2['classes'], 'view') === [false, false] && !isset($h2['teachers']) && array_filter($reads, fn($x) => !$dov(902, ...$x)['ok']) === [], $h2['class']);
$nv = $dov(902, 'import', ['class' => $cv['id']] + $doc('N.txt', "1. X?\nA) p\nB) q\nJavob: A"))['test']['id'];
check('teng ustoz: o\'zgartiradi', $dov(902, 'publish', ['test' => $nv, 'on' => true])['ok'] && $dov(902, 'block', ['class' => $cv['id'], 'child' => 1, 'on' => true])['ok'] && $dov(902, 'block', ['class' => $cv['id'], 'child' => 1, 'on' => false])['ok']
    && $dov(902, 'delete', ['test' => $nv])['class']['id'] === $cv['id'] && $dbv->currentClass(902)['id'] === $cv['id'] && $dov(900, 'load')['ok'] && !$dov(902, 'invite')['ok']);
check('teng ustoz: egasining boshqa sinfi yopiq', !$dov(902, 'class', ['class' => $dov(900, 'class_add', ['name' => 'Boshqa'])['class']['id']])['ok']);
check('faqat ko\'radigan ustoz baribir o\'zgartira olmaydi', !$dov(901, 'publish', ['test' => $tv, 'on' => false])['ok']);
$dbv->removeViewer($cv['id'], 902);
check('teng ustoz: ruxsat olinsa yopiladi', !$dov(902, 'publish', ['test' => $tv, 'on' => false])['ok'] && !$dov(902, 'class', ['class' => $cv['id']])['ok']);
$dbv->removeViewer($cv['id'], 901);
check('ko\'rish: ruxsat olinsa yopiladi', array_filter($reads, fn($x) => $dov(901, ...$x)['ok']) === [] && $dov(901, 'load')['class']['id'] !== $cv['id']);
unset($dbv, $apv);

$page = (string) file_get_contents(dirname(__DIR__) . '/page/index.html');
check('orqaga tugmasi doim bor va qayerga qaytishini aytadi', str_contains($page, "const own = onBack && el('button', { class: 'link back', onclick: goBack }, '← ' + (onBack.label || 'Orqaga'))"));
check('domen almashganda jim qoladigan Telegram buyruqlari yo\'q', !str_contains($page, 'tg.showConfirm(') && !str_contains($page, 'tg.openTelegramLink('));

// ---------- Doimiy manzil: faqat manzil yuklanadi, main ga tegmaydi ----------
$pub = "{$tmp}/pub";
mkdir("{$pub}/data", 0777, true);
copy(dirname(__DIR__) . '/publish.php', "{$pub}/publish.php");
file_put_contents("{$pub}/data/api-url.txt", "https://a-b.trycloudflare.com\n");
$sh = fn(string $c) => trim((string) shell_exec($c . ' 2>&1'));
$sh('git init -q --bare ' . escapeshellarg("{$pub}/o.git") . ' && git -C ' . escapeshellarg($pub) . ' init -q && git -C ' . escapeshellarg($pub) . ' remote add origin ' . escapeshellarg("{$pub}/o.git"));
$run = fn() => $sh(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("{$pub}/publish.php"));
$run();
$in = 'git -C ' . escapeshellarg("{$pub}/o.git");
check('manzil yuklandi', $sh("{$in} show manzil:manzil.txt") === 'https://a-b.trycloudflare.com' && $sh("{$in} ls-tree -r --name-only manzil") === 'manzil.txt', @file_get_contents("{$pub}/data/publish.log"));
file_put_contents("{$pub}/data/api-url.txt", 'https://yomon.example.com');
$run();
check('begona manzil yuklanmaydi', $sh("{$in} show manzil:manzil.txt") === 'https://a-b.trycloudflare.com' && str_contains(file_get_contents("{$pub}/data/publish.log"), 'XATO'));
$rm = function (string $d) use (&$rm) { foreach (array_diff(scandir($d), ['.', '..']) as $f) { is_dir("{$d}/{$f}") ? $rm("{$d}/{$f}") : (@chmod("{$d}/{$f}", 0666) && @unlink("{$d}/{$f}")); } @rmdir($d); };
$rm($pub);

// ---------- Sinflar yo'q paytdagi baza ----------
$old = new PDO("sqlite:{$tmp}/old.sqlite");
$old->exec("CREATE TABLE tests (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, questions TEXT NOT NULL, published INTEGER NOT NULL DEFAULT 0, deleted INTEGER NOT NULL DEFAULT 0, version INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL);
    CREATE TABLE players (user_id INTEGER PRIMARY KEY, name TEXT NOT NULL, username TEXT, blocked INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL);
    INSERT INTO tests (title, questions, published, created_at) VALUES ('Eski', '[]', 1, 'x'); INSERT INTO players VALUES (5, 'Eski bola', NULL, 0, 'x'), (6, 'Chiqarilgan', NULL, 1, 'x')");
$old  = null;
$oldDb = new Database("{$tmp}/old.sqlite");
$oh   = (new PageApi($oldDb, $config, $tmp))->handle(['id' => 900, 'first_name' => 'E'], ['action' => 'load']);
check('eski baza egasining sinfiga o\'tadi', array_column($oh['tests'], 'title') === ['Eski'] && array_column($oh['children'], 'blocked', 'name') === ['Eski bola' => false, 'Chiqarilgan' => true], $oh);
$oldDb = null;

unset($db, $api, $bot);
array_map(fn($f) => @unlink($f), [...glob("{$tmp}/jobs/*"), ...glob("{$tmp}/*.*")]);
@rmdir("{$tmp}/jobs");
@rmdir($tmp);
echo $bad === 0 ? "HAMMA TESTLAR O'TDI: {$count} ta\n" : "{$bad} ta XATO, jami {$count}\n";
exit($bad === 0 ? 0 : 1);

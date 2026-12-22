<?php

/**
 * Word (.docx), Excel (.xlsx), CSV va TXT fayldan savollarni ajratadi.
 * Kutubxona va PHP zip kengaytmasi kerak emas. Xatolar InvalidArgumentException bo'lib chiqadi.
 */
class FileImport
{
    public const MAX_BYTES = 5 * 1024 * 1024;
    private const MAX_XML  = 20 * 1024 * 1024; // ochilgan holatda
    private const MARK     = "\x01";           // Word'da qalin yoki rangli yozilgan matn boshi

    /** @return array{title: string, questions: array, skipped: int} */
    public static function read(string $name, string $data): array
    {
        $ext = self::extension($name, $data);
        [$questions, $skipped] = match ($ext) {
            'xlsx'  => self::fromRows(self::xlsxRows($data)),
            'csv'   => self::fromRows(self::csvRows(self::utf8($data))),
            default => self::fromText(self::rawText($ext, $data)),
        };
        if ($questions === []) {
            throw new InvalidArgumentException("Faylda savol topilmadi. Savollar «1. Savol», variantlar «A) javob» ko'rinishida bo'lsin.");
        }
        if (count($questions) > Questions::MAX) {
            $skipped  += count($questions) - Questions::MAX;
            $questions = array_slice($questions, 0, Questions::MAX);
        }
        $title = Questions::text(pathinfo(str_replace('\\', '/', $name), PATHINFO_FILENAME), 80);
        if ($ext === 'txt' && preg_match('/^\s*Mavzu:\s*(\S.*)$/mu', self::utf8($data), $m)) {
            $title = Questions::text($m[1], 80);
        }
        return ['title' => $title !== '' ? $title : 'Yangi test', 'questions' => Questions::clean($questions), 'skipped' => $skipped];
    }

    /** AI uchun: faylning oddiy matni */
    public static function text(string $name, string $data): string
    {
        $ext  = self::extension($name, $data);
        $text = $ext === 'xlsx'
            ? implode("\n", array_map(fn($r) => implode(' | ', $r), self::xlsxRows($data)))
            : self::rawText($ext, $data);
        return trim(str_replace(self::MARK, '', $text));
    }

    private static function extension(string $name, string $data): string
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (strlen($data) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Fayl juda katta. 5 MB dan oshmasin.');
        }
        if ($ext === 'doc' || $ext === 'xls') {
            throw new InvalidArgumentException("Bu eski format. Faylni .{$ext}x qilib saqlab, qayta yuboring.");
        }
        if (!in_array($ext, ['docx', 'xlsx', 'csv', 'txt'], true)) {
            throw new InvalidArgumentException('Word (.docx), Excel (.xlsx), CSV yoki TXT fayl yuboring.');
        }
        return $ext;
    }

    private static function rawText(string $ext, string $data): string
    {
        return $ext === 'docx' ? self::docxText($data) : self::utf8($data);
    }

    private static function utf8(string $data): string
    {
        $data = match (true) {
            str_starts_with($data, "\xFF\xFE")     => mb_convert_encoding(substr($data, 2), 'UTF-8', 'UTF-16LE'),
            str_starts_with($data, "\xFE\xFF")     => mb_convert_encoding(substr($data, 2), 'UTF-8', 'UTF-16BE'),
            str_starts_with($data, "\xEF\xBB\xBF") => substr($data, 3),
            default                                => $data,
        };
        if (!mb_check_encoding($data, 'UTF-8')) {
            $data = mb_convert_encoding($data, 'UTF-8', 'Windows-1251'); // eski Windows'dagi kirillcha fayl
        }
        return str_replace(self::MARK, '', $data);
    }

    // ---------- Oddiy matn ----------

    /** @return array{0: array, 1: int} savollar va variantlari yetmagani uchun tashlab ketilganlar soni */
    public static function fromText(string $text): array
    {
        $text = preg_replace('/\r\n?|\x{2028}|\x{000B}/u', "\n", $text);
        if (preg_match('/^\s*\+{3,}\s*$/m', $text) && preg_match('/^\s*={3,}\s*$/m', $text)) {
            return self::fromHemis($text);
        }

        $list  = [];     // ['n' => raqami, 'q' => savol, 'o' => [], 'l' => [harflar], 'c' => javob]
        $cur   = null;
        $blank = false;
        $key   = false;  // oxiridagi «Javoblar: 1-A, 2-B» qismi
        $keys  = [];
        $push  = function () use (&$list, &$cur) {
            if ($cur !== null) {
                $list[] = $cur;
            }
            $cur = null;
        };

        foreach (explode("\n", self::splitInline($text)) as $line) {
            $line  = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $line));
            $plain = trim(str_replace(self::MARK, '', $line));
            if ($plain === '') {
                $blank = true;
                continue;
            }
            $wasBlank = $blank;
            $blank    = false;

            if (preg_match('/^(?:to\W?g\W?ri )?(?:javoblar|kalitlar|kalit|answers|ответы)\b\s*[:\-–]?\s*(.*)$/iu', $plain, $m)) {
                $push();
                $key   = true;
                $plain = $m[1];
            }
            if ($key) {
                preg_match_all('/(\d{1,3})\s*[-–—.):=]*\s*([A-Fa-fАБВГДЕСабвгдес])(?![\p{L}])/u', $plain, $m, PREG_SET_ORDER);
                foreach ($m as $pair) {
                    $keys[(int) $pair[1]] = self::letter($pair[2]);
                }
                continue;
            }

            if ($cur !== null && preg_match('/^(?:to\W?g\W?ri )?(?:javobi?|answer|ответ)\s*[:\-–]\s*(.+)$/iu', $plain, $m)) {
                $cur['c'] = $m[1];
                continue;
            }
            if (preg_match('/^([*+#✅✓]?)\s*([A-Fa-fАБВГДЕСабвгдес])\s*[).:]\s*(.+)$/u', $plain, $m) && $cur !== null) {
                self::addOption($cur, $m[3], self::letter($m[2]), $m[1] !== '', str_contains($line, self::MARK));
                continue;
            }
            if (preg_match('/^(?:savol\s*)?№?\s*(\d{1,3})\s*(?:[.):]|-\s*savol[.:)]?)\s*(.+)$/iu', $plain, $m)) {
                $push();
                $cur = ['n' => (int) $m[1], 'q' => $m[2], 'o' => [], 'l' => [], 's' => [], 'c' => null];
                continue;
            }
            if ($cur !== null && preg_match('/^([-+*•✅✓])\s*(.+)$/u', $plain, $m)) {
                self::addOption($cur, $m[2], '', in_array($m[1], ['+', '*', '✅', '✓'], true), str_contains($line, self::MARK));
                continue;
            }

            // Raqamsiz qator: yangi savolmi yoki oldingisining davomi?
            if ($cur === null || (count($cur['o']) >= 2 && ($wasBlank || str_ends_with($plain, '?')))) {
                $push();
                $cur = ['n' => null, 'q' => $plain, 'o' => [], 'l' => [], 's' => [], 'c' => null];
            } elseif ($cur['o'] !== []) {
                $cur['o'][array_key_last($cur['o'])] .= ' ' . $plain;
            } elseif ($cur['n'] === null && $wasBlank) {
                $cur['q'] = $plain; // savoldan oldingi sarlavha ekan
            } else {
                $cur['q'] .= ' ' . $plain;
            }
        }
        $push();

        $out     = [];
        $skipped = 0;
        foreach ($list as $q) {
            if (count($q['o']) < 2 || count($q['o']) > 6 || count(array_unique($q['o'])) < count($q['o'])) {
                $skipped += (int) ($q['n'] !== null || $q['o'] !== []); // sarlavha savol emas
                continue;
            }
            $answer = $q['c'] ?? $keys[$q['n'] ?? count($out) + 1] ?? null;
            if (is_string($answer)) {
                $answer = self::findAnswer($answer, $q['o'], $q['l']);
            }
            if ($answer === null && count($q['s']) === 1) {
                $answer = $q['s'][0]; // faqat bittasi qalin yoki rangli: to'g'ri javob o'sha
            }
            $out[] = ['q' => $q['q'], 'o' => $q['o'], 'c' => $answer];
        }
        return [$out, $skipped];
    }

    private static function addOption(array &$cur, string $text, string $letter, bool $correct, bool $strong): void
    {
        $clean = preg_replace('/\s*(?:[*✅✓]|(?<=\s)[+#]|\(\s*to\W?g\W?ri(?: javob)?\s*\))\s*$/iu', '', $text);
        $index = count($cur['o']);
        $cur['o'][] = trim($clean) !== '' ? trim($clean) : $text;
        $cur['l'][] = $letter;
        if ($correct || ($clean !== $text && trim($clean) !== '')) {
            $cur['c'] = $index;
        }
        if ($strong) {
            $cur['s'][] = $index;
        }
    }

    /** «1. 2+2=? A) 3 B) 4 C) 5» bitta qatorda bo'lsa, variantlarni alohida qatorga ajratadi */
    private static function splitInline(string $text): string
    {
        $lines = explode("\n", $text);
        foreach ($lines as &$line) {
            foreach (['\)', '\.'] as $end) {
                if (preg_match("/(?:^|[\\s\x01])[*+#]?[AaАа]{$end}.*\\s[*+#]?\x01?[BbБбВв]{$end}/u", $line)) {
                    $line = preg_replace("/\\s+(?=[*+#]?\x01?[A-Fa-fАБВГДЕСабвгдес]{$end}\\s*\\S)/u", "\n", $line);
                    break;
                }
            }
        }
        return implode("\n", $lines);
    }

    /** Kirillcha А, В, С, Е ko'rinishi lotincha bilan bir xil: bitta harfga keltiramiz */
    private static function letter(string $letter): string
    {
        return strtr(mb_strtoupper($letter), ['А' => 'A', 'В' => 'B', 'С' => 'C', 'Е' => 'E']);
    }

    /** Javob harf, raqam yoki variantning o'zi bo'lishi mumkin */
    private static function findAnswer(string $answer, array $options, array $letters): ?int
    {
        $answer = trim($answer);
        $same   = array_search(mb_strtolower($answer), array_map('mb_strtolower', $options), true);
        if (preg_match('/^(\p{L})(?:[).:]|\s*$)/u', $answer, $m)) {
            $byLetter = array_search(self::letter($m[1]), $letters, true);
            if ($byLetter !== false) {
                return $byLetter;
            }
        }
        if ($same !== false) {
            return $same;
        }
        if (preg_match('/^([A-F])$/', self::letter($answer)) && isset($options[ord(self::letter($answer)) - 65])) {
            return ord(self::letter($answer)) - 65;
        }
        return ctype_digit($answer) && isset($options[(int) $answer - 1]) ? (int) $answer - 1 : null;
    }

    /** «savol ==== #to'g'ri ==== javob ++++» ko'rinishi (HEMIS) */
    private static function fromHemis(string $text): array
    {
        $out     = [];
        $skipped = 0;
        foreach (preg_split('/^\s*\+{3,}\s*$/m', str_replace(self::MARK, '', $text)) as $block) {
            $parts = array_values(array_filter(
                array_map(fn($p) => Questions::text($p, 500), preg_split('/^\s*={3,}\s*$/m', $block)),
                fn($p) => $p !== ''
            ));
            if ($parts === []) {
                continue;
            }
            $correct = null;
            $options = [];
            foreach (array_slice($parts, 1) as $i => $o) {
                if (str_starts_with($o, '#')) {
                    $correct = $i;
                    $o       = ltrim($o, "# \t");
                }
                $options[] = $o;
            }
            if (count($options) < 2 || count($options) > 6 || in_array('', $options, true) || count(array_unique($options)) < count($options)) {
                $skipped++;
                continue;
            }
            $out[] = ['q' => $parts[0], 'o' => $options, 'c' => $correct];
        }
        return [$out, $skipped];
    }

    // ---------- Jadval ----------

    /** Qator: savol, variantlar, to'g'ri javob (harf, raqam yoki matn) */
    private static function fromRows(array $rows): array
    {
        $rows = array_values(array_filter(
            array_map(fn($r) => array_map(fn($c) => Questions::text($c, 500), $r), $rows),
            fn($r) => implode('', $r) !== ''
        ));
        if ($rows === []) {
            return [[], 0];
        }

        $first   = 0;
        $correct = null; // to'g'ri javob ustuni
        $head    = array_map('mb_strtolower', $rows[0]);
        $ask     = array_key_first(array_filter($head, fn($h) => preg_match('/^(savol|question|вопрос)/u', $h) && !str_contains($h, '?')));
        if ($ask !== null) {
            $first = $ask;
            array_shift($rows);
            $right = array_keys(array_filter($head, fn($h) => (bool) preg_match('/to\W?g\W?ri|correct|правильн/u', $h)));
            $some  = array_keys(array_filter($head, fn($h) => (bool) preg_match('/^(javobi?|answer|ответ)$/u', $h)));
            $correct = $right[0] ?? (count($some) === 1 ? $some[0] : null);
        } elseif (count(array_filter($rows, fn($r) => ctype_digit($r[0] ?? '') && !is_numeric($r[1] ?? '0'))) === count($rows)) {
            $first = 1; // birinchi ustun tartib raqami
        }

        $out     = [];
        $skipped = 0;
        foreach ($rows as $row) {
            $question = $row[$first] ?? '';
            $answer   = $correct !== null ? ($row[$correct] ?? '') : null;
            $options  = [];
            foreach ($row as $i => $cell) {
                if ($i > $first && $i !== $correct && $cell !== '') {
                    $options[] = $cell;
                }
            }
            if ($correct === null && count($options) >= 3) {
                // Sarlavhasiz: oxirgi katak harf, raqam yoki variantlardan birining takrori bo'lsa, u javob
                $last = end($options);
                $rest = array_slice($options, 0, -1);
                $isLetter = preg_match('/^[A-Fa-f]$/', $last) && !preg_match('/^[A-Fa-f]$/', $rest[0]);
                $isNumber = ctype_digit($last) && !is_numeric($rest[0]);
                if (in_array($last, $rest, true) || $isLetter || $isNumber) {
                    $answer  = $last;
                    $options = $rest;
                }
            }
            if ($question === '' || count($options) < 2 || count($options) > 6 || count(array_unique($options)) < count($options)) {
                $skipped++;
                continue;
            }
            $out[] = ['q' => $question, 'o' => $options, 'c' => $answer === null || $answer === '' ? null : self::findAnswer($answer, $options, [])];
        }
        return [$out, $skipped];
    }

    private static function csvRows(string $text): array
    {
        $line = strtok($text, "\n") ?: '';
        $sep  = array_reduce([';', "\t", ','], fn($best, $s) => substr_count($line, $s) > substr_count($line, $best) ? $s : $best, ';');
        $file = fopen('php://temp', 'r+');
        fwrite($file, $text);
        rewind($file);
        $rows = [];
        while (($row = fgetcsv($file, null, $sep, '"', '')) !== false) {
            $rows[] = array_map('strval', $row);
        }
        fclose($file);
        return $rows;
    }

    // ---------- Word va Excel: ichida XML bo'lgan zip ----------

    private static function docxText(string $zip): string
    {
        $doc = self::xml(self::unzip($zip, 'word/document.xml') ?? throw new InvalidArgumentException('Word fayl ochilmadi.'));

        // Avtomatik raqamlash («1.», «A)») matnda yo'q, uni numbering.xml dan tiklaymiz
        $formats = [];
        $raw     = self::unzip($zip, 'word/numbering.xml');
        if ($raw !== null) {
            $num      = self::xml($raw);
            $abstract = [];
            foreach ($num->query('//w:abstractNum') as $a) {
                foreach ($num->query('w:lvl', $a) as $lvl) {
                    $abstract[$a->getAttribute('w:abstractNumId')][(int) $lvl->getAttribute('w:ilvl')] = $num->evaluate('string(w:numFmt/@w:val)', $lvl);
                }
            }
            foreach ($num->query('//w:num') as $n) {
                $formats[$n->getAttribute('w:numId')] = $abstract[$num->evaluate('string(w:abstractNumId/@w:val)', $n)] ?? [];
            }
        }

        // Raqamlash qatorning o'zida emas, uning stilida («List Number») ham turishi mumkin
        $styles = [];
        $raw    = self::unzip($zip, 'word/styles.xml');
        if ($raw !== null) {
            $x = self::xml($raw);
            foreach ($x->query('//w:style[w:pPr/w:numPr/w:numId]') as $s) {
                $styles[$s->getAttribute('w:styleId')] = $x->evaluate('string(w:pPr/w:numPr/w:numId/@w:val)', $s);
            }
        }

        $lines  = [];
        $counts = [];
        foreach ($doc->query('//w:body//w:p') as $p) {
            $prefix = '';
            $style  = $doc->evaluate('string(w:pPr/w:pStyle/@w:val)', $p);
            $numId  = $doc->evaluate('string(w:pPr/w:numPr/w:numId/@w:val)', $p) ?: ($styles[$style] ?? '');
            if ($numId !== '' && isset($formats[$numId])) {
                $level = (int) $doc->evaluate('string(w:pPr/w:numPr/w:ilvl/@w:val)', $p);
                $count = $counts[$numId][$level] = ($counts[$numId][$level] ?? 0) + 1;
                $counts[$numId] = array_filter($counts[$numId], fn($l) => $l <= $level, ARRAY_FILTER_USE_KEY); // ichki ro'yxat qaytadan boshlanadi
                $prefix = match ($formats[$numId][$level] ?? '') {
                    'decimal'                    => "{$count}. ",
                    'upperLetter', 'lowerLetter' => $count <= 6 ? chr(64 + $count) . ') ' : '- ',
                    'bullet'                     => '- ',
                    default                      => '',
                };
            }
            $text = '';
            foreach ($doc->query('.//w:r', $p) as $r) {
                $part = '';
                foreach ($doc->query('w:t | w:tab | w:br', $r) as $t) {
                    $part .= match ($t->localName) { 't' => $t->textContent, 'tab' => ' ', default => "\n" };
                }
                $strong = $doc->evaluate(
                    "boolean(w:rPr/w:b[not(@w:val='0' or @w:val='false')] | w:rPr/w:highlight[@w:val!='none']"
                    . " | w:rPr/w:color[@w:val!='auto' and @w:val!='000000'])", $r);
                $text .= $strong && trim($part) !== '' ? self::MARK . $part : $part;
            }
            $lines[] = trim($text, " \n") === '' ? '' : $prefix . $text;
            if (preg_match('/^(heading|title|subtitle)/i', $style)) {
                $lines[] = ''; // sarlavha keyingi savolga qo'shilib ketmasin
            }
        }
        return implode("\n", $lines);
    }

    private static function xlsxRows(string $zip): array
    {
        $names = self::zipNames($zip);
        $sheets = array_values(array_filter($names, fn($n) => (bool) preg_match('#^xl/worksheets/sheet\d+\.xml$#', $n)));
        natsort($sheets);
        $sheet = self::unzip($zip, reset($sheets) ?: '') ?? throw new InvalidArgumentException('Excel fayl ochilmadi.');

        $shared = [];
        $raw    = self::unzip($zip, 'xl/sharedStrings.xml');
        if ($raw !== null) {
            $x = self::xml($raw);
            foreach ($x->query('//m:si') as $si) {
                $shared[] = implode('', array_map(fn($t) => $t->textContent, iterator_to_array($x->query('m:t | m:r/m:t', $si))));
            }
        }

        $rows = [];
        $x    = self::xml($sheet);
        foreach ($x->query('//m:sheetData/m:row') as $row) {
            $cells = [];
            foreach ($x->query('m:c', $row) as $c) {
                $col = 0;
                foreach (str_split(preg_replace('/\d+/', '', $c->getAttribute('r')) ?: 'A') as $ch) {
                    $col = $col * 26 + ord($ch) - 64;
                }
                if ($col > 20) {
                    break;
                }
                $value = $c->getAttribute('t') === 'inlineStr'
                    ? $x->evaluate('string(m:is)', $c)
                    : $x->evaluate('string(m:v)', $c);
                $cells[$col - 1] = $c->getAttribute('t') === 's' ? ($shared[(int) $value] ?? '') : $value;
            }
            if ($cells !== []) {
                $rows[] = array_replace(array_fill(0, max(array_keys($cells)) + 1, ''), $cells);
            }
        }
        return $rows;
    }

    private static function xml(string $xml): DOMXPath
    {
        $doc = new DOMDocument();
        // DOCTYPE bu fayllarda bo'lmaydi, u orqali tashqi fayl o'qitish yoki xotirani to'ldirish mumkin
        if (stripos($xml, '<!DOCTYPE') !== false || !@$doc->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new InvalidArgumentException('Fayl buzilgan, ochilmadi.');
        }
        $path = new DOMXPath($doc);
        $path->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $path->registerNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        return $path;
    }

    /** Zip mundarijasi: nom => [usul, siqilgan hajm, joyi] */
    private static function zipEntries(string $zip): array
    {
        $end = strrpos($zip, "PK\x05\x06");
        if ($end === false || strlen($zip) < $end + 22) {
            throw new InvalidArgumentException('Fayl buzilgan, ochilmadi.');
        }
        $info    = unpack('vcount/Vsize/Voffset', substr($zip, $end + 10, 10));
        $pos     = $info['offset'];
        $entries = [];
        for ($i = 0; $i < $info['count'] && substr($zip, $pos, 4) === "PK\x01\x02" && strlen($zip) >= $pos + 46; $i++) {
            $h = unpack('vmethod/x8/Vpacked/x4/vname/vextra/vcomment/x8/Voffset', substr($zip, $pos + 10, 36));
            $entries[substr($zip, $pos + 46, $h['name'])] = [$h['method'], $h['packed'], $h['offset']];
            $pos += 46 + $h['name'] + $h['extra'] + $h['comment'];
        }
        return $entries;
    }

    private static function zipNames(string $zip): array
    {
        return array_keys(self::zipEntries($zip));
    }

    private static function unzip(string $zip, string $name): ?string
    {
        $entry = self::zipEntries($zip)[$name] ?? null;
        if ($entry === null) {
            return null;
        }
        [$method, $packed, $offset] = $entry;
        $sizes = substr($zip, $offset + 26, 4);
        if (strlen($sizes) < 4) {
            throw new InvalidArgumentException('Fayl buzilgan, ochilmadi.');
        }
        $h    = unpack('vname/vextra', $sizes);
        $body = substr($zip, $offset + 30 + $h['name'] + $h['extra'], $packed);
        $data = $method === 8 ? @gzinflate($body, self::MAX_XML) : ($method === 0 ? $body : false);
        if ($data === false) {
            throw new InvalidArgumentException('Fayl buzilgan yoki juda katta.');
        }
        return $data;
    }
}

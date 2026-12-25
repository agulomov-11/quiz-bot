<?php

use Random\Randomizer;

/**
 * Misollarni o'zi tuzadi («Misollar» mashqi, kunlik topshiriq, kitoblar/ dagi qiyin misollar).
 * Javob har doim 0 dan 100 gacha. Xato variantlar tasodifiy emas: bolalar ko'p qiladigan xatolar
 * (o'nlikni unutish, bittaga adashish, qo'shish o'rniga ayirish), aks holda javobni taxmin qilish oson bo'ladi.
 */
class Misol
{
    /** kalit => [nomi, belgisi] */
    public const TOPICS = [
        'qoshish' => ["Qo'shish", '+'], 'ayirish' => ['Ayirish', '−'], 'aralash' => ["Qo'shish va ayirish", '±'],
        'yashirin' => ['Yashiringan son', '□'], 'uch-son' => ['Uch sonli misollar', '123'], 'taqqoslash' => ['Taqqoslash', '<'],
        'kopaytirish' => ["Ko'paytirish va bo'lish", '×'],
    ];
    public const LEVELS = [1 => 'Oson', 2 => "O'rta", 3 => 'Qiyin'];

    public function __construct(private Randomizer $rnd = new Randomizer())
    {
    }

    /** Keyingi mashqning darajasi: 10 tadan 9 ta to'g'ri bo'lsa oshadi, 5 ta va undan kam bo'lsa tushadi */
    public static function nextLevel(int $level, int $score, int $total): int
    {
        $step = $score >= $total * 0.9 ? 1 : ($score <= $total * 0.5 ? -1 : 0);
        return max(1, min(count(self::LEVELS), $level + $step));
    }

    /** Takrorlanmaydigan misollar. @param string[] $skip yaqinda chiqqan savollar, iloji bo'lsa qaytarilmaydi */
    public function set(string $topic, int $level, int $count, array $skip = []): array
    {
        $out = [];
        $old = array_flip($skip);
        for ($try = 0; count($out) < $count && $try < $count * 200; $try++) {
            $q = $this->one($topic, $level);
            if (!isset($out[$q['q']]) && ($try > $count * 40 || !isset($old[$q['q']]))) {
                $out[$q['q']] = $q;
            }
        }
        return array_values($out);
    }

    /** @return array{q: string, o: string[], c: int} */
    public function one(string $topic, int $level): array
    {
        switch ($topic) {
            case 'qoshish':
            case 'ayirish':
            case 'aralash':
                [$a, $sign, $b, $r] = $this->pair($topic === 'aralash' ? $this->sign() : ($topic === 'qoshish' ? '+' : '−'), $level);
                return $this->question("{$a} {$sign} {$b} = ?", $r, $this->slips($a, $sign, $b, $r), $level);
            case 'yashirin':
                [$a, $sign, $b, $r] = $this->pair($this->sign(), $level);
                $first = $this->rnd->getInt(0, 1) === 1;
                $x     = $first ? $a : $b;
                $wrong = $sign === '+' ? $r + ($first ? $b : $a) : ($first ? $r - $b : $a + $r); // amalni teskari bajargan
                return $this->question("□ o'rnida qaysi son? " . ($first ? "□ {$sign} {$b}" : "{$a} {$sign} □") . " = {$r}", $x, [$wrong, $x + 10, $x - 10, $r], $level);
            case 'uch-son':
                return $this->chain($level);
            case 'taqqoslash':
                return $this->compare($level);
            case 'kopaytirish':
                return $this->times($level);
        }
        throw new InvalidArgumentException("Bunday mavzu yo'q.");
    }

    /** «a + b = ?» yoki «□ o'rnida qaysi son? a − □ = r» bo'lsa: [a, amal, b, natija, yashiringani]. Boshqa savol bo'lsa null */
    public static function parts(array $q): ?array
    {
        if (!preg_match('/^(?:□ o\'rnida qaysi son\? )?(\d+|□) ([+−]) (\d+|□) = (\d+|\?)$/u', $q['q'], $m) || $q['c'] === null || !ctype_digit($x = $q['o'][$q['c']])) {
            return null;
        }
        [, $a, $sign, $b, $r] = $m;
        $hidden = $a === '□' ? 'a' : ($b === '□' ? 'b' : null);
        if (($hidden === null) !== ($r === '?') || $a === $b && $hidden !== null) {
            return null;
        }
        return [(int) ($hidden === 'a' ? $x : $a), $sign, (int) ($hidden === 'b' ? $x : $b), (int) ($hidden === null ? $x : $r), $hidden];
    }

    /**
     * Testdagi misolga o'xshash, lekin sonlari boshqa misol: mavzusi o'zgarmaydi (10 ichida bo'lsa 10 ichida qoladi,
     * o'nlikdan o'tmaydigan bo'lsa o'tmaydi). Ikkita nomzoddan sonlari kattarog'i olinadi, shuning uchun biroz qiyinroq.
     * @param array $test testning hamma savollari, chegaralar shulardan olinadi
     * @param array<string, mixed> $skip kalitlari: chiqmasligi kerak bo'lgan savollar
     */
    public function like(array $test, array $q, array $skip = []): ?array
    {
        $own = self::parts($q);
        if ($own === null) {
            return null;
        }
        [, $sign, , , $hidden] = $own;
        $same  = array_filter(array_map(self::parts(...), $test), fn($p) => $p !== null && $p[1] === $sign && ($p[4] === null) === ($hidden === null));
        $carry = fn($a, $b) => $sign === '+' ? $a % 10 + $b % 10 >= 10 : $a % 10 < $b % 10;
        $over  = array_unique(array_map(fn($p) => $carry($p[0], $p[2]), $same));
        $tens  = array_filter($same, fn($p) => $p[0] % 10 || $p[2] % 10) === [] ? 10 : 1;
        [$a0, $a1, $b0, $b1, $r0, $r1] = [min($c = array_column($same, 0)), max($c), min($c = array_column($same, 2)), max($c), min($c = array_column($same, 3)), max($c)];
        if (max($a1, $b1, $r1) > 100) {
            return null;
        }
        $found = [];
        for ($i = 0; $i < 600 && count($found) < 2; $i++) {
            $a = $tens * $this->rnd->getInt(intdiv($a0, $tens), intdiv($a1, $tens));
            $b = $tens * $this->rnd->getInt(intdiv($b0, $tens), intdiv($b1, $tens));
            $n = $sign === '+' ? $a + $b : $a - $b;
            if ($n < $r0 || $n > $r1 || count($over) === 1 && $carry($a, $b) !== reset($over)) {
                continue;
            }
            $text = $hidden === null ? "{$a} {$sign} {$b} = ?" : "□ o'rnida qaysi son? " . ($hidden === 'a' ? "□ {$sign} {$b}" : "{$a} {$sign} □") . " = {$n}";
            if (!isset($skip[$text])) {
                $found[] = [$a + $b, $text, $hidden === 'a' ? $a : ($hidden === 'b' ? $b : $n), $a, $b, $n];
            }
        }
        if ($found === []) {
            return null;
        }
        [, $text, $x, $a, $b, $n] = max($found);
        return $this->question($text, $x, $hidden === null ? $this->slips($a, $sign, $b, $n) : [$x + 10, $x - 10, $n], count($q['o']) > 3 ? 2 : 1);
    }

    private function sign(): string
    {
        return $this->rnd->getInt(0, 1) === 1 ? '+' : '−';
    }

    /**
     * Ikki sonli misol. 1: 20 ichida (8 + 7). 2: o'nlikdan o'tmaydi (26 − 13) yoki bir xonali son bilan o'tadi (47 + 6).
     * 3: ikki xonali sonlar, o'nlikdan o'tadi (34 + 58, 62 − 38).
     * @param ?bool $plain 2-darajada: true — faqat ikki xonali sonlar
     * @return array{0: int, 1: string, 2: int, 3: int}
     */
    public function pair(string $sign, int $level, ?bool $plain = null): array
    {
        $int = $this->rnd->getInt(...);
        if ($level === 1) {
            if ($sign === '+') {
                $a = $int(3, 15);
                $b = $int(2, min(9, 20 - $a));
                return [$a, '+', $b, $a + $b];
            }
            $a = $int(6, 20);
            $b = $int(2, min(9, $a - 1));
            return [$a, '−', $b, $a - $b];
        }
        if ($level === 2 && !($plain ?? $int(1, 3) > 1)) {
            $b    = $int(3, 9);
            $ones = $sign === '+' ? $int(10 - $b, 9) : $int(0, $b - 1);
            $a    = 10 * ($sign === '+' ? $int(1, 8) : $int(2, 9)) + $ones;
            return [$a, $sign, $b, $sign === '+' ? $a + $b : $a - $b];
        }
        // Qo'shiluvchilar va yig'indi tuziladi, ayirish shuning teskarisi
        $t1 = $int(1, $level === 3 ? 7 : 8);
        $t2 = $int(1, ($level === 3 ? 8 : 9) - $t1);
        $o1 = $level === 3 ? $int(2, 9) : $int(1, 8);
        $o2 = $level === 3 ? $int(max(2, 10 - $o1), 9) : $int(1, 9 - $o1);
        $a  = 10 * $t1 + $o1;
        $b  = 10 * $t2 + $o2;
        return $sign === '+' ? [$a, '+', $b, $a + $b] : [$a + $b, '−', $a, $b];
    }

    /** Ko'p uchraydigan xatolar, avval eng ishonarlisi */
    private function slips(int $a, string $sign, int $b, int $r): array
    {
        if ($sign === '+') {
            return $a % 10 + $b % 10 >= 10 ? [$r - 10, $r + 10] : [$r + 10, $r - 10];
        }
        // 62 − 38: birliklarni teskari ayirgan (8 − 2 = 6) va o'nlikni unutgan
        $flip = 10 * (intdiv($a, 10) - intdiv($b, 10)) + abs($a % 10 - $b % 10);
        return [$flip, $r + 10, $r - 10];
    }

    private function chain(int $level): array
    {
        do {
            [$a, $s1, $b, $m] = $this->pair($this->sign(), $level);
            $s2 = $s1 === '+' ? '−' : '+';
            $c  = $level === 1 ? $this->rnd->getInt(2, 9) : ($level === 2 ? $this->rnd->getInt(3, 20) : $this->rnd->getInt(12, 48));
            $r  = $s2 === '+' ? $m + $c : $m - $c;
        } while ($r < 1 || $r > ($level === 1 ? 20 : 100) || $c === $b);
        $other = $s2 === '+' ? $m - $c : $m + $c;
        return $this->question("{$a} {$s1} {$b} {$s2} {$c} = ?", $r, [$r + 10, $r - 10, $other], $level);
    }

    /** Tenglik ham, 1-2 ga farq ham teng ehtimol bilan chiqadi: sonlarga qarab emas, hisoblab topiladi */
    private function compare(int $level): array
    {
        do {
            [$a, $sign, $b, $r] = $this->pair($this->sign(), $level);
            $other = $r + [0, 0, 1, 2, -1, -2, 10, -10][$this->rnd->getInt(0, 7)];
        } while ($other < 1 || $other > 100);
        $right = (string) $other;
        if ($level === 3) {
            $x     = $this->rnd->getInt(1, max(1, $other - 1));
            $right = $other > 20 && $x < $other ? "{$x} + " . ($other - $x) : $right;
        }
        return ['q' => "Qaysi belgi to'g'ri? {$a} {$sign} {$b} □ {$right}", 'o' => ['<', '=', '>'], 'c' => ($r <=> $other) + 1];
    }

    private function times(int $level): array
    {
        $a = $level === 1 ? [2, 3, 5, 10][$this->rnd->getInt(0, 3)] : $this->rnd->getInt(2, $level === 2 ? 6 : 9);
        $b = $this->rnd->getInt(2, $level === 1 ? 9 : 10);
        $r = $a * $b;
        if ($level > 1 && $this->rnd->getInt(0, 1) === 1) {
            return $this->question("{$r} : {$a} = ?", $b, [$b + 1, $b - 1, $a, $b + 2], $level);
        }
        return $this->question("{$a} × {$b} = ?", $r, [$r + $a, $r - $a, $r + $b, $a + $b], $level);
    }

    /** Birinchi darajada 3 ta, keyingilarida 4 ta variant */
    private function question(string $text, int $right, array $wrong, int $level): array
    {
        $near    = $this->rnd->shuffleArray([$right - 1, $right + 1, $right + 2, $right - 2]);
        $count   = $level === 1 ? 2 : 3;
        // Bittaga adashgan variant doim bo'lsin: oxirgi raqamga qarab topib bo'lmaydi
        $list    = $level === 1 ? $near : [...array_slice($wrong, 0, $count - 1), $near[0], ...array_slice($wrong, $count - 1), ...array_slice($near, 1), $right + 3, $right + 4];
        $list    = array_values(array_unique(array_filter([...$list, $right + 3, $right + 4], fn($x) => $x >= 0 && $x <= 100 && $x !== $right)));
        $options = $this->rnd->shuffleArray([$right, ...array_slice($list, 0, $count)]);
        return ['q' => $text, 'o' => array_map(strval(...), $options), 'c' => array_search($right, $options, true)];
    }
}

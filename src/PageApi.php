<?php

/**
 * Sahifa so'rovlari (api.php orqali). $user imzosi tekshirilgan Telegram foydalanuvchisi.
 *
 * Bola:       faqat o'zi kirgan sinflarning testlari va o'z natijasi. Reytingda sinfdoshlarining faqat ismi va bali.
 * O'qituvchi: faqat o'z sinflari. Har bir amal ownClass() yoki ownTest() dan o'tadi.
 *             Boshqa sinfga ruxsat (viewers): edit = 1 bo'lsa o'ziniki kabi boshqaradi, bo'lmasa faqat ko'radi: seeClass(), seeTest(). O'zgartiradigan amalga bular ishlatilmaydi.
 * Bot egasi:  (config'dagi admin_id) o'qituvchi, yana o'qituvchilarni qo'shadi va to'xtatadi.
 *             Boshqalarning sinfidagi bolalar va natijalarni u ham ko'rmaydi.
 */
class PageApi
{
    /** Fanlar, sahifadagi tartibda. Fani belgilanmagan test birinchisiga kiradi. */
    public const SUBJECTS = [
        'boshlangich' => "Boshlang'ich", 'matematika' => 'Matematika', 'ona-tili-va-oqish' => 'Ona tili',
        'ingliz-tili' => 'Ingliz tili', 'tabiiy-fanlar' => 'Tabiiy fanlar', 'tarbiya' => 'Tarbiya',
    ];

    private Library $library;

    /** @param string $jobDir AI uchun yuborilgan fayllar vaqtincha shu papkada turadi */
    public function __construct(private Database $db, private array $config, private string $jobDir, private string $botName = '')
    {
        $this->library = new Library(dirname(__DIR__) . '/kitoblar');
    }

    public static function isOwner(array $config, int $userId): bool
    {
        return in_array((string) $userId, array_map('trim', explode(',', (string) $config['admin_id'])), true);
    }

    public static function isTeacher(array $config, Database $db, int $userId): bool
    {
        return self::isOwner($config, $userId) || !empty($db->teacher($userId)['active']);
    }

    /** O'qituvchining hozirgi sinfi. Birinchi marta kirgan bo'lsa, sinf ochiladi. */
    public static function classFor(array $config, Database $db, array $user): array
    {
        $id = (int) $user['id'];
        if ($db->teacher($id) === null) {
            $db->ensureTeacher($id, Questions::text($user['first_name'] ?? '', 40) ?: "O'qituvchi");
        }
        $class = $db->currentClass($id);
        if (self::isOwner($config, $id)) {
            $db->adoptOld((int) $class['id']);
        }
        return $class;
    }

    public static function stars(int $score, int $total): int
    {
        return $score >= $total * 0.9 ? 3 : ($score >= $total * 0.6 ? 2 : 1);
    }

    /** O'quv yili boshi: 1-sentabr */
    public static function yearStart(?int $now = null): string
    {
        $now ??= time();
        return ((int) date('Y', $now) - (int) (date('n', $now) < 9)) . '-09-01';
    }

    /**
     * Bolaning o'quv yilidagi bali. Bitta to'g'ri javob 1 ball, har testdan eng yaxshi urinish olinadi:
     * bitta testni qayta-qayta yechib, ball yig'ib bo'lmaydi. Yaxshilangan qismi o'sha oyga yoziladi.
     * @param array $attempts bitta bolaniki, eskisidan yangisiga (Database::finished yoki history)
     */
    public static function points(array $attempts): array
    {
        $best = $months = [];
        foreach ($attempts as $a) {
            if ($a['finished_at'] < self::yearStart()) {
                continue;
            }
            $old  = $best[$a['test_id']] ?? null;
            $gain = (int) $a['score'] - ($old[0] ?? 0);
            if ($old === null || $gain > 0) {
                $best[$a['test_id']] = [(int) $a['score'], (int) $a['total']];
                $month = substr($a['finished_at'], 0, 7);
                $months[$month] = ($months[$month] ?? 0) + $gain;
            }
        }
        $sum   = array_sum(array_column($best, 0));
        $total = array_sum(array_column($best, 1));
        return ['points' => $sum, 'tests' => count(array_filter(array_keys($best), is_int(...))), 'percent' => $total > 0 ? (int) round(100 * $sum / $total) : null, 'months' => $months];
    }

    /** Ketma-ket necha kun test yechgan. Bugun hali yechmagan bo'lsa, kechagi kundan sanaladi. */
    public static function streak(array $attempts, ?int $now = null): int
    {
        $days = array_flip(array_map(fn($a) => substr($a['finished_at'], 0, 10), $attempts));
        $day  = new DateTimeImmutable('@' . ($now ?? time()));
        $day  = $day->setTimezone(new DateTimeZone(date_default_timezone_get()));
        if (!isset($days[$day->format('Y-m-d')])) {
            $day = $day->modify('-1 day');
        }
        for ($n = 0; isset($days[$day->format('Y-m-d')]); $n++) {
            $day = $day->modify('-1 day');
        }
        return $n;
    }

    /** Eng uzun ketma-ketlik: nishon keyin yo'qolib qolmasin */
    public static function bestStreak(array $attempts): int
    {
        $days = array_unique(array_map(fn($a) => substr($a['finished_at'], 0, 10), $attempts));
        sort($days);
        $best = $run = 0;
        foreach ($days as $i => $day) {
            $run  = $i > 0 && date('Y-m-d', strtotime("{$days[$i - 1]} +1 day")) === $day ? $run + 1 : 1;
            $best = max($best, $run);
        }
        return $best;
    }

    private static function subjectOf(array $row): string
    {
        return isset(self::SUBJECTS[$row['subject'] ?? '']) ? $row['subject'] : array_key_first(self::SUBJECTS);
    }

    private static function subjectIn(array $in): ?string
    {
        $s = $in['subject'] ?? null;
        return $s === null || (is_string($s) && isset(self::SUBJECTS[$s])) ? $s : throw new InvalidArgumentException("Bunday fan yo'q.");
    }

    private static function subjectList(): array
    {
        return array_map(fn($id, $name) => ['id' => $id, 'name' => $name], array_keys(self::SUBJECTS), self::SUBJECTS);
    }

    /** Bitta sinf reytingi: faqat ism va ball, boshqa bolaning ID raqami yoki xatolari chiqmaydi */
    private function rating(int $classId, array $in, int $me): array
    {
        $subject = self::subjectIn($in);
        $from = match ($in['period'] ?? 'all') {
            'day'   => date('Y-m-d'),
            'week'  => date('Y-m-d', strtotime('monday this week')),
            'month' => date('Y-m-01'),
            'all'   => self::yearStart(),
            default => throw new InvalidArgumentException("Noto'g'ri so'rov."),
        };
        $rows = array_map(fn($row) => array_diff_key($row, ['id' => 0]) + ['me' => $row['id'] === $me], $this->standings($classId, $from, null, $subject));
        return ['rows' => $rows] + (($in['period'] ?? '') === 'week' ? ['left' => self::daysLeft(), 'winners' => $this->lastWinners($classId, $me)] : []);
    }

    /** Shu oraliqda test yoki kunlik topshiriq yechgan bolalar, bali bo'yicha */
    private function standings(int $classId, string $from, ?string $to = null, ?string $subject = null): array
    {
        $byChild = [];
        foreach ($this->db->history(null, $classId) as $a) {
            if ($a['finished_at'] >= $from && ($to === null || $a['finished_at'] < $to) && ($subject === null || (is_int($a['test_id']) && self::subjectOf($a) === $subject))) {
                $byChild[$a['user_id']][] = $a;
            }
        }
        $rows = [];
        foreach ($this->db->children($classId) as $p) {
            $sum = self::points($byChild[$p['user_id']] ?? []);
            if (!$p['blocked'] && isset($byChild[$p['user_id']])) {
                $rows[] = ['id' => (int) $p['user_id'], 'name' => $p['name'], 'points' => $sum['points'], 'tests' => $sum['tests'], 'percent' => $sum['percent']];
            }
        }
        usort($rows, fn($a, $b) => [$b['points'], $b['percent'], $a['name']] <=> [$a['points'], $a['percent'], $b['name']]);
        foreach ($rows as $i => &$row) { // bali teng bolalar bitta o'rinda
            $row['place'] = $i > 0 && $rows[$i - 1]['points'] === $row['points'] ? $rows[$i - 1]['place'] : $i + 1;
        }
        unset($row);
        return $rows;
    }

    // ---------- Haftalik musobaqa: dushanba 00:00 dan yakshanba oxirigacha ----------

    private const CONTEST_FROM = '2026-12-21'; // birinchi musobaqa haftasi
    private const DILIGENT = 3; // «Eng tirishqoq» uchun kamida shuncha kun mashq qilish kerak

    /** Hafta tugashiga necha kun qoldi. Yakshanba kuni 0 */
    private static function daysLeft(): int
    {
        return 7 - (int) date('N');
    }

    /** O'tgan hafta g'oliblari. Yangi hafta boshlangach, birinchi so'rovda aniqlanadi va saqlanadi: keyin o'zgarmaydi */
    private function lastWinners(int $classId, int $me): array
    {
        $to   = date('Y-m-d', strtotime('monday this week'));
        $from = date('Y-m-d', strtotime("{$to} -7 day"));
        if ($from < ($this->config['contest_from'] ?? self::CONTEST_FROM)) {
            return []; // musobaqa hali boshlanmagan edi
        }
        if (!$this->db->hasWinners($classId, $from)) {
            $new  = array_map(fn($r) => [$r['id'], $r['place'], $r['points']], array_filter($this->standings($classId, $from, $to), fn($r) => $r['place'] <= 3 && $r['points'] > 0));
            $days = [];
            foreach ($this->db->history(null, $classId) as $a) {
                if ($a['finished_at'] >= $from && $a['finished_at'] < $to) {
                    $days[$a['user_id']][substr($a['finished_at'], 0, 10)] = true;
                }
            }
            foreach ($this->db->drillDays($classId, $from, $to) as $d) {
                $days[$d['user_id']][$d['day']] = true;
            }
            $open = array_column(array_filter($this->db->children($classId), fn($p) => !$p['blocked']), 'user_id');
            $days = array_intersect_key(array_map(count(...), $days), array_flip($open));
            $most = $days === [] ? 0 : max($days);
            foreach ($most >= self::DILIGENT ? array_keys($days, $most, true) : [] as $user) {
                $new[] = [$user, 0, $most];
            }
            $this->db->saveWinners($classId, $from, $new);
        }
        return array_map(fn($w) => self::winnerView($w) + ['me' => (int) $w['user_id'] === $me], $this->db->winners($classId, $from));
    }

    private static function winnerView(array $w): array
    {
        return ['name' => $w['name'], 'place' => (int) $w['place'], 'points' => (int) $w['points']];
    }

    /** Sinfning birgalikdagi haftalik maqsadi: o'tgan haftadagidan 10% ko'p, 50 ga yaxlitlangan */
    public static function teamGoal(int $last): int
    {
        return max(300, 50 * (int) ceil($last * 1.1 / 50));
    }

    /** Bolaning asosiy sahifasidagi musobaqa kartasi */
    private function contest(int $id, int $classId): array
    {
        $rows = $this->standings($classId, date('Y-m-d', strtotime('monday this week')));
        $mine = array_values(array_filter($rows, fn($r) => $r['id'] === $id))[0] ?? null;
        $up   = $mine === null ? null : (array_values(array_filter($rows, fn($r) => $r['points'] > $mine['points'])) ?: [null]);
        $up   = $up === null ? null : end($up);
        $last = array_sum(array_column($this->standings($classId, date('Y-m-d', strtotime('monday this week -7 day')), date('Y-m-d', strtotime('monday this week'))), 'points'));
        return ['class' => $classId, 'left' => self::daysLeft(), 'team' => ['points' => array_sum(array_column($rows, 'points')), 'goal' => self::teamGoal($last)], 'place' => $mine['place'] ?? null, 'points' => $mine['points'] ?? 0,
            'next' => $up['place'] ?? null, 'gap' => $up === null ? 0 : $up['points'] - $mine['points'],
            'fresh' => (int) date('N') <= 2, 'winners' => $this->lastWinners($classId, $id)];
    }

    /** O'qituvchiga: hamma haftalar */
    private function allWinners(int $classId): array
    {
        $this->lastWinners($classId, 0);
        $weeks = [];
        foreach ($this->db->winners($classId) as $w) {
            $weeks[$w['week']][] = self::winnerView($w);
        }
        return ['weeks' => array_map(fn($week, $rows) => ['from' => $week, 'to' => date('Y-m-d', strtotime("{$week} +6 day")), 'winners' => $rows], array_keys($weeks), $weeks)];
    }

    /**
     * Testni qayta yechayotgan bolaga yangi savollar: misollarning sonlari almashadi, qolgan savollar shu bo'limning
     * boshqa testlaridan olinadi, avval ko'rmaganlari. O'qituvchi o'zi tuzgan testda faqat tartib almashadi.
     */
    private function renew(int $id, array $test): array
    {
        $pool = [$test];
        if ($test['source'] !== null) {
            $index = $this->library->index();
            $kind  = fn($t) => [dirname($t['source'] ?? ''), self::subjectOf($t), $index[$t['source'] ?? '']['part'] ?? null];
            $pool  = array_filter($this->db->tests((int) $test['class_id']), fn($t) => $t['published'] && $kind($t) === $kind($test) && $t['questions'] !== [] && Questions::unanswered($t['questions']) === 0) ?: [$test];
        }
        $seen  = $this->db->seen($id, array_column($pool, 'id'));
        $other = [];
        foreach (array_merge(...array_column($pool, 'questions')) as $q) {
            if (Misol::parts($q) === null) {
                $other[Database::questionKey($q)] = $q;
            }
        }
        $keys = array_keys($other);
        shuffle($keys);
        usort($keys, fn($a, $b) => ($seen[$a] ?? 0) <=> ($seen[$b] ?? 0)); // ko'rmaganlari oldinda, keyin eng eskisi
        $misol = new Misol();
        $out   = [];
        $add   = function (?array $q) use (&$out) { if ($q !== null) { $out[Database::questionKey($q)] ??= $q; } };
        foreach ($test['questions'] as $q) {
            if (Misol::parts($q) !== null) {
                $add($misol->like($test['questions'], $q, $seen + $out) ?? $misol->like($test['questions'], $q, $out));
            } elseif ($keys !== []) {
                $add($other[array_shift($keys)]);
            }
        }
        foreach ([...array_map(fn($k) => $other[$k], $keys), ...$test['questions']] as $q) { // yetmasa to'ldiramiz
            if (count($out) < count($test['questions'])) {
                $add($q);
            }
        }
        $out = array_values($out);
        shuffle($out);
        return $out;
    }

    public function handle(array $user, array $in): array
    {
        $id     = (int) $user['id'];
        $action = is_string($in['action'] ?? null) ? $in['action'] : '';
        try {
            $result = self::isTeacher($this->config, $this->db, $id)
                ? $this->teacher($user, $action, $in)
                : $this->child($user, $action, $in);
            return ['ok' => true] + ($result ?? throw new InvalidArgumentException("Noma'lum so'rov."));
        } catch (InvalidArgumentException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    private static function int(array $in, string $key): int
    {
        return is_int($in[$key] ?? null) ? $in[$key] : throw new InvalidArgumentException("Noto'g'ri so'rov.");
    }

    // ---------- Bola ----------

    private function child(array $user, string $action, array $in): ?array
    {
        $id = (int) $user['id'];
        if ($action === 'join') {
            $code = Questions::text($in['code'] ?? '', 20);
            $this->db->join($id, $code) ?? throw new InvalidArgumentException("Bunday kod yo'q. O'qituvchingizdan qayta so'rang.");
        }
        $classes = $this->db->memberships($id);
        $open    = array_column(array_filter($classes, fn($m) => !$m['blocked']), 'class_id');
        if ($open === []) {
            if ($classes !== []) {
                throw new InvalidArgumentException("Siz bu sinf ro'yxatida yo'qsiz. O'qituvchingizga ayting.");
            }
            return $action === 'load' ? ['role' => 'guest'] : null;
        }
        switch ($action) {
            case 'load':
            case 'join':
                return $this->childHome($id);
            case 'name':
                return $this->saveName($user, $in);
            case 'start':
                $test = $this->db->test(self::int($in, 'test'));
                if ($test === null || !in_array($test['class_id'], $open, true) || $this->db->player($id) === null) {
                    throw new InvalidArgumentException('Bu test topilmadi.');
                }
                return $test['published'] ? $this->start($id, $test, fn() => $this->renew($id, $test)) : throw new InvalidArgumentException('Bu test hozir yopiq.');
            case 'answer':
                return $this->answer($id, $in);
            case 'drill':
                if ($this->db->player($id) === null) {
                    throw new InvalidArgumentException('Avval ismingni yoz.');
                }
                return $this->drill($id, (int) $open[0], $in);
            case 'drill_answer':
                return $this->answer($id, $in, true);
            case 'speed_end':
                $score = $this->db->finishSpeed(self::int($in, 'attempt'), $id, is_array($in['picks'] ?? null) ? $in['picks'] : [null], self::SPEED + 45)
                    ?? throw new InvalidArgumentException("Vaqt o'tib ketdi. Yangi o'yin boshla.");
                return ['score' => $score] + $this->speed((int) $open[0], $this->db->drills($id));
            case 'offer_accept':
                if ($this->db->player($id) === null || !$this->db->acceptOffer(self::int($in, 'class'), $id)) {
                    throw new InvalidArgumentException('Bu taklif topilmadi.');
                }
                return $this->childHome($id);
            case 'week':
                return $this->weeks($id);
            case 'stats':
                return $this->ownStats($id);
            case 'rating':
                $class = self::int($in, 'class');
                return in_array($class, $open, true) ? $this->rating($class, $in, $id) : throw new InvalidArgumentException('Bu sinf topilmadi.');
        }
        return null;
    }

    /** Testlarga bo'limini qo'shadi va bo'limlar tartibida joylaydi (matematika va ona tilida raqami bo'yicha) */
    private function arrange(array $tests): array
    {
        $index = $this->library->index();
        $keys  = [];
        foreach ($tests as $i => &$t) {
            $info      = $index[$t['source'] ?? ''] ?? null;
            $subject   = self::subjectOf($t);
            $t['part'] = $info['part'] ?? null;
            $keys[]    = [(int) $t['class_id'], $info === null ? 0 : 1, $info === null ? '' : $subject, in_array($subject, ['matematika', 'ona-tili-va-oqish', 'ingliz-tili'], true) ? $info['no'] ?? 0 : 0, $i];
        }
        unset($t);
        array_multisort($keys, $tests);
        return $tests;
    }

    private function childHome(int $id): array
    {
        $player = $this->db->player($id);
        if ($player === null) {
            return ['role' => 'child', 'name' => null, 'tests' => []];
        }
        $best = [];
        $done = $this->db->history($id);
        foreach ($done as $a) {
            $best[$a['test_id']] = max($best[$a['test_id']] ?? 0, self::stars((int) $a['score'], (int) $a['total']));
        }
        $sum     = self::points($done);
        $classes  = array_values(array_filter($this->db->memberships($id), fn($m) => !$m['blocked']));
        $contests = array_map(fn($m) => $this->contest($id, (int) $m['class_id']), $classes);
        return ['role' => 'child', 'name' => $player['name'], 'points' => $sum['points'], 'username' => $player['username'],
            'solved' => $sum['tests'], 'percent' => $sum['percent'], 'streak' => self::streak($active = [...$done, ...array_filter($drills = $this->db->drills($id), fn($d) => $d['finished_at'] !== null)]), 'best_streak' => self::bestStreak($active),
            'subjects' => self::subjectList(),
            'classes' => array_map(fn($m) => ['id' => (int) $m['class_id'], 'name' => $this->db->classById((int) $m['class_id'])['name']], $classes), 'tests' => array_map(fn($t) => [
            'id' => (int) $t['id'], 'title' => $t['title'], 'count' => count($t['questions']), 'stars' => $best[$t['id']] ?? 0, 'class' => $t['class'], 'cid' => (int) $t['class_id'], 'subject' => self::subjectOf($t), 'part' => $t['part'],
        ], $this->arrange($this->db->openTests($id))),
            'contest' => $contests[0], 'contests' => $contests, 'speed' => $this->speed((int) $classes[0]['class_id'], $drills),
            'offers' => array_map(fn($o) => ['class' => (int) $o['id'], 'name' => $o['name'], 'tests' => (int) $o['tests']], $this->db->offersFor($id)), 'medals' => array_values(array_replace([0, 0, 0, 0], $this->db->medals($id))),
        ] + $this->drillHome($id, $drills);
    }

    // ---------- Mashqlar: kunlik topshiriq, misollar, xatolar ----------

    /** Mavzuning hozirgi darajasi: birinchi marta o'rta, keyin oxirgi natijaga qarab */
    private static function levelOf(array $drills, string $topic): int
    {
        $level = 2;
        foreach ($drills as $d) {
            if ($d['kind'] === 'misol' && $d['topic'] === $topic && $d['finished_at'] !== null) {
                $level = Misol::nextLevel((int) $d['level'], (int) $d['score'], (int) $d['total']);
            }
        }
        return $level;
    }

    private function drillHome(int $id, array $drills): array
    {
        $today = null;
        $sums  = $fixed = $daily = $heard = 0;
        foreach ($drills as $d) {
            match ($d['kind']) {
                'misol'  => $sums += $d['score'],
                'xato'   => $fixed += $d['score'],
                'kunlik' => $daily += (int) ($d['finished_at'] !== null),
                'tingla' => $heard += $d['score'],
                default  => null,
            };
            if ($d['kind'] === 'kunlik' && $d['day'] === date('Y-m-d')) {
                $today = $d;
            }
        }
        return [
            'daily'  => ['total' => (int) ($today['total'] ?? self::DAILY), 'answered' => (int) ($today['answered'] ?? 0), 'score' => (int) ($today['score'] ?? 0), 'done' => ($today['finished_at'] ?? null) !== null, 'count' => $daily],
            'wrong'  => count($this->db->wrong($id)),
            'sums'   => $sums,
            'fixed'  => $fixed,
            'heard'  => $heard,
            'topics' => array_map(fn($k, $t) => ['id' => $k, 'name' => $t[0], 'sign' => $t[1], 'level' => $l = self::levelOf($drills, $k), 'level_name' => Misol::LEVELS[$l]], array_keys(Misol::TOPICS), Misol::TOPICS),
        ];
    }

    private const DAILY = 10;
    private const SPEED = 60; // tezlik o'yini necha soniya

    /** «Eshitib top» o'yini: ovozi bor so'zlar va rasmlari */
    private const PICTURES = [
        'cat' => '🐱', 'dog' => '🐶', 'bird' => '🐦', 'fish' => '🐟', 'cow' => '🐄', 'horse' => '🐴', 'duck' => '🦆', 'rabbit' => '🐰', 'lion' => '🦁', 'monkey' => '🐵',
        'elephant' => '🐘', 'giraffe' => '🦒', 'zebra' => '🦓', 'snake' => '🐍', 'spider' => '🕷️', 'crocodile' => '🐊', 'apple' => '🍎', 'banana' => '🍌', 'milk' => '🥛', 'bread' => '🍞',
        'egg' => '🥚', 'cake' => '🎂', 'carrot' => '🥕', 'tomato' => '🍅', 'cheese' => '🧀', 'ball' => '⚽', 'car' => '🚗', 'bike' => '🚲', 'train' => '🚂', 'plane' => '✈️',
        'robot' => '🤖', 'balloon' => '🎈', 'book' => '📖', 'pencil' => '✏️', 'chair' => '🪑', 'door' => '🚪', 'house' => '🏠', 'eye' => '👁️', 'ear' => '👂', 'nose' => '👃',
        'mouth' => '👄', 'hand' => '✋', 'foot' => '🦶', 'bag' => '🎒', 'camera' => '📷', 'teddy bear' => '🧸', 'ice cream' => '🍦',
    ];

    /** Tezlik o'yinidagi rekordlar */
    private function speed(int $classId, array $drills): array
    {
        $mine = array_column(array_filter($drills, fn($d) => $d['kind'] === 'tez' && $d['finished_at'] !== null), 'score');
        return ['best' => $mine === [] ? 0 : (int) max($mine), 'class' => $this->db->speedRecord($classId)];
    }

    /** Tezlik o'yiniga misollar: hammaga bir xil qiyinlik, birinchi 10 tasi oson. Yetib bo'lmaydigan qilib ko'p olinadi */
    private static function speedSums(): array
    {
        $misol = new Misol();
        return [...$misol->set('aralash', 1, 10), ...$misol->set('aralash', 2, 70)];
    }

    /** 10 ta so'z: ovozi eshitiladi, to'rtta rasmdan mosi tanlanadi */
    private static function pictures(): array
    {
        $words = array_filter(self::PICTURES, fn($w) => self::sound((string) $w) !== null, ARRAY_FILTER_USE_KEY);
        $out   = [];
        foreach ($words === [] ? [] : (array) array_rand($words, min(10, count($words))) as $word) {
            $other = array_diff_key($words, [$word => 1]);
            $keys  = (array) array_rand($other, min(3, count($other)));
            $out[] = ['q' => 'Eshit va rasmini top', 'o' => [$words[$word], ...array_map(fn($k) => $other[$k], $keys)], 'c' => 0, 'f' => 'ingliz-tili', 'v' => $word];
        }
        shuffle($out);
        return $out;
    }

    private function drill(int $id, int $classId, array $in): array
    {
        $kind  = $in['kind'] ?? null;
        $topic = $kind === 'misol' ? ($in['topic'] ?? null) : '';
        if (!in_array($kind, ['kunlik', 'misol', 'xato', 'tez', 'tingla'], true) || !is_string($topic) || ($kind === 'misol' && !isset(Misol::TOPICS[$topic]))) {
            throw new InvalidArgumentException("Noto'g'ri so'rov.");
        }
        $level = $kind === 'misol' ? self::levelOf($this->db->drills($id), $topic) : 0;
        $day   = date('Y-m-d');
        $a     = $this->db->startDrill($id, $classId, $kind, $topic, $level, $day, fn() => match ($kind) {
            'kunlik' => $this->daily($classId, $day),
            'misol'  => (new Misol)->set($topic, $level, 10, $this->db->recentSums($id, $topic)),
            'xato'   => array_slice($this->db->wrong($id), 0, 10),
            'tez'    => self::speedSums(),
            'tingla' => self::pictures(),
        }) ?? throw new InvalidArgumentException($kind === 'xato' ? "Xato qilgan savoling yo'q. Barakalla!" : "Bu o'yin hozir ishlamayapti.");
        if ($a['finished_at'] !== null) {
            throw new InvalidArgumentException('Bugungi topshiriq bajarilgan. Yangisi ertaga ochiladi.');
        }
        return [
            'attempt'   => (int) $a['id'],
            'title'     => ['kunlik' => 'Kunlik topshiriq', 'xato' => 'Xatolarim', 'tez' => "Tezlik o'yini", 'tingla' => 'Eshitib top'][$kind] ?? Misol::TOPICS[$topic][0],
            'level'     => $level,
            'seconds'   => self::SPEED,
            'questions' => array_map(fn($q) => ['q' => $q['q'], 'o' => $q['o']] + match (true) {
                isset($q['v']) => ['s' => self::sound($q['v']), 'pics' => true],
                ($q['f'] ?? '') === 'ingliz-tili' => self::sounds($q),
                default => [],
            }, $a['questions']),
            'answered'  => count($a['answers']),
            'score'     => (int) $a['score'],
        ];
    }

    /**
     * Kunlik topshiriq: sinfda hammaga bir xil. 3 ta yangi misol va sinfning ochiq testlaridan fanlar bo'yicha navbat bilan.
     * 1-sinfda 2-sinf papkasi (ko'paytirish va bo'lish) kirmaydi: hali o'tilmagan.
     */
    private function daily(int $classId, string $day): array
    {
        $rnd   = new Random\Randomizer(new Random\Engine\Mt19937(crc32("{$classId}|{$day}")));
        $misol = new Misol($rnd);
        $out   = [];
        $add   = function (array $q) use (&$out) { $out[$q['q']] ??= $q; };
        foreach (['qoshish', 'ayirish', 'yashirin'] as $topic) {
            $add($misol->one($topic, 2));
        }
        $pool  = [];
        $tests = $this->db->tests($classId);
        $first = array_filter($tests, fn($t) => str_starts_with($t['source'] ?? '', '1-sinf/')) !== [];
        foreach ($tests as $t) {
            if ($t['published'] && $t['questions'] !== [] && !($first && str_starts_with($t['source'] ?? '', '2-sinf/')) && Questions::unanswered($t['questions']) === 0) {
                $pool[self::subjectOf($t)][] = $t['questions'];
            }
        }
        $subjects = $rnd->shuffleArray(array_keys($pool));
        for ($i = 0; $subjects !== [] && count($out) < self::DAILY && $i < 60; $i++) {
            $subject = $subjects[$i % count($subjects)];
            $list    = $pool[$subject][$rnd->getInt(0, count($pool[$subject]) - 1)];
            $add($list[$rnd->getInt(0, count($list) - 1)] + ['f' => $subject]);
        }
        while (count($out) < self::DAILY) {
            $add($misol->one('aralash', 2));
        }
        return $rnd->shuffleArray(array_values($out));
    }

    /** Shu hafta va o'tgan hafta, dushanbadan */
    private function weeks(int $id): array
    {
        $done   = $this->db->history($id);
        $drills = $this->db->drills($id);
        return ['weeks' => array_map(fn($ago) => Report::week($done, $drills, date('Y-m-d', strtotime("monday this week -{$ago} week"))), [0, 1])];
    }

    /** Bolaning o'z statistikasi */
    private function ownStats(int $id): array
    {
        $done = $this->db->history($id);
        $by   = $week = [];
        foreach ($done as $a) {
            if (is_int($a['test_id'])) { // kunlik topshiriqda fanlar aralash
                $by[self::subjectOf($a)][] = $a;
            }
        }
        for ($i = 6; $i >= 0; $i--) {
            $week[date('Y-m-d', strtotime("-{$i} day"))] = 0;
        }
        foreach ($done as $a) {
            $day = substr($a['finished_at'], 0, 10);
            if (isset($week[$day])) {
                $week[$day]++;
            }
        }
        return [
            'year'     => self::points($done),
            'subjects' => array_map(fn($s, $list) => ['id' => $s] + array_diff_key(self::points($list), ['months' => 0]), array_keys($by), $by),
            'week'     => array_map(fn($d, $n) => ['day' => $d, 'tests' => $n], array_keys($week), $week),
            'attempts' => array_map(fn($a) => ['title' => $a['title'], 'score' => (int) $a['score'], 'total' => (int) $a['total'], 'at' => $a['finished_at']],
                array_slice(array_reverse($done), 0, 30)),
        ];
    }

    private function saveName(array $user, array $in): array
    {
        $name = Questions::text($in['name'] ?? '', 40);
        if (!preg_match('/\p{L}.*\p{L}/u', $name)) {
            throw new InvalidArgumentException('Ism va familiyani yozing.');
        }
        $this->db->savePlayer((int) $user['id'], $name, is_string($user['username'] ?? null) ? $user['username'] : null);
        return $this->childHome((int) $user['id']);
    }

    private function start(int $id, array $test, ?callable $renew = null): array
    {
        if ($test['questions'] === [] || Questions::unanswered($test['questions']) > 0) {
            throw new InvalidArgumentException("Avval hamma savolning to'g'ri javobini belgilang.");
        }
        $a = $this->db->startAttempt($id, $test, $renew);
        $english = self::subjectOf($test) === 'ingliz-tili';
        return [
            'attempt'   => (int) $a['id'],
            'title'     => $test['title'],
            'questions' => array_map(fn($q) => ['q' => $q['q'], 'o' => $q['o']] + ($english ? self::sounds($q) : []), $a['questions']), // to'g'ri javobsiz
            'answered'  => count($a['answers']),
            'score'     => (int) $a['score'],
        ];
    }

    /** Matnning ovoz fayli nomi (page/ovoz/NOM.mp3), ovozi bo'lmasa null. Nom qoidasi make-voices.ps1 dagi bilan bir xil */
    public static function sound(string $text): ?string
    {
        $name = trim(preg_replace('/[^a-z0-9]+/', '-', str_replace("'", '', strtolower($text))), '-');
        return $name !== '' && is_file(dirname(__DIR__) . "/page/ovoz/{$name}.mp3") ? $name : null;
    }

    /** Savoldagi («» ichidagi yoki butun) inglizcha matn va variantlarning ovozi */
    private static function sounds(array $q): array
    {
        preg_match_all('/«([^»]+)»/u', $q['q'], $m);
        $ask = array_values(array_filter(array_map(self::sound(...), [...$m[1], $q['q']])));
        return ['s' => $ask[0] ?? null, 'os' => array_map(self::sound(...), $q['o'])];
    }

    private function answer(int $id, array $in, bool $drill = false): array
    {
        $n = self::int($in, 'n');
        $a = $this->db->answer(self::int($in, 'attempt'), $id, $n, self::int($in, 'option'), $drill)
            ?? throw new InvalidArgumentException('Testni qaytadan oching.');
        $done = $a['finished_at'] !== null;
        return [
            'picked'  => $a['answers'][$n],
            'correct' => $a['questions'][$n]['c'],
            'score'   => (int) $a['score'],
            'done'    => $done,
            'stars'   => $done ? self::stars((int) $a['score'], (int) $a['total']) : null,
        ] + (isset($a['questions'][$n]['v']) ? ['word' => $a['questions'][$n]['v']] : []) + ($done && ($a['kind'] ?? '') === 'misol' ? ['level' => $l = Misol::nextLevel((int) $a['level'], (int) $a['score'], (int) $a['total']), 'level_name' => Misol::LEVELS[$l]] : []);
    }

    // ---------- O'qituvchi ----------

    /** O'z sinfi yoki to'liq boshqarish ruxsati berilgan sinf */
    private function manages(int $id, array $class): bool
    {
        return (int) $class['teacher_id'] === $id || !empty(array_column($this->db->viewedClasses($id), 'edit', 'id')[$class['id']]);
    }

    private function ownClass(int $id, array $in): array
    {
        $class = $this->db->classById(self::int($in, 'class'));
        return $class !== null && $this->manages($id, $class) ? $class : throw new InvalidArgumentException('Bu sinf topilmadi.');
    }

    private function ownTest(int $id, array $in): array
    {
        $test  = $this->db->test(self::int($in, 'test'));
        $class = $test === null ? null : $this->db->classById((int) $test['class_id']);
        return $class !== null && $this->manages($id, $class) ? $test : throw new InvalidArgumentException('Bu test topilmadi.');
    }

    private function sees(int $id, array $class): bool
    {
        return (int) $class['teacher_id'] === $id || in_array($class['id'], array_column($this->db->viewedClasses($id), 'id'), true);
    }

    private function seeClass(int $id, array $in): array
    {
        $class = $this->db->classById(self::int($in, 'class'));
        return $class !== null && $this->sees($id, $class) ? $class : throw new InvalidArgumentException('Bu sinf topilmadi.');
    }

    private function seeTest(int $id, array $in): array
    {
        $test  = $this->db->test(self::int($in, 'test'));
        $class = $test === null ? null : $this->db->classById((int) $test['class_id']);
        return $class !== null && $this->sees($id, $class) ? $test : throw new InvalidArgumentException('Bu test topilmadi.');
    }

    /** Sahifada oxirgi ochgan sinfi: o'ziniki yoki ko'radigani */
    private function lastClass(int $id, array $own): array
    {
        $last = $this->db->teacher($id)['current_class'];
        return array_column($this->db->viewedClasses($id), null, 'id')[$last] ?? $own;
    }

    private function teacher(array $user, string $action, array $in): ?array
    {
        $id      = (int) $user['id'];
        $current = self::classFor($this->config, $this->db, $user);
        switch ($action) {
            case 'load':
                return $this->teacherHome($id, $this->lastClass($id, $current));
            case 'join': // o'qituvchi o'z havolasini bosib ko'rsa, bola bo'lib qo'shilmaydi
                return $this->teacherHome($id, $this->lastClass($id, $current));
            case 'class':
                $class = $this->seeClass($id, $in);
                $this->db->chooseClass($id, (int) $class['id']);
                return $this->teacherHome($id, $class);
            case 'class_add':
                if (count($this->db->classes($id)) >= 20) {
                    throw new InvalidArgumentException("Ko'pi bilan 20 ta sinf ochsa bo'ladi.");
                }
                $class = $this->db->addClass($id, $this->className($in));
                $this->db->chooseClass($id, $class);
                return $this->teacherHome($id, $this->db->classById($class));
            case 'class_rename':
                $class = $this->ownClass($id, $in);
                $this->db->renameClass((int) $class['id'], $this->className($in));
                return $this->teacherHome($id, $this->db->classById((int) $class['id']));
            case 'invite':
                return self::isOwner($this->config, $id) ? ['invite' => $this->db->addInvite()] : null;
            case 'teacher_active':
                $who = self::int($in, 'teacher');
                if (!self::isOwner($this->config, $id) || self::isOwner($this->config, $who)) {
                    return null;
                }
                $this->db->activateTeacher($who, ($in['on'] ?? null) === true);
                return $this->teacherHome($id, $current);
            case 'start':
                return $this->start($id, $this->seeTest($id, $in));
            case 'answer':
                return $this->answer($id, $in);
            case 'test':
                return ['test' => $this->testView($this->seeTest($id, $in))];
            case 'save':
                return $this->saveTest($this->ownTest($id, $in), $in);
            case 'publish':
                return $this->publish($this->ownTest($id, $in), $in);
            case 'delete':
                $this->db->deleteTest((int) $this->ownTest($id, $in)['id']);
                return $this->teacherHome($id, $current);
            case 'announce':
                $test = $this->ownTest($id, $in);
                if (!$test['published']) {
                    throw new InvalidArgumentException('Avval testni bolalarga oching.');
                }
                $this->db->addJob($id, 'announce', ['test' => (int) $test['id']]);
                return [];
            case 'results':
                return $this->results($this->seeTest($id, $in));
            case 'rating':
                return $this->rating((int) $this->seeClass($id, $in)['id'], $in, 0);
            case 'offers':
                return $this->offerList(...$this->offerClasses($id, $in));
            case 'offer':
                [$from, $to] = $this->offerClasses($id, $in);
                return $this->offer($id, $from, $to, self::int($in, 'child'), ($in['on'] ?? null) === true);
            case 'winners':
                return $this->allWinners((int) $this->seeClass($id, $in)['id']);
            case 'child':
                return $this->childResults($this->seeClass($id, $in), self::int($in, 'child'));
            case 'mistakes':
                return $this->mistakes($id, self::int($in, 'attempt'));
            case 'block':
                $class = $this->ownClass($id, $in);
                $this->db->blockChild((int) $class['id'], self::int($in, 'child'), ($in['on'] ?? null) === true);
                return $this->teacherHome($id, $class);
            case 'import':
                $class = $this->ownClass($id, $in);
                $file  = $this->file($in) ?? throw new InvalidArgumentException('Faylni tanlang.');
                $found = FileImport::read($file[0], $file[1]);
                $test  = $this->db->addTest((int) $class['id'], $found['title'], $found['questions'], self::subjectIn($in));
                return ['test' => $this->testView($this->db->test($test)), 'skipped' => $found['skipped']];
            case 'library':
                $have = array_column($this->db->tests((int) $this->ownClass($id, $in)['id']), 'source');
                $list = [];
                foreach ($this->library->all() as $key => $t) {
                    $list[] = ['key' => $key, 'title' => $t['title'], 'subject' => self::subjectOf($t), 'group' => $t['group'], 'count' => count($t['questions']), 'added' => in_array($key, $have, true)];
                }
                return ['library' => $list];
            case 'library_add':
                $class = $this->ownClass($id, $in);
                $keys  = is_array($in['keys'] ?? null) ? array_filter($in['keys'], 'is_string') : [];
                $tests = array_intersect_key($this->library->all(), array_flip($keys));
                if ($tests === []) {
                    throw new InvalidArgumentException('Testni tanlang.');
                }
                $this->db->addReady((int) $class['id'], $tests);
                return $this->teacherHome($id, $class);
            case 'ai':
                return $this->askAi($id, $this->ownClass($id, $in), $in);
            case 'job':
                $job = $this->db->job(self::int($in, 'job'));
                if ($job === null || (int) $job['user_id'] !== $id) {
                    return null;
                }
                return ['status' => $job['status'], 'test' => $job['test_id'] === null ? null : (int) $job['test_id'], 'message' => $job['error']];
        }
        return null;
    }

    // ---------- Kuchli bolalarni boshqa sinfga taklif qilish (masalan, 2-sinf testlariga) ----------

    private const ADVISED = 5;

    /** Ikkala sinfni ham boshqarishi kerak */
    private function offerClasses(int $id, array $in): array
    {
        $from = (int) $this->ownClass($id, $in)['id'];
        $to   = (int) $this->ownClass($id, ['class' => self::int($in, 'to')])['id'];
        return $from !== $to ? [$from, $to] : throw new InvalidArgumentException('Boshqa sinfni tanlang.');
    }

    /** Sinf bolalari, eng ko'p ball yig'gani oldinda. Birinchi 5 tasi (kamida 70% to'g'ri) tavsiya qilinadi */
    private function offerList(int $from, int $to): array
    {
        $in      = array_column($this->db->children($to), 'blocked', 'user_id');
        $offered = $this->db->offered($to);
        $left    = self::ADVISED;
        $rows    = [];
        foreach ($this->standings($from, self::yearStart()) as $r) {
            $rows[] = ['id' => $r['id'], 'name' => $r['name'], 'points' => $r['points'], 'percent' => $r['percent'],
                'state' => isset($in[$r['id']]) ? 'in' : (in_array($r['id'], $offered, true) ? 'offered' : ''),
                'advised' => $r['percent'] >= 70 && $left-- > 0];
        }
        return ['rows' => $rows];
    }

    private function offer(int $id, int $from, int $to, int $child, bool $on): array
    {
        if (!in_array($child, array_column(array_filter($this->db->children($from), fn($p) => !$p['blocked']), 'user_id'), true)) {
            throw new InvalidArgumentException('Bola topilmadi.');
        }
        if (!$on) {
            $this->db->withdrawOffer($to, $child);
        } elseif ($this->db->offer($to, $child)) {
            $this->db->addJob($id, 'offer', ['class' => $to, 'child' => $child]); // bolaga xabar, worker.php yuboradi
        }
        return $this->offerList($from, $to);
    }

    private function className(array $in): string
    {
        return Questions::text($in['name'] ?? '', 40) ?: throw new InvalidArgumentException('Sinf nomini yozing.');
    }

    private function teacherHome(int $id, array $class): array
    {
        $view     = !$this->manages($id, $class);
        $children = $this->db->children((int) $class['id']);
        $active   = array_column(array_filter($children, fn($p) => !$p['blocked']), 'user_id');
        $byTest   = $byChild = [];
        foreach ($this->db->history(null, (int) $class['id']) as $a) {
            if (in_array($a['user_id'], $active, true)) {
                $byTest[$a['test_id']][$a['user_id']] = true;
            }
            $byChild[$a['user_id']][] = $a;
        }
        $home = [
            'role'  => 'teacher',
            'ai'    => ($this->config['ai_key'] ?? '') !== '',
            'bot'   => $this->botName,
            'subjects' => self::subjectList(),
            'class' => ['id' => (int) $class['id'], 'name' => $class['name'], 'code' => $view ? null : $class['code'], 'view' => $view],
            'classes' => array_map(fn($c) => ['id' => (int) $c['id'], 'name' => $c['name'], 'view' => !$this->manages($id, $c)], [...$this->db->classes($id), ...$this->db->viewedClasses($id)]),
            'tests' => array_map(fn($t) => [
                'id' => (int) $t['id'], 'title' => $t['title'], 'count' => count($t['questions']),
                'published' => (bool) $t['published'], 'subject' => self::subjectOf($t), 'part' => $t['part'], 'solved' => count($byTest[$t['id']] ?? []),
            ], $this->arrange($this->db->tests((int) $class['id']))),
            'children' => array_map(fn($p) => [
                'id' => (int) $p['user_id'], 'name' => $p['name'], 'username' => $p['username'],
                'blocked' => (bool) $p['blocked'],
            ] + array_diff_key(self::points($byChild[$p['user_id']] ?? []), ['months' => 0]), $children),
        ];
        if (self::isOwner($this->config, $id)) {
            $home['teachers'] = array_map(fn($t) => [
                'id' => (int) $t['user_id'], 'name' => $t['name'], 'active' => (bool) $t['active'],
                'owner' => self::isOwner($this->config, (int) $t['user_id']), 'classes' => (int) $t['classes'], 'children' => (int) $t['children'],
            ], $this->db->teachers());
        }
        return $home;
    }

    private function testView(array $t): array
    {
        return ['id' => (int) $t['id'], 'class' => (int) $t['class_id'], 'title' => $t['title'], 'questions' => $t['questions'], 'published' => (bool) $t['published'], 'subject' => self::subjectOf($t)];
    }

    private function saveTest(array $test, array $in): array
    {
        $subject   = self::subjectIn($in);
        $title     = Questions::text($in['title'] ?? '', 80);
        $questions = Questions::clean($in['questions'] ?? null);
        if ($title === '') {
            throw new InvalidArgumentException('Test nomini yozing.');
        }
        if ($test['published'] && ($questions === [] || Questions::unanswered($questions) > 0)) {
            throw new InvalidArgumentException("Test bolalarga ochiq: hamma savolning to'g'ri javobi belgilangan bo'lsin.");
        }
        if ($title !== $test['title'] || $questions !== $test['questions']) {
            $this->db->saveTest((int) $test['id'], $title, $questions);
        }
        if ($subject !== null && $subject !== self::subjectOf($test)) {
            $this->db->setSubject((int) $test['id'], $subject); // savollar o'zgarmadi: version oshmaydi
        }
        return ['test' => $this->testView($this->db->test((int) $test['id']))];
    }

    private function publish(array $test, array $in): array
    {
        $on = ($in['on'] ?? null) === true;
        if ($on && $test['questions'] === []) {
            throw new InvalidArgumentException("Testda savol yo'q.");
        }
        $left = Questions::unanswered($test['questions']);
        if ($on && $left > 0) {
            throw new InvalidArgumentException("{$left} ta savolning to'g'ri javobi belgilanmagan.");
        }
        $this->db->publish((int) $test['id'], $on);
        return ['test' => $this->testView($this->db->test((int) $test['id']))];
    }

    /** Hamma bolalar: yechganlar ham, hali yechmaganlar ham */
    private function results(array $test): array
    {
        $byChild = [];
        foreach ($this->db->finished(null, (int) $test['id']) as $a) {
            $byChild[$a['user_id']][] = $a;
        }
        $rows = [];
        foreach ($this->db->children((int) $test['class_id']) as $p) {
            if (!$p['blocked']) {
                $rows[] = ['id' => (int) $p['user_id'], 'name' => $p['name']] + self::summary($byChild[$p['user_id']] ?? []);
            }
        }
        return ['title' => $test['title'], 'rows' => $rows];
    }

    /** Birinchi va eng yaxshi natija foizda: test o'zgargan bo'lsa ham solishtirsa bo'ladi */
    private static function summary(array $attempts): array
    {
        $percents = array_map(fn($a) => (int) round(100 * $a['score'] / $a['total']), $attempts);
        return ['tries' => count($attempts), 'first' => $percents[0] ?? null, 'best' => $percents === [] ? null : max($percents)];
    }

    private function childResults(array $class, int $userId): array
    {
        $p = array_column($this->db->children((int) $class['id']), null, 'user_id')[$userId] ?? throw new InvalidArgumentException('Bola topilmadi.');
        $done = $this->db->finished($userId, null, (int) $class['id']);
        return [
            'year'  => self::points($this->db->history($userId, (int) $class['id'])),
            'child' => ['id' => $userId, 'name' => $p['name'], 'username' => $p['username'], 'blocked' => (bool) $p['blocked']],
            'attempts' => array_map(fn($a) => [
                'id' => (int) $a['id'], 'title' => $a['title'], 'score' => (int) $a['score'], 'total' => (int) $a['total'], 'at' => $a['finished_at'],
            ], array_reverse($done)),
        ];
    }

    private function mistakes(int $id, int $attemptId): array
    {
        $a = $this->db->attempt($attemptId) ?? throw new InvalidArgumentException('Natija topilmadi.');
        $this->seeTest($id, ['test' => (int) $a['test_id']]); // begona sinfning natijasi ko'rinmaydi
        $wrong = [];
        foreach ($a['questions'] as $n => $q) {
            if ($a['answers'][$n] !== $q['c']) {
                $wrong[] = ['q' => $q['q'], 'picked' => $q['o'][$a['answers'][$n]], 'correct' => $q['o'][$q['c']]];
            }
        }
        return ['wrong' => $wrong];
    }

    /** @return array{0: string, 1: string}|null nomi va ichi */
    private function file(array $in): ?array
    {
        if (!isset($in['file'])) {
            return null;
        }
        $name = $in['file']['name'] ?? null;
        $data = is_string($in['file']['data'] ?? null) ? base64_decode($in['file']['data'], true) : false;
        if (!is_string($name) || $data === false || $data === '') {
            throw new InvalidArgumentException("Fayl o'qilmadi.");
        }
        if (strlen($data) > FileImport::MAX_BYTES) {
            throw new InvalidArgumentException('Fayl juda katta. 5 MB dan oshmasin.');
        }
        return [mb_substr($name, 0, 200), $data];
    }

    private function askAi(int $id, array $class, array $in): array
    {
        if (($this->config['ai_key'] ?? '') === '') {
            throw new InvalidArgumentException('AI kaliti config.php da yozilmagan.');
        }
        $topic = is_string($in['topic'] ?? null) ? trim($in['topic']) : '';
        if (mb_strlen($topic) > 20000) {
            throw new InvalidArgumentException('Matn juda uzun. Uni fayl qilib yuboring.');
        }
        $file  = $this->file($in);
        if ($topic === '' && $file === null) {
            throw new InvalidArgumentException('Mavzuni yozing yoki fayl tanlang.');
        }
        $ext = $file === null ? '' : strtolower(pathinfo($file[0], PATHINFO_EXTENSION));
        if ($file !== null && $ext !== 'pdf' && !isset(AiMaker::IMAGES[$ext])) {
            FileImport::text($file[0], $file[1]); // ochilmasa, xatoni darhol aytamiz
        }
        $grade = self::int($in, 'grade');
        $count = self::int($in, 'count');
        $lang  = $in['language'] ?? '';
        if ($grade < 1 || $grade > 11 || $count < 1 || $count > 30 || !is_string($lang) || !isset(AiMaker::LANGUAGES[$lang])) {
            throw new InvalidArgumentException("Noto'g'ri so'rov.");
        }

        $subject = self::subjectIn($in);
        $perDay = (int) $this->config['ai_per_day'];
        $path   = null;
        if ($file !== null) {
            if (!is_dir($this->jobDir)) {
                mkdir($this->jobDir);
            }
            $path = $this->jobDir . '/' . bin2hex(random_bytes(8)) . '.bin';
            file_put_contents($path, $file[1]);
        }
        $job = $this->db->addAiJob($id, [
            'topic' => $topic, 'grade' => $grade, 'count' => $count, 'language' => $lang,
            'file' => $file[0] ?? null, 'path' => $path, 'class' => (int) $class['id'], 'subject' => $subject,
        ], $perDay, self::isOwner($this->config, $id) ? $perDay : (int) ($this->config['ai_per_teacher'] ?? 5));
        if ($job === null) {
            if ($path !== null) {
                unlink($path);
            }
            throw new InvalidArgumentException("Bugungi AI testlar tugadi. Ertaga davom eting.");
        }
        return ['job' => $job];
    }
}

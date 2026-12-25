<?php

/**
 * Ma'lumotlar bazasi (SQLite). Hammasi bitta faylda: data/quiz.sqlite
 *
 * teachers: o'qituvchilar. Bot egasi (config'dagi admin_id) ham shu yerda. current_class: oxirgi ochgan sinfi.
 * invites:  yangi o'qituvchi uchun bir martalik takliflar.
 * classes:  sinflar. Har biri bitta o'qituvchiniki, bola havola yoki kod orqali kiradi.
 * viewers:  boshqa o'qituvchining sinfiga ruxsat. edit = 1: to'liq boshqaradi, 0: faqat ko'radi.
 * members:  qaysi bola qaysi sinfda. blocked = 1: o'qituvchi ro'yxatdan chiqargan.
 * tests:    sinf testlari. Savollar JSON: [{"q": savol, "o": [variantlar], "c": to'g'ri variant raqami yoki null}]
 *           subject: fani (PageApi::SUBJECTS kaliti).
 *           source: tayyor testlardan qo'shilgan bo'lsa, o'sha faylning kaliti (Library).
 * players:  bolalarning ismi.
 * attempts: testni bir marta yechish. Savollarning o'sha paytdagi nusxasi saqlanadi,
 *           test keyin o'zgarsa ham eski natija buzilmaydi.
 * drills:   mashqlar: kunlik topshiriq, o'zi tuzgan misollar, xatolar, tezlik o'yini (tez), eshitib topish (tingla). Savolda f: fani, v: aytiladigan so'z.
 * winners:  haftalik musobaqa g'oliblari. week: dushanba sanasi. place: 1–3-o'rin, 0: eng tirishqoq (points: necha kun mashq qilgani).
 * offers:   kuchli bolani boshqa sinfga taklif. Bola rozi bo'lsa members ga o'tadi, taklif o'chadi.
 * reminders: ko'p kundan beri kirmagan bolaga oxirgi eslatma qachon yuborilgan.
 * jobs:     navbatdagi ishlar (AI test, bolalarga xabar), worker.php bajaradi.
 */
class Database
{
    private PDO $pdo;

    public function __construct(string $path)
    {
        $this->pdo = new PDO('sqlite:' . $path);
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->exec('PRAGMA busy_timeout = 5000');
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS tests (
                id INTEGER PRIMARY KEY AUTOINCREMENT, class_id INTEGER, title TEXT NOT NULL, questions TEXT NOT NULL,
                published INTEGER NOT NULL DEFAULT 0, deleted INTEGER NOT NULL DEFAULT 0,
                version INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, source TEXT, subject TEXT
            );
            CREATE TABLE IF NOT EXISTS players (
                user_id INTEGER PRIMARY KEY, name TEXT NOT NULL, username TEXT, created_at TEXT NOT NULL
            );
            CREATE TABLE IF NOT EXISTS teachers (
                user_id INTEGER PRIMARY KEY, name TEXT NOT NULL, active INTEGER NOT NULL DEFAULT 1,
                current_class INTEGER, created_at TEXT NOT NULL
            );
            CREATE TABLE IF NOT EXISTS invites (code TEXT PRIMARY KEY, created_at INTEGER NOT NULL, used_by INTEGER);
            CREATE TABLE IF NOT EXISTS classes (
                id INTEGER PRIMARY KEY AUTOINCREMENT, teacher_id INTEGER NOT NULL, name TEXT NOT NULL,
                code TEXT NOT NULL UNIQUE, created_at TEXT NOT NULL
            );
            CREATE TABLE IF NOT EXISTS viewers (class_id INTEGER NOT NULL, teacher_id INTEGER NOT NULL, edit INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (class_id, teacher_id));
            CREATE TABLE IF NOT EXISTS members (
                class_id INTEGER NOT NULL, user_id INTEGER NOT NULL, blocked INTEGER NOT NULL DEFAULT 0,
                PRIMARY KEY (class_id, user_id)
            );
            CREATE INDEX IF NOT EXISTS members_user ON members (user_id);
            CREATE TABLE IF NOT EXISTS attempts (
                id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, test_id INTEGER NOT NULL,
                version INTEGER NOT NULL, questions TEXT NOT NULL, answers TEXT NOT NULL DEFAULT '[]',
                score INTEGER NOT NULL DEFAULT 0, total INTEGER NOT NULL,
                started_at TEXT NOT NULL, finished_at TEXT
            );
            CREATE INDEX IF NOT EXISTS attempts_user ON attempts (user_id, test_id);
            CREATE INDEX IF NOT EXISTS attempts_test ON attempts (test_id);
            CREATE TABLE IF NOT EXISTS drills (
                id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, class_id INTEGER NOT NULL,
                kind TEXT NOT NULL, topic TEXT NOT NULL DEFAULT '', level INTEGER NOT NULL DEFAULT 0, day TEXT NOT NULL,
                questions TEXT NOT NULL, answers TEXT NOT NULL DEFAULT '[]',
                score INTEGER NOT NULL DEFAULT 0, total INTEGER NOT NULL, started_at TEXT NOT NULL, finished_at TEXT
            );
            CREATE INDEX IF NOT EXISTS drills_user ON drills (user_id, kind);
            CREATE INDEX IF NOT EXISTS drills_class ON drills (class_id, kind);
            CREATE TABLE IF NOT EXISTS winners (
                class_id INTEGER NOT NULL, week TEXT NOT NULL, user_id INTEGER NOT NULL, place INTEGER NOT NULL, points INTEGER NOT NULL,
                PRIMARY KEY (class_id, week, user_id, place)
            );
            CREATE TABLE IF NOT EXISTS offers (class_id INTEGER NOT NULL, user_id INTEGER NOT NULL, created_at TEXT NOT NULL, PRIMARY KEY (class_id, user_id));
            CREATE TABLE IF NOT EXISTS reminders (user_id INTEGER PRIMARY KEY, sent_at TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS jobs (
                id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, kind TEXT NOT NULL,
                params TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'new', test_id INTEGER, error TEXT,
                created_at INTEGER NOT NULL
            );
        ");
        // Sinflar yo'q paytdagi baza: testlar egasiz qoladi, adoptOld() ularni bot egasining sinfiga o'tkazadi
        if (!in_array('class_id', array_column($this->all('PRAGMA table_info(tests)'), 'name'), true)) {
            $this->pdo->exec('ALTER TABLE tests ADD COLUMN class_id INTEGER');
        }
        if (!in_array('source', array_column($this->all('PRAGMA table_info(tests)'), 'name'), true)) {
            $this->pdo->exec('ALTER TABLE tests ADD COLUMN source TEXT');
        }
        if (!in_array('subject', array_column($this->all('PRAGMA table_info(tests)'), 'name'), true)) {
            $this->pdo->exec('ALTER TABLE tests ADD COLUMN subject TEXT');
        }
        if (!in_array('edit', array_column($this->all('PRAGMA table_info(viewers)'), 'name'), true)) {
            $this->pdo->exec('ALTER TABLE viewers ADD COLUMN edit INTEGER NOT NULL DEFAULT 0');
        }
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS tests_class ON tests (class_id)');
    }

    private function run(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    private function all(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    private function one(string $sql, array $params = []): ?array
    {
        return $this->run($sql, $params)->fetch() ?: null;
    }

    /** Tekshirish va yozish orasiga boshqa so'rov kirib qolmaydi */
    private function locked(callable $work): mixed
    {
        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            $result = $work();
            $this->pdo->exec('COMMIT');
            return $result;
        } catch (Throwable $e) {
            $this->pdo->exec('ROLLBACK');
            throw $e;
        }
    }

    private static function json(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public function backup(string $path): void
    {
        $this->run('VACUUM INTO ?', [$path]);
    }

    // ---------- Testlar ----------

    private static function decodeTest(?array $row): ?array
    {
        if ($row !== null) {
            $row['questions'] = json_decode($row['questions'], true);
        }
        return $row;
    }

    /** Sinf testlari: avval o'qituvchiniki, yangisidan eskisiga, keyin tayyorlari kitobdagi tartibda */
    public function tests(int $classId): array
    {
        return array_map([self::class, 'decodeTest'], $this->all('SELECT * FROM tests WHERE class_id = ? AND deleted = 0 ORDER BY source, id DESC', [$classId]));
    }

    /** Bola kirgan hamma sinflarning ochiq testlari */
    public function openTests(int $userId): array
    {
        return array_map([self::class, 'decodeTest'], $this->all('
            SELECT t.*, c.name AS class FROM tests t
            JOIN members m ON m.class_id = t.class_id AND m.user_id = ? AND m.blocked = 0
            JOIN classes c ON c.id = t.class_id
            WHERE t.deleted = 0 AND t.published = 1 ORDER BY c.id, t.source, t.id DESC
        ', [$userId]));
    }

    public function test(int $id): ?array
    {
        return self::decodeTest($this->one('SELECT * FROM tests WHERE id = ? AND deleted = 0', [$id]));
    }

    public function addTest(int $classId, string $title, array $questions, ?string $subject = null): int
    {
        $this->run('INSERT INTO tests (class_id, title, questions, created_at, subject) VALUES (?, ?, ?, ?, ?)', [$classId, $title, self::json($questions), date('Y-m-d H:i:s'), $subject]);
        return (int) $this->pdo->lastInsertId();
    }

    /** Tayyor testlarni sinfga qo'shadi, borlarini qaytadan qo'shmaydi. @param array $tests kalit => test (Library::all) */
    public function addReady(int $classId, array $tests): int
    {
        return $this->locked(function () use ($classId, $tests) {
            $have = array_column($this->tests($classId), 'source');
            $new  = array_diff_key($tests, array_flip(array_filter($have)));
            foreach ($new as $key => $t) {
                $this->run('UPDATE tests SET source = ? WHERE id = ?', [$key, $this->addTest($classId, $t['title'], $t['questions'], $t['subject'] ?? null)]);
            }
            return count($new);
        });
    }

    /**
     * kitoblar/ dagi tuzatishlarni sinflarga qo'shilgan nusxalarga o'tkazadi. O'qituvchi o'zi tahrirlagan testga (version > 1) tegmaydi.
     * version oshmaydi: test ishlab turgan bola boshlagan savollari bilan davom etadi.
     */
    public function refreshReady(array $tests): int
    {
        return $this->locked(function () use ($tests) {
            $changed = 0;
            foreach ($this->all('SELECT DISTINCT source FROM tests WHERE source IS NOT NULL AND subject IS NULL') as $row) {
                $this->run('UPDATE tests SET subject = ? WHERE source = ? AND subject IS NULL', [$tests[$row['source']]['subject'] ?? null, $row['source']]);
            }
            foreach ($this->all('SELECT id, source, title, questions FROM tests WHERE source IS NOT NULL AND version = 1 AND deleted = 0') as $row) {
                $t = $tests[$row['source']] ?? null;
                if ($t !== null && ($t['title'] !== $row['title'] || self::json($t['questions']) !== $row['questions'])) {
                    $changed += $this->run('UPDATE tests SET title = ?, questions = ? WHERE id = ?', [$t['title'], self::json($t['questions']), $row['id']])->rowCount();
                }
            }
            return $changed;
        });
    }

    public function saveTest(int $id, string $title, array $questions): bool
    {
        return $this->run(
            'UPDATE tests SET title = ?, questions = ?, version = version + 1 WHERE id = ? AND deleted = 0',
            [$title, self::json($questions), $id]
        )->rowCount() > 0;
    }

    public function setSubject(int $id, string $subject): void
    {
        $this->run('UPDATE tests SET subject = ? WHERE id = ?', [$subject, $id]);
    }

    public function publish(int $id, bool $on): void
    {
        $this->run('UPDATE tests SET published = ? WHERE id = ? AND deleted = 0', [(int) $on, $id]);
    }

    public function deleteTest(int $id): void
    {
        $this->run('UPDATE tests SET deleted = 1, published = 0 WHERE id = ?', [$id]);
    }

    // ---------- Bolalar ----------

    public function player(int $userId): ?array
    {
        return $this->one('SELECT * FROM players WHERE user_id = ?', [$userId]);
    }

    public function savePlayer(int $userId, string $name, ?string $username): void
    {
        $this->run('
            INSERT INTO players (user_id, name, username, created_at) VALUES (?, ?, ?, ?)
            ON CONFLICT (user_id) DO UPDATE SET name = excluded.name, username = excluded.username
        ', [$userId, $name, $username, date('Y-m-d H:i:s')]);
    }

    // ---------- O'qituvchilar ----------

    public function teacher(int $userId): ?array
    {
        return $this->one('SELECT * FROM teachers WHERE user_id = ?', [$userId]);
    }

    public function teachers(): array
    {
        return $this->all('
            SELECT t.*, (SELECT COUNT(*) FROM classes c WHERE c.teacher_id = t.user_id) AS classes,
                (SELECT COUNT(*) FROM classes c JOIN members m ON m.class_id = c.id AND m.blocked = 0 JOIN players p ON p.user_id = m.user_id
                 WHERE c.teacher_id = t.user_id) AS children
            FROM teachers t ORDER BY t.active DESC, t.created_at
        ');
    }

    /** O'qituvchi yozuvi va hech bo'lmasa bitta sinfi borligini ta'minlaydi */
    public function ensureTeacher(int $userId, string $name): void
    {
        $this->locked(function () use ($userId, $name) {
            $this->run('INSERT OR IGNORE INTO teachers (user_id, name, created_at) VALUES (?, ?, ?)', [$userId, $name, date('Y-m-d H:i:s')]);
            if ($this->one('SELECT id FROM classes WHERE teacher_id = ?', [$userId]) === null) {
                $this->addClass($userId, 'Mening sinfim');
            }
        });
    }

    public function activateTeacher(int $userId, bool $on): void
    {
        $this->run('UPDATE teachers SET active = ? WHERE user_id = ?', [(int) $on, $userId]);
    }

    public function addInvite(): string
    {
        $code = bin2hex(random_bytes(12));
        $this->run('INSERT INTO invites (code, created_at) VALUES (?, ?)', [$code, time()]);
        return $code;
    }

    /** Taklif 7 kun yaroqli va faqat bir marta ishlaydi. Tekshirish va belgilash bitta qulf ichida. */
    public function useInvite(string $code, int $userId, string $name): bool
    {
        $ok = $this->locked(fn() => $this->run(
            'UPDATE invites SET used_by = ? WHERE code = ? AND used_by IS NULL AND created_at > ?',
            [$userId, $code, time() - 7 * 86400]
        )->rowCount() > 0);
        if ($ok) {
            $this->ensureTeacher($userId, $name);
            $this->activateTeacher($userId, true);
        }
        return $ok;
    }

    // ---------- Sinflar ----------

    public function classes(int $teacherId): array
    {
        return $this->all('SELECT * FROM classes WHERE teacher_id = ? ORDER BY id', [$teacherId]);
    }

    /** @param bool $edit true: sinf egasi bilan teng boshqaradi */
    public function addViewer(int $classId, int $teacherId, bool $edit = false): void
    {
        $this->run('INSERT OR REPLACE INTO viewers (class_id, teacher_id, edit) VALUES (?, ?, ?)', [$classId, $teacherId, (int) $edit]);
    }

    public function removeViewer(int $classId, int $teacherId): void
    {
        $this->run('DELETE FROM viewers WHERE class_id = ? AND teacher_id = ?', [$classId, $teacherId]);
    }

    /** Ruxsat berilgan (boshqa o'qituvchining) sinflari, edit bilan */
    public function viewedClasses(int $teacherId): array
    {
        return $this->all('SELECT c.*, v.edit FROM classes c JOIN viewers v ON v.class_id = c.id WHERE v.teacher_id = ? AND c.teacher_id <> ? ORDER BY c.id', [$teacherId, $teacherId]);
    }

    public function classById(int $id): ?array
    {
        return $this->one('SELECT * FROM classes WHERE id = ?', [$id]);
    }

    /** O'zi boshqaradigan oxirgi ochgan sinfi, bo'lmasa o'zining birinchisi. Faqat ko'radigan sinfi kirmaydi: chatdan yuborilgan fayl begona sinfga tushmasin */
    public function currentClass(int $teacherId): array
    {
        return $this->one('
            SELECT c.* FROM classes c JOIN teachers t ON t.user_id = ?
            WHERE c.teacher_id = t.user_id OR c.id IN (SELECT class_id FROM viewers WHERE teacher_id = t.user_id AND edit = 1)
            ORDER BY c.id = t.current_class DESC, c.teacher_id = t.user_id DESC, c.id LIMIT 1
        ', [$teacherId]) ?? throw new RuntimeException("Sinf yo'q");
    }

    public function chooseClass(int $teacherId, int $classId): void
    {
        $this->run('UPDATE teachers SET current_class = ? WHERE user_id = ?', [$classId, $teacherId]);
    }

    public function addClass(int $teacherId, string $name): int
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'[random_int(0, 31)]; // O va 0, I va 1 adashtirilmasin
            }
        } while ($this->one('SELECT id FROM classes WHERE code = ?', [$code]) !== null);
        $this->run('INSERT INTO classes (teacher_id, name, code, created_at) VALUES (?, ?, ?, ?)', [$teacherId, $name, $code, date('Y-m-d H:i:s')]);
        return (int) $this->pdo->lastInsertId();
    }

    public function renameClass(int $id, string $name): void
    {
        $this->run('UPDATE classes SET name = ? WHERE id = ?', [$name, $id]);
    }

    /** Bolani sinfga qo'shadi. Chiqarilgan bola havolani qayta ochsa ham chiqarilganicha qoladi. */
    public function join(int $userId, string $code): ?array
    {
        $class = $this->one('SELECT * FROM classes WHERE code = ?', [strtoupper($code)]);
        if ($class !== null) {
            $this->run('INSERT OR IGNORE INTO members (class_id, user_id) VALUES (?, ?)', [$class['id'], $userId]);
        }
        return $class;
    }

    /** Bolaning sinflari, birinchi kirgani oldinda: ['class_id' => ..., 'blocked' => ...] */
    public function memberships(int $userId): array
    {
        return $this->all('SELECT class_id, blocked FROM members WHERE user_id = ? ORDER BY rowid', [$userId]);
    }

    /** Ismini yozgan bolalar */
    public function children(int $classId): array
    {
        return $this->all('
            SELECT p.*, m.blocked FROM members m JOIN players p ON p.user_id = m.user_id
            WHERE m.class_id = ? ORDER BY m.blocked, p.name COLLATE NOCASE
        ', [$classId]);
    }

    public function blockChild(int $classId, int $userId, bool $on): void
    {
        $this->run('UPDATE members SET blocked = ? WHERE class_id = ? AND user_id = ?', [(int) $on, $classId, $userId]);
    }

    // ---------- Boshqa sinfga taklif ----------

    /** Yangi taklif bo'lsa true. Bola u sinfda bo'lsa (chiqarilgan bo'lsa ham) taklif yozilmaydi */
    public function offer(int $classId, int $userId): bool
    {
        return $this->run('INSERT OR IGNORE INTO offers (class_id, user_id, created_at) SELECT :c, :u, :t WHERE NOT EXISTS (SELECT 1 FROM members WHERE class_id = :c AND user_id = :u)',
            ['c' => $classId, 'u' => $userId, 't' => date('Y-m-d H:i:s')])->rowCount() > 0;
    }

    public function withdrawOffer(int $classId, int $userId): void
    {
        $this->run('DELETE FROM offers WHERE class_id = ? AND user_id = ?', [$classId, $userId]);
    }

    /** Taklif qilingan bolalar ID si */
    public function offered(int $classId): array
    {
        return array_column($this->all('SELECT user_id FROM offers WHERE class_id = ?', [$classId]), 'user_id');
    }

    /** Bolaga kelgan takliflar */
    public function offersFor(int $userId): array
    {
        return $this->all('
            SELECT c.id, c.name, (SELECT COUNT(*) FROM tests t WHERE t.class_id = c.id AND t.published = 1 AND t.deleted = 0) AS tests
            FROM offers o JOIN classes c ON c.id = o.class_id WHERE o.user_id = ? ORDER BY c.id
        ', [$userId]);
    }

    public function acceptOffer(int $classId, int $userId): bool
    {
        return $this->locked(function () use ($classId, $userId) {
            if ($this->run('DELETE FROM offers WHERE class_id = ? AND user_id = ?', [$classId, $userId])->rowCount() === 0) {
                return false;
            }
            $this->run('INSERT OR IGNORE INTO members (class_id, user_id) VALUES (?, ?)', [$classId, $userId]);
            return true;
        });
    }

    // ---------- Eslatma ----------

    /**
     * Oxirgi marta $from dan keyin, $to gacha mashq qilgan (yoki kirgan) va shundan beri eslatma olmagan bolalar.
     * O'qituvchilar va sinfdan chiqarilganlar kirmaydi.
     */
    public function absent(string $from, string $to): array
    {
        return $this->all('
            SELECT * FROM (
                SELECT p.user_id, p.name, MAX(p.created_at, COALESCE((SELECT MAX(COALESCE(finished_at, started_at)) FROM attempts WHERE user_id = p.user_id), p.created_at),
                    COALESCE((SELECT MAX(COALESCE(finished_at, started_at)) FROM drills WHERE user_id = p.user_id), p.created_at)) AS last
                FROM players p
                WHERE p.user_id IN (SELECT user_id FROM members WHERE blocked = 0) AND p.user_id NOT IN (SELECT user_id FROM teachers)
            ) x
            WHERE last >= ? AND last < ? AND NOT EXISTS (SELECT 1 FROM reminders r WHERE r.user_id = x.user_id AND r.sent_at > x.last)
            ORDER BY user_id
        ', [$from, $to]);
    }

    public function reminded(int $userId, string $at): void
    {
        $this->run('INSERT OR REPLACE INTO reminders (user_id, sent_at) VALUES (?, ?)', [$userId, $at]);
    }

    /** Sinflar yo'q paytdagi testlar va bolalarni shu sinfga o'tkazadi. Ikkinchi marta chaqirilsa, hech narsa qilmaydi. */
    public function adoptOld(int $classId): void
    {
        $this->locked(function () use ($classId) {
            if ($this->run('UPDATE tests SET class_id = ? WHERE class_id IS NULL', [$classId])->rowCount() > 0) {
                $this->run('
                    INSERT OR IGNORE INTO members (class_id, user_id, blocked)
                    SELECT ?, user_id, blocked FROM players WHERE user_id NOT IN (SELECT user_id FROM members)
                ', [$classId]);
            }
        });
    }

    // ---------- Test yechish ----------

    private static function decodeAttempt(?array $row): ?array
    {
        if ($row !== null) {
            $row['questions'] = json_decode($row['questions'], true);
            $row['answers']   = json_decode($row['answers'], true);
        }
        return $row;
    }

    /** Variantlarni aralashtiradi */
    private static function shuffled(array $q): array
    {
        $order = array_keys($q['o']);
        shuffle($order);
        return ['q' => $q['q'], 'o' => array_map(fn($i) => $q['o'][$i], $order), 'c' => array_search($q['c'], $order, true)] + array_intersect_key($q, ['f' => 1, 'v' => 1]);
    }

    /**
     * Tugallanmagan urinish bo'lsa o'shani, bo'lmasa variantlari aralashtirilgan yangisini qaytaradi.
     * @param ?callable $renew bola bu testni oldin tugatgan bo'lsa, savollarni shu tuzadi: javoblar yodlab olinmasin
     */
    public function startAttempt(int $userId, array $test, ?callable $renew = null): array
    {
        return $this->locked(function () use ($userId, $test, $renew) {
            $open = $this->one(
                'SELECT * FROM attempts WHERE user_id = ? AND test_id = ? AND version = ? AND finished_at IS NULL ORDER BY id DESC',
                [$userId, $test['id'], $test['version']]
            );
            if ($open !== null) {
                return self::decodeAttempt($open);
            }
            $again = $renew !== null && $this->one('SELECT id FROM attempts WHERE user_id = ? AND test_id = ? AND finished_at IS NOT NULL', [$userId, $test['id']]) !== null;
            $questions = array_map(self::shuffled(...), $again ? $renew() : $test['questions']);
            $this->run(
                'INSERT INTO attempts (user_id, test_id, version, questions, total, started_at) VALUES (?, ?, ?, ?, ?, ?)',
                [$userId, $test['id'], $test['version'], self::json($questions), count($questions), date('Y-m-d H:i:s')]
            );
            return self::decodeAttempt($this->one('SELECT * FROM attempts WHERE id = ?', [$this->pdo->lastInsertId()]));
        });
    }

    /**
     * Javobni yozadi. Shu savolga javob oldin yozilgan bo'lsa (ikki marta bosish, qayta yuborish), birinchisi qoladi.
     * Noto'g'ri so'rov bo'lsa null.
     */
    public function answer(int $attemptId, int $userId, int $n, int $option, bool $drill = false): ?array
    {
        $table = $drill ? 'drills' : 'attempts';
        return $this->locked(function () use ($attemptId, $userId, $n, $option, $table) {
            $a = self::decodeAttempt($this->one("SELECT * FROM {$table} WHERE id = ? AND user_id = ?", [$attemptId, $userId]));
            if ($a === null || ($a['kind'] ?? '') === 'tez' || $n < 0 || $n > count($a['answers']) || !isset($a['questions'][$n]['o'][$option])) {
                return null;
            }
            if ($n === count($a['answers'])) {
                $a['answers'][] = $option;
                $a['score'] += (int) ($option === $a['questions'][$n]['c']);
                $a['finished_at'] = count($a['answers']) === (int) $a['total'] ? date('Y-m-d H:i:s') : null;
                $this->run("UPDATE {$table} SET answers = ?, score = ?, finished_at = ? WHERE id = ?",
                    [self::json($a['answers']), $a['score'], $a['finished_at'], $attemptId]);
            }
            return $a;
        });
    }

    /** Tugatilgan urinishlar, eskisidan yangisiga. Savollarsiz, ro'yxatlar uchun yengil. */
    public function finished(?int $userId = null, ?int $testId = null, ?int $classId = null): array
    {
        return $this->all('
            SELECT a.id, a.user_id, a.test_id, a.score, a.total, a.finished_at, t.title, t.subject
            FROM attempts a JOIN tests t ON t.id = a.test_id AND t.deleted = 0
            WHERE a.finished_at IS NOT NULL
              AND (:u IS NULL OR a.user_id = :u) AND (:t IS NULL OR a.test_id = :t) AND (:c IS NULL OR t.class_id = :c)
            ORDER BY a.id
        ', ['u' => $userId, 't' => $testId, 'c' => $classId]);
    }

    /** Bola shu testlarda ko'rgan savollar: matni => nechanchi bo'lib ko'rgani (kattasi yangiroq) */
    public function seen(int $userId, array $testIds): array
    {
        $seen = [];
        $in   = implode(',', array_map(intval(...), $testIds));
        foreach ($this->all("SELECT questions FROM attempts WHERE user_id = ? AND test_id IN ({$in}) ORDER BY id", [$userId]) as $n => $row) {
            foreach (json_decode($row['questions'], true) as $q) {
                $seen[self::questionKey($q)] = $n + 1;
            }
        }
        return $seen;
    }

    /** Bir xil matnli, lekin variantlari boshqa savollar aralashib ketmasin. Misolda matnning o'zi yetadi. */
    public static function questionKey(array $q): string
    {
        return Misol::parts($q) !== null ? $q['q'] : $q['q'] . '|' . $q['o'][$q['c']];
    }

    // ---------- Haftalik musobaqa ----------

    public function hasWinners(int $classId, string $week): bool
    {
        return $this->one('SELECT 1 AS x FROM winners WHERE class_id = ? AND week = ? LIMIT 1', [$classId, $week]) !== null;
    }

    /** @param array $rows [[bola, o'rin, ball], ...]. Bir vaqtda ikki so'rov kelsa ham takrorlanmaydi */
    public function saveWinners(int $classId, string $week, array $rows): void
    {
        $this->locked(function () use ($classId, $week, $rows) {
            foreach ($rows as [$user, $place, $points]) {
                $this->run('INSERT OR IGNORE INTO winners (class_id, week, user_id, place, points) VALUES (?, ?, ?, ?, ?)', [$classId, $week, $user, $place, $points]);
            }
        });
    }

    /** Sinfdan chiqarilgan bolalarsiz, yangi hafta oldinda */
    public function winners(int $classId, ?string $week = null): array
    {
        return $this->all('
            SELECT w.week, w.user_id, w.place, w.points, p.name FROM winners w JOIN players p ON p.user_id = w.user_id
            JOIN members m ON m.class_id = w.class_id AND m.user_id = w.user_id AND m.blocked = 0
            WHERE w.class_id = :c AND (:w IS NULL OR w.week = :w) ORDER BY w.week DESC, w.place = 0, w.place, p.name COLLATE NOCASE
        ', ['c' => $classId, 'w' => $week]);
    }

    /** Bolaning medallari: o'rni => nechta */
    public function medals(int $userId): array
    {
        return array_column($this->all('SELECT place, COUNT(*) AS n FROM winners WHERE user_id = ? GROUP BY place', [$userId]), 'n', 'place');
    }

    /** Sinfdagi tugagan mashqlar (hamma turi): kim qaysi kuni ishlagan */
    public function drillDays(int $classId, string $from, string $to): array
    {
        return $this->all('SELECT DISTINCT user_id, substr(finished_at, 1, 10) AS day FROM drills WHERE class_id = ? AND finished_at >= ? AND finished_at < ?', [$classId, $from, $to]);
    }

    // ---------- Mashqlar ----------

    /**
     * Shu kuni boshlangan mashq: tugallanmagani, kunlik topshiriq bo'lsa tugagani ham (kuniga bitta).
     * Bo'lmasa $make tuzgan savollar bilan yangisi ochiladi. Savol bo'lmasa null.
     */
    public function startDrill(int $userId, int $classId, string $kind, string $topic, int $level, string $day, callable $make): ?array
    {
        return $this->locked(function () use ($userId, $classId, $kind, $topic, $level, $day, $make) {
            $open = $this->one("SELECT * FROM drills WHERE user_id = ? AND kind = ? AND topic = ? AND day = ? AND kind <> 'tez' AND (finished_at IS NULL OR kind = 'kunlik') ORDER BY id DESC", [$userId, $kind, $topic, $day]);
            if ($open !== null) {
                return self::decodeAttempt($open);
            }
            if ($kind === 'tez') { // tashlab ketilgan o'yin davom etmaydi: vaqti o'tgan
                $this->run("DELETE FROM drills WHERE user_id = ? AND kind = 'tez' AND finished_at IS NULL", [$userId]);
            }
            $questions = array_map(self::shuffled(...), $make());
            if ($questions === []) {
                return null;
            }
            $this->run('INSERT INTO drills (user_id, class_id, kind, topic, level, day, questions, total, started_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$userId, $classId, $kind, $topic, $level, $day, self::json($questions), count($questions), date('Y-m-d H:i:s')]);
            return self::decodeAttempt($this->one('SELECT * FROM drills WHERE id = ?', [$this->pdo->lastInsertId()]));
        });
    }

    /**
     * Tezlik o'yini tugadi: hamma javob birdan keladi, to'g'risini shu yer sanaydi.
     * @return ?int to'g'ri javoblar. Vaqti o'tgan yoki noto'g'ri so'rov bo'lsa null
     */
    public function finishSpeed(int $id, int $userId, array $picks, int $seconds): ?int
    {
        return $this->locked(function () use ($id, $userId, $picks, $seconds) {
            $a = self::decodeAttempt($this->one("SELECT * FROM drills WHERE id = ? AND user_id = ? AND kind = 'tez' AND finished_at IS NULL", [$id, $userId]));
            if ($a === null || !array_is_list($picks) || count($picks) > count($a['questions']) || time() - strtotime($a['started_at']) > $seconds) {
                return null;
            }
            $score = 0;
            foreach ($picks as $n => $option) {
                if (!is_int($option) || !isset($a['questions'][$n]['o'][$option])) {
                    return null;
                }
                $score += (int) ($option === $a['questions'][$n]['c']);
            }
            if ($picks === []) {
                $this->run('DELETE FROM drills WHERE id = ?', [$id]);
            } else {
                $this->run('UPDATE drills SET questions = ?, answers = ?, score = ?, total = ?, finished_at = ? WHERE id = ?',
                    [self::json(array_slice($a['questions'], 0, count($picks))), self::json($picks), $score, count($picks), date('Y-m-d H:i:s'), $id]);
            }
            return $score;
        });
    }

    /** Tezlik o'yinida sinfning rekordi */
    public function speedRecord(int $classId): int
    {
        return (int) $this->one("SELECT MAX(d.score) AS n FROM drills d JOIN members m ON m.user_id = d.user_id AND m.class_id = ? AND m.blocked = 0 WHERE d.kind = 'tez' AND d.finished_at IS NOT NULL", [$classId])['n'];
    }

    /** Bolaning mashqlari, savollarsiz. answered: nechta savolga javob bergan */
    public function drills(int $userId): array
    {
        return $this->all('SELECT id, kind, topic, level, day, score, total, finished_at, json_array_length(answers) AS answered FROM drills WHERE user_id = ? ORDER BY id', [$userId]);
    }

    /** Shu mavzuda oxirgi chiqqan savollar */
    public function recentSums(int $userId, string $topic): array
    {
        $rows = $this->all("SELECT questions FROM drills WHERE user_id = ? AND kind = 'misol' AND topic = ? ORDER BY id DESC LIMIT 5", [$userId, $topic]);
        return array_merge(...array_map(fn($r) => array_column(json_decode($r['questions'], true), 'q'), $rows));
    }

    /**
     * Ball beradigan hamma natijalar: testlar va kunlik topshiriqlar, eskisidan yangisiga.
     * Kunlik topshiriqda test_id raqam emas, matn: «k2026-12-24».
     */
    public function history(?int $userId = null, ?int $classId = null): array
    {
        $daily = $this->all("
            SELECT id, user_id, 'k' || day AS test_id, score, total, finished_at, 'Kunlik topshiriq' AS title, NULL AS subject FROM drills
            WHERE kind = 'kunlik' AND finished_at IS NOT NULL AND (:u IS NULL OR user_id = :u) AND (:c IS NULL OR class_id = :c)
        ", ['u' => $userId, 'c' => $classId]);
        $all = [...$this->finished($userId, null, $classId), ...$daily];
        usort($all, fn($a, $b) => $a['finished_at'] <=> $b['finished_at']);
        return $all;
    }

    /** Oxirgi javobi xato bo'lgan savollar, yangisi oldinda. Keyin to'g'ri yechilsa, ro'yxatdan chiqadi. */
    public function wrong(int $userId): array
    {
        $rows = $this->all("
            SELECT a.questions, a.answers, a.finished_at AS at, t.subject, a.id AS n FROM attempts a JOIN tests t ON t.id = a.test_id AND t.deleted = 0
            WHERE a.user_id = :u AND a.finished_at IS NOT NULL
            UNION ALL
            SELECT questions, answers, COALESCE(finished_at, started_at), NULL, id FROM drills WHERE user_id = :u AND kind NOT IN ('tez', 'tingla')
            ORDER BY at, n
        ", ['u' => $userId]);
        $wrong = [];
        foreach ($rows as $row) {
            $questions = json_decode($row['questions'], true);
            foreach (json_decode($row['answers'], true) as $n => $picked) {
                $q   = $questions[$n];
                $key = $q['q'] . '|' . $q['o'][$q['c']];
                unset($wrong[$key]);
                if ($picked !== $q['c']) {
                    $wrong[$key] = $q + ['f' => $row['subject']];
                }
            }
        }
        return array_reverse(array_values($wrong));
    }

    public function attempt(int $id): ?array
    {
        return self::decodeAttempt($this->one('SELECT * FROM attempts WHERE id = ? AND finished_at IS NOT NULL', [$id]));
    }

    // ---------- Navbatdagi ishlar ----------

    public function addJob(int $userId, string $kind, array $params): int
    {
        $this->run('INSERT INTO jobs (user_id, kind, params, created_at) VALUES (?, ?, ?, ?)', [$userId, $kind, self::json($params), time()]);
        return (int) $this->pdo->lastInsertId();
    }

    /** AI ishini qo'shadi. Kunlik chegaralar (hammaga va bitta o'qituvchiga) tugagan bo'lsa null. Hammasi bitta qulf ichida. */
    public function addAiJob(int $userId, array $params, int $perDay, int $perTeacher): ?int
    {
        return $this->locked(function () use ($userId, $params, $perDay, $perTeacher) {
            $used = $this->one("
                SELECT COUNT(*) AS n, COALESCE(SUM(user_id = ?), 0) AS own FROM jobs WHERE kind = 'ai' AND created_at >= ?
            ", [$userId, strtotime('today')]);
            return (int) $used['n'] >= $perDay || (int) $used['own'] >= $perTeacher ? null : $this->addJob($userId, 'ai', $params);
        });
    }

    public function job(int $id): ?array
    {
        return $this->one('SELECT * FROM jobs WHERE id = ?', [$id]);
    }

    /** Keyingi ishni oladi va 'running' qilib belgilaydi */
    public function takeJob(): ?array
    {
        return $this->locked(function () {
            $job = $this->one("SELECT * FROM jobs WHERE status = 'new' ORDER BY id LIMIT 1");
            if ($job !== null) {
                $this->run("UPDATE jobs SET status = 'running' WHERE id = ?", [$job['id']]);
                $job['params'] = json_decode($job['params'], true);
            }
            return $job;
        });
    }

    public function finishJob(int $id, ?int $testId, ?string $error): void
    {
        $this->run('UPDATE jobs SET status = ?, test_id = ?, error = ? WHERE id = ?', [$error === null ? 'done' : 'error', $testId, $error, $id]);
    }

    /** Worker yarim yo'lda to'xtagan ishlar: abadiy "kutilmoqda" bo'lib qolmasin */
    public function failRunning(): void
    {
        $this->run("UPDATE jobs SET status = 'error', error = 'Bot qayta yoqildi. Yana urinib ko''ring.' WHERE status = 'running'");
    }
}

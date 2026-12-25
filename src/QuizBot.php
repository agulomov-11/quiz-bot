<?php

/** Chat qismi: sahifani ochadigan tugma va o'qituvchi yuborgan fayldan test. Qolgan hamma narsa sahifada. */
class QuizBot
{
    public function __construct(private Telegram $tg, private Database $db, private array $config, private string $dataDir)
    {
    }

    /** Sahifaning hozirgi manzili. Kompyuterda tunnel manzili har yoqilganda yangi bo'ladi. */
    public static function pageUrl(array $config, string $dataDir): string
    {
        $url = ($config['webapp_url'] ?? '') ?: trim((string) @file_get_contents("{$dataDir}/api-url.txt"));
        return $url === '' ? '' : rtrim($url, '/') . '/';
    }

    /** «Ochish» tugmasi, sahifa hozir ishlamayotgan bo'lsa null */
    public static function openButton(string $url, string $text, string $query = ''): ?array
    {
        return $url === '' ? null : ['inline_keyboard' => [[['text' => $text, 'web_app' => ['url' => $url . $query]]]]];
    }

    /**
     * 3 kundan beri kirmagan bolaga kechqurun bitta eslatma. Shundan keyin ham kirmasa, boshqa yozilmaydi: bezor qilmaymiz.
     * 14 kundan ko'p kirmaganlarga yuborilmaydi. O'chirish: config.php da 'reminders' => false.
     * @return int nechta bolaga yuborildi
     */
    public static function remind(Telegram $tg, Database $db, array $config, string $url, ?int $now = null): int
    {
        $now ??= time();
        $hour = (int) date('G', $now);
        if (!($config['reminders'] ?? true) || $hour < 17 || $hour > 19 || $url === '') {
            return 0;
        }
        $day  = fn(int $ago) => date('Y-m-d H:i:s', $now - $ago * 86400);
        $list = $db->absent($day(14), $day(3));
        foreach ($list as $child) {
            $db->reminded((int) $child['user_id'], date('Y-m-d H:i:s', $now)); // avval belgilaymiz: bot qayta yoqilsa ham ikki marta ketmasin
            $name = htmlspecialchars(explode(' ', $child['name'])[0]);
            $tg->sendMessage((int) $child['user_id'], "👋 Salom, {$name}! Bir necha kundan beri ko'rinmading.\n\nBugungi topshiriq tayyor: 10 ta savol, 5 daqiqa. Yangi o'yinlar ham bor ⏱🎧",
                self::openButton($url, '🎯 Boshlash'));
            usleep(50_000);
        }
        return count($list);
    }

    public function handleUpdate(array $update): void
    {
        $m = $update['message'] ?? null;
        if ($m === null || ($m['chat']['type'] ?? '') !== 'private') {
            return;
        }
        $id    = (int) $m['from']['id'];
        $text  = trim($m['text'] ?? '');
        $teacher = PageApi::isTeacher($this->config, $this->db, $id);

        if ($text === '/myid') {
            $this->tg->sendMessage($id, "Sizning ID raqamingiz: <code>{$id}</code>");
            return;
        }
        if ($teacher && isset($m['document'])) {
            $this->importFile($m['from'], $m['document']);
            return;
        }
        if ($teacher && isset($m['photo'])) {
            $this->send($id, "🖼 Rasmdan test tuzish uchun sahifani oching: «Yangi test» → «AI tuzsin».", '🎈 Ochish');
            return;
        }

        // t.me/bot?start=o...: bot egasi yuborgan taklif, yangi o'qituvchi qo'shiladi
        if (!$teacher && preg_match('#^/start o([0-9a-f]{24})$#', $text, $x)) {
            if (!$this->db->useInvite($x[1], $id, Questions::text($m['from']['first_name'] ?? '', 40) ?: "O'qituvchi")) {
                $this->tg->sendMessage($id, "⚠️ Bu taklif eskirgan yoki ishlatilgan. Yangisini so'rang.");
                return;
            }
            $teacher = true;
        }
        // t.me/bot?start=sKOD yoki sKOD_5: bola sinfga qo'shiladi, 5 raqamli test ochiladi
        $query = '';
        if (preg_match('#^/start s([A-Za-z0-9]{6})(?:_(\d{1,9}))?$#', $text, $x)) {
            if (!$teacher && $this->db->join($id, $x[1]) === null) {
                $this->tg->sendMessage($id, "⚠️ Bu havola eskirgan. O'qituvchingizdan yangisini so'rang.");
                return;
            }
            $query = isset($x[2]) ? "?t={$x[2]}" : '';
        }
        $this->send($id, $teacher
            ? "👋 Salom, ustoz!\n\nTestlar va bolalar natijalari sahifada. Savollar faylini shu yerga yuborsangiz ham bo'ladi (Word, Excel, TXT)."
            : "👋 Salom!\n\nTestlarni yechib, yulduzcha yig'amiz ⭐️⭐️⭐️", $teacher ? '🎈 Ochish' : '🎈 Boshlash', $query);
    }

    private function send(int $chatId, string $text, string $button, string $query = ''): void
    {
        $markup = self::openButton(self::pageUrl($this->config, $this->dataDir), $button, $query);
        $this->tg->sendMessage($chatId, $markup === null ? "{$text}\n\n⏳ Sahifa hozir yoqilmoqda. Bir daqiqadan keyin /start ni bosing." : $text, $markup);
    }

    private function importFile(array $from, array $doc): void
    {
        $id = (int) $from['id'];
        try {
            if (($doc['file_size'] ?? 0) > FileImport::MAX_BYTES) {
                throw new InvalidArgumentException('Fayl juda katta. 5 MB dan oshmasin.');
            }
            $data  = $this->tg->download($doc['file_id'], FileImport::MAX_BYTES) ?? throw new InvalidArgumentException('Fayl yuklanmadi. Qayta yuboring.');
            $found = FileImport::read($doc['file_name'] ?? 'test.txt', $data);
        } catch (InvalidArgumentException $e) {
            $this->tg->sendMessage($id, '⚠️ ' . htmlspecialchars($e->getMessage()));
            return;
        }
        $class = PageApi::classFor($this->config, $this->db, $from);
        $test = $this->db->addTest((int) $class['id'], $found['title'], $found['questions']);
        $left = Questions::unanswered($found['questions']);
        $this->send($id, '✅ <b>' . htmlspecialchars($found['title']) . '</b>: ' . count($found['questions']) . ' ta savol. Sinf: ' . htmlspecialchars($class['name']) . "\n"
            . ($left > 0 ? "❗️ {$left} ta savolning to'g'ri javobini belgilash kerak\n" : '')
            . ($found['skipped'] > 0 ? "⚠️ {$found['skipped']} ta savol o'qilmadi\n" : '')
            . "\nTekshirib, bolalarga oching.", '✏️ Tekshirish', "?t={$test}");
    }
}

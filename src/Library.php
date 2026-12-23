<?php

/**
 * Tayyor testlar: kitoblar/{sinf}/{fan}/testlar/NN-nomi.txt. Botga oddiy TXT test kabi o'qiladi.
 * Fani papka nomidan olinadi, faylda «Fan: boshlangich» qatori bo'lsa, o'shanisi (natijalar bog'langani uchun fayl ko'chirilmaydi).
 * Kaliti (masalan "1-sinf/matematika/03-qoshish-10") tests.source ga yoziladi: bitta sinfga ikki marta qo'shilmaydi.
 */
class Library
{
    public function __construct(private string $dir)
    {
    }

    /** @return array<string, array{title: string, group: string, subject: string, questions: array}> kitobdagi tartibda */
    public function all(): array
    {
        $out   = [];
        $index = $this->index();
        foreach (array_keys($index) as $key) {
            $path = $this->dir . '/' . substr_replace($key, '/testlar', strrpos($key, '/'), 0) . '.txt';
            [$grade, $subject, , $file] = array_slice(explode('/', str_replace('\\', '/', $path)), -4);
            $text = (string) file_get_contents($path);
            try {
                $test = FileImport::read($file, $text);
            } catch (InvalidArgumentException) {
                continue; // bitta buzuq fayl qolganlariga xalaqit bermasin, uni kitoblar/tekshir.php ko'rsatadi
            }
            $part = preg_match('/^\s*Bo\'lim:\s*(\S.*)$/mu', $text, $m) ? ': ' . trim($m[1]) : '';
            $subject2 = preg_match('/^\s*Fan:\s*([a-z-]+)\s*$/mu', $text, $m) ? $m[1] : $subject;
            $out["{$grade}/{$subject}/" . basename($file, '.txt')] = [
                'title' => $test['title'], 'subject' => $subject2, 'group' => $grade . ' ' . str_replace('-', ' ', $subject) . $part, 'questions' => $test['questions'],
            ];
        }
        return $out;
    }

    /**
     * Faqat fayllarning boshi: har safar hamma savolni o'qimasdan testlarni bo'limlarga ajratish uchun.
     * no: «Mavzu» dagi raqam, tartib shu bo'yicha. Boshqa fanga o'tkazilgan (Fan: ...) testning bo'limi ko'rsatilmaydi.
     * @return array<string, array{no: int, part: ?string}> papkasi, keyin raqami bo'yicha
     */
    public function index(): array
    {
        $list = [];
        foreach (glob($this->dir . '/*/*/testlar/*.txt') ?: [] as $path) {
            [$grade, $subject, , $file] = array_slice(explode('/', str_replace('\\', '/', $path)), -4);
            $head = strstr((string) file_get_contents($path, false, null, 0, 600), "\n1.", true) ?: '';
            $list["{$grade}/{$subject}/" . basename($file, '.txt')] = [
                'no'   => preg_match('/^\s*Mavzu:\s*(\d+)\./mu', $head, $m) ? (int) $m[1] : 0,
                'part' => preg_match('/^\s*Bo\'lim:\s*(\S.*?)\s*$/mu', $head, $m) && !preg_match('/^\s*Fan:/mu', $head) ? $m[1] : null,
            ];
        }
        uksort($list, fn($a, $b) => [dirname($a), $list[$a]['no'], $a] <=> [dirname($b), $list[$b]['no'], $b]);
        return $list;
    }
}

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
        $out = [];
        foreach (glob($this->dir . '/*/*/testlar/*.txt') ?: [] as $path) {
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
}

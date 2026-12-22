<?php

/** Savollar ro'yxatini tekshiradi. Fayl, AI va sahifadan kelgan savollar shu yerdan o'tadi. */
class Questions
{
    public const MAX = 100;

    /** Bo'shliqlarni tozalaydi. Xato bo'lsa InvalidArgumentException, matnini o'qituvchiga ko'rsatsa bo'ladi. */
    public static function clean(mixed $list): array
    {
        if (!is_array($list) || !array_is_list($list) || count($list) > self::MAX) {
            throw new InvalidArgumentException("Bitta testda ko'pi bilan " . self::MAX . " ta savol bo'ladi.");
        }
        $out = [];
        foreach ($list as $i => $q) {
            $n    = $i + 1;
            $text = self::text($q['q'] ?? null, 500);
            $raw  = $q['o'] ?? null;
            if ($text === '') {
                throw new InvalidArgumentException("{$n}-savol matni bo'sh.");
            }
            if (!is_array($raw) || !array_is_list($raw) || count($raw) < 2 || count($raw) > 6) {
                throw new InvalidArgumentException("{$n}-savolda 2 tadan 6 tagacha variant bo'lsin.");
            }
            $options = array_map(fn($o) => self::text($o, 200), $raw);
            if (in_array('', $options, true)) {
                throw new InvalidArgumentException("{$n}-savolda bo'sh variant bor.");
            }
            if (count(array_unique($options)) < count($options)) {
                throw new InvalidArgumentException("{$n}-savolda bir xil variantlar bor.");
            }
            $correct = $q['c'] ?? null;
            if ($correct !== null && !(is_int($correct) && isset($options[$correct]))) {
                throw new InvalidArgumentException("{$n}-savolda to'g'ri javob noto'g'ri belgilangan.");
            }
            $out[] = ['q' => $text, 'o' => $options, 'c' => $correct];
        }
        return $out;
    }

    public static function text(mixed $value, int $max): string
    {
        $value = is_scalar($value) ? (string) $value : '';
        return mb_substr(trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $value) ?? ''), 0, $max);
    }

    /** To'g'ri javobi belgilanmagan savollar soni */
    public static function unanswered(array $questions): int
    {
        return count(array_filter($questions, fn($q) => $q['c'] === null));
    }
}

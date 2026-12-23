<?php

/** Ota-onaga haftalik xabar: yakshanba 18:00 dan keyin. Faqat havolani o'zi ochgan ota-onaga boradi (parents jadvali). */
class Report
{
    /**
     * Hozir yuborilishi kerak bo'lgan hafta (yakshanba sanasi), vaqti bo'lmasa null.
     * Kompyuter yakshanba o'chiq bo'lsa, ikki kun ichida kunduzi yuboriladi.
     */
    public static function due(int $now): ?string
    {
        $sunday = self::lastSunday($now);
        $hour   = (int) date('G', $now);
        return $now - strtotime("{$sunday} 18:00") <= 2 * 86400 && $hour >= 8 && $hour < 21 ? $sunday : null;
    }

    /** Soat 18:00 dan o'tgan oxirgi yakshanba */
    public static function lastSunday(int $now): string
    {
        $day = strtotime('-' . (date('N', $now) % 7) . ' day', $now);
        return date('Y-m-d', date('N', $now) === '7' && (int) date('G', $now) < 18 ? strtotime('-7 day', $now) : $day);
    }

    /**
     * @param array $done bolaning hamma natijalari, eskisidan yangisiga (Database::history)
     * @param string $sunday haftaning oxirgi kuni
     */
    public static function text(string $name, array $done, string $sunday): string
    {
        $from = date('Y-m-d', strtotime("{$sunday} -6 day"));
        $to   = date('Y-m-d', strtotime("{$sunday} +1 day"));
        $week = array_values(array_filter($done, fn($a) => $a['finished_at'] >= $from && $a['finished_at'] < $to));
        $head = '<b>' . htmlspecialchars($name) . '</b>: haftalik natija (' . date('d.m', strtotime($from)) . '–' . date('d.m', strtotime($sunday)) . ')';
        if ($week === []) {
            return "{$head}\n\nBu hafta test yechilmadi. Kuniga 10 daqiqa ham yetadi: kunlik topshiriqdan boshlasangiz bo'ladi.";
        }
        $percent = fn(array $list) => (int) round(100 * array_sum(array_column($list, 'score')) / max(1, array_sum(array_column($list, 'total'))));
        $days    = count(array_unique(array_map(fn($a) => substr($a['finished_at'], 0, 10), $week)));
        $lines   = [$head, '', 'Yechilgan testlar: <b>' . count($week) . '</b>', "Mashq qilgan kunlari: <b>{$days} / 7</b>", "To'g'ri javoblar: <b>{$percent($week)}%</b>"];

        $by = $last = [];
        foreach ($week as $a) {
            if (is_int($a['test_id'])) { // kunlik topshiriqda fanlar aralash
                $by[PageApi::SUBJECTS[$a['subject'] ?? ''] ?? PageApi::SUBJECTS['boshlangich']][] = $a;
                $last[$a['test_id']] = $a;
            }
        }
        if ($by !== []) {
            $lines[] = "\nFanlar bo'yicha:";
            foreach ($by as $subject => $list) {
                $lines[] = "• {$subject}: {$percent($list)}%";
            }
        }
        // Oxirgi urinishi ham 60% dan past testlar
        $weak = array_filter($last, fn($a) => $a['score'] < $a['total'] * 0.6);
        usort($weak, fn($a, $b) => $a['score'] / $a['total'] <=> $b['score'] / $b['total']);
        if ($weak !== []) {
            $lines[] = "\nTakrorlash kerak:";
            foreach (array_slice($weak, 0, 3) as $a) {
                $lines[] = '• ' . htmlspecialchars(preg_replace('/^\d+\.\s*/', '', $a['title'])) . " ({$a['score']}/{$a['total']})";
            }
        }
        return implode("\n", $lines) . "\n\nXabarni to'xtatish: /stop";
    }
}

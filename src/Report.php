<?php

/** Bolaning bir haftalik natijasi («Men» bo'limi): ota-ona telefonda shu yerdan ko'radi */
class Report
{
    /**
     * @param array $done testlar va kunlik topshiriqlar, eskisidan yangisiga (Database::history)
     * @param array $drills hamma mashqlar (Database::drills)
     * @param string $monday haftaning birinchi kuni
     */
    public static function week(array $done, array $drills, string $monday): array
    {
        $end     = date('Y-m-d', strtotime("{$monday} +7 day"));
        $in      = fn(array $a) => $a['finished_at'] !== null && $a['finished_at'] >= $monday && $a['finished_at'] < $end;
        $done    = array_values(array_filter($done, $in));
        $extra   = array_filter($drills, fn($d) => $d['kind'] !== 'kunlik' && $in($d)); // kunlik topshiriq $done da bor
        $percent = fn(array $list) => $list === [] ? null : (int) round(100 * array_sum(array_column($list, 'score')) / max(1, array_sum(array_column($list, 'total'))));

        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $days[date('Y-m-d', strtotime("{$monday} +{$i} day"))] = 0;
        }
        foreach ([...$done, ...$extra] as $a) {
            $days[substr($a['finished_at'], 0, 10)]++;
        }

        $by = $last = [];
        foreach ($done as $a) {
            if (is_int($a['test_id'])) { // kunlik topshiriqda fanlar aralash
                $by[isset(PageApi::SUBJECTS[$a['subject'] ?? '']) ? $a['subject'] : 'boshlangich'][] = $a;
                $last[$a['test_id']] = $a;
            }
        }
        // Oxirgi urinishi ham 60% dan past testlar, eng qiyini oldinda
        $weak = array_filter($last, fn($a) => $a['score'] < $a['total'] * 0.6);
        usort($weak, fn($a, $b) => $a['score'] / $a['total'] <=> $b['score'] / $b['total']);

        return [
            'from'     => $monday,
            'to'       => date('Y-m-d', strtotime("{$monday} +6 day")),
            'tests'    => count($done),
            'drills'   => count($extra),
            'percent'  => $percent([...$done, ...$extra]),
            'active'   => count(array_filter($days)),
            'days'     => array_values($days),
            'subjects' => array_map(fn($s, $list) => ['id' => $s, 'tests' => count($list), 'percent' => $percent($list)], array_keys($by), $by),
            'weak'     => array_map(fn($a) => ['title' => $a['title'], 'score' => (int) $a['score'], 'total' => (int) $a['total']], array_slice($weak, 0, 3)),
        ];
    }
}
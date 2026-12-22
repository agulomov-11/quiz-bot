<?php
/**
 * Birinchi sozlash: token va ID ni so'raydi, tekshiradi va config.php ga yozadi. sozlash.bat ochadi.
 * Token faqat shu kompyuterda qoladi.
 */
require __DIR__ . '/src/Telegram.php';

$file = __DIR__ . '/config.php';
$ask  = function (string $text): string {
    echo $text;
    $line = fgets(STDIN);
    return $line === false ? exit("\nBekor qilindi.\n") : trim($line, " \t\r\n'\"");
};

// Token oldindan yozilgan, faqat ID yetishmayapti: tokenni qayta so'ramaymiz
$old   = file_exists($file) ? require $file : [];
$ready = preg_match('/^\d{6,}:[A-Za-z0-9_-]{30,}$/', $old['token'] ?? '') && ($old['admin_id'] ?? '') === '';

if (file_exists($file) && !$ready && strtolower($ask("config.php allaqachon bor. Token va ID yangilansinmi? (ha/yoq): ")) !== 'ha') {
    exit("O'zgarmadi.\n");
}

while (true) {
    $token = $ready ? $old['token'] : $ask("\n1) @BotFather bergan tokenni qo'ying (o'ng tugma) va Enter bosing:\n> ");
    $ready = false; // qabul qilinmasa, keyingi safar so'raymiz
    if (!preg_match('/^\d{6,}:[A-Za-z0-9_-]{30,}$/', $token)) {
        echo "Bu tokenga o'xshamaydi. U 1234567890:AAH... ko'rinishida bo'ladi.\n";
        continue;
    }
    $other = dirname(__DIR__) . '/barbershop-bot/config.php';
    if (is_file($other) && str_contains((string) file_get_contents($other), $token)) {
        echo "Bu sartaroshxona botining tokeni! Quiz uchun @BotFather da yangi bot oching.\n";
        continue;
    }
    $me = (new Telegram($token))->request('getMe');
    if (!empty($me['ok'])) {
        echo "Topildi: @{$me['result']['username']}\n";
        break;
    }
    echo "Telegram bu tokenni qabul qilmadi yoki internet yo'q. Qayta urinib ko'ring.\n";
}

do {
    $id = $ask("\n2) Telegram ID raqamingiz (faqat raqam) va Enter:\n> ");
} while (!preg_match('/^\d{5,15}$/', $id) && print("Faqat raqam bo'lsin, masalan 123456789.\n"));

// Boshqa sozlamalar (AI kaliti va hokazo) joyida qoladi
$text = file_get_contents(file_exists($file) ? $file : __DIR__ . '/config.example.php');
$text = preg_replace("/^(\s*'token'\s*=>\s*)'[^']*'/m", "\${1}'{$token}'", $text, 1, $a);
$text = preg_replace("/^(\s*'admin_id'\s*=>\s*)'[^']*'/m", "\${1}'{$id}'", $text, 1, $b);
if ($a + $b !== 2 || file_put_contents($file, $text) === false) {
    exit("config.php yozilmadi. Uni qo'lda to'ldiring.\n");
}
echo "\nTayyor! Bot yoqilmoqda...\n";
exit(10); // sozlash.bat shu kodni ko'rsa, botni yoqadi

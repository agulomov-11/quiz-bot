<?php
// Hamma kirish nuqtalari (bot.php, api.php, worker.php, testlar) shu yerdan boshlaydi
foreach (['Telegram', 'InitData', 'Database', 'Questions', 'FileImport', 'AiMaker', 'Library', 'Misol', 'PageApi', 'Report', 'QuizBot'] as $file) {
    require __DIR__ . "/{$file}.php";
}

<?php
// Bu faylni "config.php" nomi bilan nusxa qiling va o'z ma'lumotlaringizni yozing.
return [
    // @BotFather dan olingan token (/newbot buyrug'i)
    'token' => 'BU_YERGA_TOKENNI_YOZING',

    // Bot egasining (sizning) Telegram ID raqamingiz. Bilish uchun botga /myid deb yozing.
    // Boshqa o'qituvchilarni bu yerga yozmang: ularni sahifadagi «O'qituvchilar» bo'limidan taklif qilasiz.
    'admin_id' => '',

    'timezone' => 'Asia/Tashkent',

    // AI test tuzishi uchun kalit: https://platform.claude.com -> API keys (pullik).
    // Bo'sh qolsa, qolgan hamma narsa ishlayveradi, faqat "AI tuzsin" chiqmaydi.
    'ai_key'     => '',
    'ai_model'   => 'claude-opus-5-6',
    // Xarajat chegarasi: bir kunda nechta AI test tuzish mumkin
    'ai_per_day'     => 20, // hamma o'qituvchi birga
    'ai_per_teacher' => 5,  // taklif qilingan bitta o'qituvchi

    // 3 kundan beri kirmagan bolaga kechqurun (17:00-20:00) bitta eslatma. O'chirish: false
    'reminders' => true,

    // Faqat serverda: sahifaning doimiy manzili (https://...). Kompyuterda bo'sh qolsin, tunnel o'zi topadi.
    'webapp_url' => '',

    // true: hozirgi sahifa manzili GitHub'dagi "manzil" tarmog'iga yozib turiladi, BotFather'ga qo'yilgan doimiy sahifa
    // (docs/, GitHub Pages) shuni o'qiydi. Kompyuterda git shu repoga yoza olishi kerak.
    'publish_address' => false,
];

# 🎈 Quiz bot (PHP)

Telegram bot: bolalar testni Telegram ichida ochiladigan sahifada yechadi va yulduzcha yig'adi.
O'qituvchi test tuzadi (fayldan yoki AI bilan), o'z sinfidagi bolalar ro'yxati va natijalarini ko'radi.

## Ishga tushirish (Windows, XAMPP)
1. @BotFather → `/newbot` → tokenni oling. **Yangi bot oching**, boshqa ishlab turgan botning tokenini qo'ymang.
2. `sozlash.bat` ni ikki marta bosing: token va Telegram ID ni so'raydi, `config.php` ni o'zi yozadi va botni yoqadi.
   ID ni bilmasangiz, @userinfobot ga yozing. Qo'lda qilish: `config.example.php` ni `config.php` ga nusxalab to'ldiring.
3. `cloudflared.exe` kerak: yonidagi `barbershop-bot` papkasida bo'lsa, o'zi topadi.
   Bo'lmasa [yuklab](https://github.com/cloudflare/cloudflared/releases), `data/bin/cloudflared.exe` ga qo'ying.
4. Bir daqiqada chatda «Ochish» tugmasi chiqadi. Keyingi safar faqat `start-bot.bat` ni oching.

Kompyuter yonganda o'zi yoqilishi uchun: `deploy/windows/enable-autostart.ps1`.

**Chatlar ro'yxatida «Ochish» tugmasi** (BotFather → Mini App): unga doimiy manzil kerak, tunnelniki esa har safar o'zgaradi.
GitHub'da Settings → Pages → `main` / `docs` ni yoqing, `config.php` da `publish_address` ni `true` qiling va BotFather'ga
`https://<egasi>.github.io/<repo>/` ni yozing. Bot faqat sahifa manzilini `manzil` tarmog'iga yuklab turadi (`publish.php`).

**AI** (ixtiyoriy, pullik): kalitni https://platform.claude.com dan olib, `ai_key` ga yozing.
`vendor/` papkasi bo'lmasa, avval `composer install` ni bajaring. Qolgan hamma narsa usiz ham ishlaydi.

## Sinflar va o'qituvchilar
- **Bot egasi** (`admin_id`) o'zi ham o'qituvchi. Birinchi marta ochganda unga bitta sinf tayyor turadi.
- **Bolalar** sinf havolasi yoki 6 belgili kod orqali kiradi: «Bolalar» → «Sinf havolasini ulashish». Havolasiz kirgan odam hech narsa ko'rmaydi.
- **Yangi o'qituvchi:** sinf nomini bosing → «O'qituvchilar» → «O'qituvchi taklif qilish». Havola 7 kun va faqat bir kishi uchun ishlaydi.
- Har o'qituvchi faqat o'z sinflarini ko'radi. Bot egasi boshqalarda nechta sinf va bola borligini ko'radi, ismlar va natijalarni emas.
- AI hisobidan pul egasidan ketadi, shuning uchun taklif qilingan o'qituvchiga kunlik chegara bor (`ai_per_teacher`).

## Tayyor testlar, ballar
- **Tayyor testlar:** `kitoblar/` papkasidagi 1-sinf matematika testlari (ko'paytirish va bo'lish 2-sinf papkasida). Ilovada matematika bo'limlarga ajraladi: Sonlar, Qo'shish, Ayirish va boshqalar. «📚 Tayyor testlar» → «1 sinf matematika: hammasini qo'shish». Ular yopiq
  qo'shiladi, mavzu o'tilgach, testni ochib «Bolalarga ochish» ni bosasiz.
- **Ball:** bitta to'g'ri javob 1 ball, har testdan eng yaxshi natija olinadi. O'quv yili 1-sentabrdan. «Bolalar» bo'limida har bolaning
  bali, ustiga bossangiz oylar bo'yicha va har bir testi ko'rinadi. Bola faqat o'z balini ko'radi.

## Har kungi mashq
- **Kunlik topshiriq:** har kuni yangi 10 ta savol, sinfda hammaga bir xil: 3 ta yangi misol, qolgani ochiq testlardan. To'g'ri javob ballga qo'shiladi.
- **Misollar:** ilova o'zi tuzadi (`src/Misol.php`), tugamaydi. 7 ta mavzu, 3 ta daraja. 10 tadan 9 ta to'g'ri bo'lsa daraja oshadi, 5 ta va kam bo'lsa tushadi. Ball bermaydi.
- **Xatolarim:** bolaning oxirgi javobi xato bo'lgan savollar. To'g'ri yechilgani ro'yxatdan chiqadi. Ball bermaydi.
- **Haftalik natija:** bolaning «Men» bo'limida. Ota-ona shu yerdan ko'radi: nechta test, necha kun mashq qilgan, fanlar bo'yicha foiz va takrorlash kerak bo'lgan mavzular.

## Haftalik musobaqa va yangilanadigan savollar
- **Musobaqa:** dushanbadan yakshanbagacha, har sinfda alohida. Har testdan haftadagi eng yaxshi natija va kunlik topshiriq hisoblanadi. Birinchi 3 o'rin va «Eng tirishqoq» (eng ko'p kun, kamida 3 kun) medal oladi, g'oliblar `winners` jadvalida saqlanadi.
- **Qayta yechish:** birinchi safar testning o'z savollari chiqadi. Keyingi safar misollarning sonlari almashadi (`Misol::like`), qolgan savollar shu bo'limdan, bola ko'rmaganlari oldin (`PageApi::renew`).

## Savollar fayli
Word (.docx) va TXT:
```
1. Qaysi biri meva?
A) Sabzi
B) Olma
C) Kartoshka
Javob: B
```
To'g'ri javobni boshqacha ham belgilasa bo'ladi: `*B) Olma`, `B) Olma +`, Word'da faqat shu variantni qalin qilish,
yoki oxirida `Javoblar: 1-B, 2-A`. HEMIS ko'rinishi (`====`, `++++`, `#`) ham o'qiladi.

Excel va CSV: `Savol | A | B | C | To'g'ri javob` ustunlari.

Javobi topilmagan savollar sahifada sariq ramka bilan ko'rinadi, uni bosib belgilaysiz.

## Tuzilma
| Fayl | Vazifasi |
|---|---|
| `bot.php`, `src/QuizBot.php` | Chat: «Ochish» tugmasi, o'qituvchi yuborgan fayl |
| `api.php`, `src/PageApi.php`, `src/InitData.php` | Sahifa so'rovlari, Telegram imzosi va ruxsatlar |
| `page/index.html` | Sahifa (Telegram Mini App): bola va o'qituvchi qismi |
| `docs/index.html`, `publish.php` | Doimiy manzil: hozirgi sahifani topib ochadi |
| `src/FileImport.php`, `src/Questions.php` | Fayldan savol ajratish va tekshirish |
| `src/Misol.php` | Misol tuzadi: mashq va kunlik topshiriq uchun |
| `worker.php`, `src/AiMaker.php` | AI test va hamma bolaga xabar, alohida jarayonda |
| `src/Report.php` | «Men» bo'limidagi haftalik natija |
| `src/Database.php` | SQLite (`data/quiz.sqlite`), har kuni nusxasi `data/backup/` da |

Testlar: `php tests/run.php` (haqiqiy bot, baza va AI hisobiga tegmaydi).

## Server
Bot Ubuntu serverda ishlaydi: papkasi `/opt/quiz-bot`, bot `quizbot` xizmati, sahifa Caddy va PHP-FPM orqali (https://95-217-239-52.sslip.io). Yangi server: `deploy/server/setup.sh`, keyin `config.php`, `data/quiz.sqlite` va `page/ovoz/*.mp3` ko'chiriladi.

- Yangilash: `cd /opt/quiz-bot && git pull --ff-only && chgrp -R quizbot . && systemctl restart quizbot`
- Holati: `systemctl status quizbot`, xatolar: `journalctl -u quizbot -n 50` va `data/api.log`
- Bazaning kunlik nusxasi: `data/backup/` (oxirgi 14 tasi)
- Token bitta joyda ishlaydi: server yoniq paytda bot kompyuterda yoqilmasin (`data/serverda.txt` shuni to'sadi).

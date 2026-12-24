# Loyiha haqida: yordamchi uchun

Bolalar uchun Telegram quiz bot (PHP 8.2, SQLite). Egasi o'zbekcha (lotin) yozadi. Javoblar oddiy va qisqa bo'lsin.
Tuzilma va ishga tushirish: `README.md`.

## Qoidalar
- Har o'zgarishdan keyin `php tests/run.php` ni ishga tushiring, yangi imkoniyatga tekshiruv qo'shing.
- `config.php` (token, AI kaliti) va `data/` (bolalar ismi va natijalari) hech qachon GitHub'ga va chatga chiqmaydi.
- Bola faqat o'z natijasini va o'z sinflarining testlarini ko'radi. Reytingda faqat o'z sinfidagilarning ismi va bali chiqadi (ID va xatolar emas). O'qituvchi faqat o'z sinflarini: yangi amal `PageApi::ownClass()` yoki
  `ownTest()` dan (faqat ko'rish bo'lsa, `seeClass()`/`seeTest()` dan) o'tsin va testdagi "begona o'qituvchi" ro'yxatiga qo'shilsin. AI ga bolalar ma'lumoti yuborilmaydi.
- To'g'ri javob sahifaga bola javob bergandan keyingina yuboriladi (`PageApi::start` da yo'q).
- Cheklovlar (kunlik AI soni, javobni bir marta yozish) yozuv bilan bitta qulf ichida: `Database::locked()`.
- Fanlar: `PageApi::SUBJECTS`. Tayyor testning fani papkasidan yoki fayldagi «Fan:» qatoridan olinadi, fayl ko'chirilmaydi.
- `php -S` bir vaqtda bitta so'rovni bajaradi: uzoq ish `api.php` da qilinmaydi, `jobs` orqali `worker.php` ga beriladi.
- Ingliz tili ovozlari: `page/ovoz/royxat.txt` ga matn qo'shib, `deploy/windows/make-voices.ps1` ni ishga tushiring. Ovozi bor matn yonida 🔊 o'zi chiqadi (`PageApi::sound`). mp3 fayllar GitHub'ga yuklanmaydi, yangi kompyuterda shu skript qayta yaratadi.
- `.ps1` fayllar faqat ASCII: Windows PowerShell 5.1 boshqasini noto'g'ri o'qiydi.
- Port 8788, tunnel nomi `QuizTunnel`: yonidagi barbershop-bot (8787) bilan to'qnashmasin.
- Savol matni: «kim» faqat odamga, hayvon va narsaga «nima» yoki «qaysi». Uch va undan ko'p narsa solishtirilsa «eng» yoziladi. Savol to'liq gap bo'lsin.
- `kitoblar/` dagi tuzatish sinflardagi nusxalarga bot qayta yoqilganda o'tadi (`Database::refreshReady`), o'qituvchi tahrirlaganiga tegmaydi.
- `kitoblar/` dagi testni o'zgartirsangiz, `php kitoblar/tekshir.php` ni ishga tushiring. Fayl nomini o'zgartirmang (`tests.source` shunga bog'langan).
  Darsliklarning o'zi (`kitob/`) GitHub'ga chiqmaydi: mualliflik huquqi bor.

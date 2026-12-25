# 📚 Kitoblar

Boshlang'ich ta'lim: darsliklar va ulardan tuzilgan testlar.

```
kitoblar/
  1-sinf/ ... 4-sinf/
    matematika/
    ona-tili-va-oqish/
    tabiiy-fanlar/
    tarbiya/
    ingliz-tili/
      kitob/     darslik fayllari (GitHub'ga yuklanmaydi)
      testlar/   botga tayyor testlar: 01-mavzu-nomi.txt, 02-...
```

- Bitta mavzu bitta fayl, raqami kitobdagi tartib bo'yicha.
- Faylning birinchi qatori `Mavzu: ...` botda test nomi, ikkinchisi `Bo'lim: ...` ro'yxatdagi bo'limi. Matematikada tartib shu nomdagi raqam bo'yicha (1 va 2-sinf papkasida umumiy, takrorlanmaydi), fayl raqami emas.
- Savollar osondan qiyinga boradi: bot tartibini o'zgartirmaydi, faqat variantlarni aralashtiradi.
- Shu yerdagi hamma test botda o'qituvchining «📚 Tayyor testlar» ro'yxatida o'zi chiqadi.
- Fayl nomini keyin o'zgartirmang: bot uni qaysi sinfga qo'shilganini shu nom bilan eslab qoladi.
- Tekshirish: `php kitoblar/tekshir.php` (misollarning javobini ham qayta hisoblaydi).

1-sinf matematika mavzulari amaldagi darslikning (I. V. Repyova, 1-qism 2023, 2-qism 2026) mundarijasi va mashq daftariga qarab tuzilgan,
2019 va 2021-yilgi darsliklar bilan solishtirilgan. 49-58-fayllar 4 qismli nashrning (2023-2024) 3 va 4-qismi mundarijasidan. Savollar o'zimizniki. Ko'paytirish va bo'lish 1-sinf darsliklarida yo'q, ular 2-sinf papkasida.

1-sinf ona tili testlari amaldagi darsliklar mundarijasi bo'yicha: Ona tili (D. Yuldasheva, 2 qism, 2023) va O'qish savodxonligi (U. Aydarova, N. Azizova, 2 qism, 2023). Matnlar o'zimizniki, tartib nomdagi raqam bo'yicha.

1-sinf ingliz tili testlari "Guess What! 1" darsligi (Cambridge, 2021) mundarijasi bo'yicha: Hello! va 8 ta unit. Savollar o'zimizniki, tartib nomdagi raqam bo'yicha. Yangi inglizcha matn qo'shilsa, `page/ovoz/royxat.txt` ga ham yozing.

2-sinf testlari shu yilgi darsliklar mundarijasi bo'yicha: Matematika (4 qism, 2026), Ona tili va O'qish savodxonligi, "Guess What! 2" (Cambridge). Savollar o'zimizniki, 1-sinfdagidan qiyinroq. Ular alohida «2-sinf» sinfiga qo'shiladi, kuchli bolalar Statistika sahifasidan taklif qilinadi.

Alifbodagi harflar soni
so'ralmaydi: 2027-yil 22-apreldan yangi alifbo (Ö, Ğ, Ş, Ç) kuchga kiradi.

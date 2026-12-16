# Afrodit's Bouquet

Gül mağazasının saytı və idarəetmə paneli (Laravel 13).

- **Sayt:** üstdə telefon zolağı, üç xətli düymə ilə açılan şəkilli kateqoriya menyusu, slayderli ana səhifə, kataloq (kateqoriya, axtarış, sıralama), məhsul səhifəsi, səbət və sifariş forması, sifarişin təsdiq ekranı; telefonda aşağıda sabit panel (Əsas · Kataloq · Səbət · WhatsApp).
- **İlk sifariş endirimi:** Parametrlərdən aktivləşdirilir (faiz və minimum məbləğ). Müştərinin nömrəsi ilə ləğv edilməmiş sifariş yoxdursa, endirim səbətdə görünür və serverdə yenidən hesablanaraq sifarişə yazılır.
- **Admin panel** (`/admin`): sifarişlər, məhsullar, kateqoriyalar, müştərilər (CRM), xüsusi günlər, bayram kampaniyaları, WhatsApp, parametrlər.
- **CRM:** hər sifariş telefon nömrəsinə görə müştəriyə bağlanır; müştəri profili (sifarişlər, xüsusi günlər, razılıqlar, qeydlər, WhatsApp mesajları, fəaliyyət tarixçəsi); WhatsApp razılıqları sübutla saxlanılır.
- **Bayram kampaniyaları:** bayram (8 Mart, Novruz…), şablon, auditoriya və saat seçilir; administrator aktivləşdirəndən sonra sistem hər il özü göndərir. Hər müştəriyə hər kampaniyanın hər illik icrası üçün bir mesaj.
- **Xüsusi gün xatırlatmaları:** müştərinin qeyd olunmuş günündən N gün əvvəl WhatsApp mesajı — ildə bir dəfə, yalnız razılığı olanlara.
- **Rollar:** sahibkar, administrator, menecer, operator — kimin nə edə biləcəyi `config/permissions.php`-dədir və serverdə yoxlanılır. Kampaniya qaralamalarını menecer hazırlayır, aktivləşdirmək və göndərmək administrator və sahibkarındır.

Telefon, WhatsApp, Instagram, ünvan, iş saatları və çatdırılma şərtləri koda yazılmayıb: admin paneldə **Parametrlər** səhifəsindən daxil edilir. Boş qalan məlumat saytda heç yerdə görünmür.

## Tələblər

- PHP **8.4.1** və ya daha yeni (həm sayt, həm terminal üçün)
- MySQL 8 / MariaDB 10.6+
- PHP genişlənmələri: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd` və ya `imagick` (şəkillər WEBP-yə çevrilir)
- Node.js **lazım deyil**: saytın CSS/JS faylları hazır yığılmış halda `public/build`-dədir.

## Quraşdırma (cPanel)

1. **Yeni verilənlər bazası** yaradın (cPanel → MySQL Databases): baza + istifadəçi, istifadəçiyə bütün hüquqları verin. Köhnə mağazanın bazasından istifadə etməyin.
2. Hər iki zip-i serverdə **yeni, boş qovluğa** açın (məs. `/home/İSTİFADƏÇİ/afrodits-bouquet`). Vendor zip-i eyni qovluğa açılır və `vendor/` qovluğunu yaradır.
3. Domenin **Document Root**-unu həmin qovluğun içindəki `public` qovluğuna yönləndirin (cPanel → Domains).
4. `.env.example` faylının surətini `.env` adı ilə yaradın və doldurun: `APP_URL`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`. Canlı saytda `APP_ENV=production`, `APP_DEBUG=false` olmalıdır.
5. cPanel → **Terminal**:

   ```bash
   cd ~/afrodits-bouquet
   php -v                         # 8.4 olmalıdır
   php artisan key:generate
   php artisan migrate --force
   php artisan db:seed --force    # yalnız xüsusi gün növlərini əlavə edir
   php artisan admin:create       # ilk hesab sahibkar olur; şifrə gizli daxil edilir
   php artisan storage:link
   php artisan optimize
   ```

   Terminaldakı `php` 8.4 deyilsə, tam yolu yazın, məs. `/opt/cpanel/ea-php84/root/usr/bin/php artisan ...`.

6. cPanel → **Cron Jobs**, hər dəqiqə (bu bir sətir bütün avtomatik işləri aparır):

   ```
   * * * * * cd /home/İSTİFADƏÇİ/afrodits-bouquet && /opt/cpanel/ea-php84/root/usr/bin/php artisan schedule:run >> /dev/null 2>&1
   ```

   Sətirdəki `php` 8.4 olmalıdır (yuxarıdakı tam yol ən etibarlı variantdır). Daimi işləyən queue worker **lazım deyil**: növbə hər dəqiqə ən çox 50 saniyə işləyib dayanır, ona görə shared hostinq kifayətdir.

   Dəqiqəlik tapşırıqlar: kampaniya icralarının başladılması, mesajların növbəyə verilməsi, növbənin emalı. Hər 10 dəqiqə: kampaniyaların planlanması. Hər 30 dəqiqə: xatırlatmalar. Hər 5 dəqiqə: vaxtı keçmiş mesajlar və gecikmiş WhatsApp statusları. Gecə (Bakı vaxtı): xüsusi günlərin növbəti tarixi (00:05), müştəri statistikası (03:00), köhnə qeydlərin təmizlənməsi (04:00).

   Cron işləyirmi — **WhatsApp → İnteqrasiya** səhifəsində «Son cron» sətrindən görünür.

7. `/admin/login` → daxil olun → **Parametrlər**-də əlaqə və çatdırılma məlumatlarını yazın (telefon saytın yuxarısında görünür), istəsəniz **İlk sifariş endirimi**ni aktivləşdirin → **Kateqoriyalar** (hər kateqoriyaya şəkil əlavə edin) → **Məhsullar**.

## WhatsApp mesajlarını qoşmaq (istəyə görə)

Mağaza WhatsApp olmadan da tam işləyir: kampaniyalar yaradılır və planlanır, lakin heç nə göndərilmir və heç bir mesaj «göndərilmiş» kimi yazılmır. Göndəriş üçün rəsmi **WhatsApp Business Platform (Cloud API)** lazımdır.

Nə lazımdır: `business.facebook.com`-da biznes portfeli, WhatsApp Business hesabı və ayrıca telefon nömrəsi (şəxsi WhatsApp-da işlənməyən); biznesin təsdiqi (business verification) və ödəniş üsulu; `developers.facebook.com`-da WhatsApp məhsulu olan tətbiq.

1. **WhatsApp → İnteqrasiya** səhifəsini açın və Phone number ID, WhatsApp Business Account ID, access token (System User-in daimi tokeni), App Secret, App ID sahələrini doldurun. Məlumatlar `APP_KEY` ilə şifrələnmiş saxlanılır və panelə yalnız son 4 simvolu qaytarılır.
2. «Bağlantını yoxla» → uğurlu olanda «Göndərişi aktiv et».
3. Webhook: həmin səhifədəki **Callback URL**-i və «Verify token yarat» düyməsi ilə alınan tokeni Meta tətbiqinə yazın, `messages`, `user_preferences` və `message_template_status_update` sahələrinə abunə olun. Hər sorğunun imzası App Secret ilə yoxlanılır.
4. **Şablonlar** bölməsində mesaj şablonunu yazın, hər dəyişənin mənbəyini seçin və «Meta-ya göndər». Meta təsdiqləməmiş şablonla göndəriş olmur.
5. Test nömrənizi İnteqrasiya səhifəsinə yazın və kampaniya səhifəsindən test mesajı göndərin.

Meta-nın limitləri nəzərə alınıb: yeni hesab üçün 24 saatda 250 alıcı (panelə yazılır və artırıla bilər), dəqiqəlik sürət, alıcının imtinası (STOP, «Reklamları dayandır» düyməsi, WhatsApp ayarları) — hamısı razılıq tarixçəsinə sübutla yazılır və göndəriş dayandırılır.

`php artisan storage:link` işləməsə (bəzi hostinqlərdə symlink qadağandır), şəkillər yenə görünür: sayt onları `/storage/...` ünvanı ilə özü verir. `php artisan storage:fix-link` səhv yaranmış `public/storage`-i düzəldir.

## Faydalı əmrlər

| Əmr | Nə edir |
| --- | --- |
| `php artisan admin:create --role=manager` | yeni admin (rollar: `owner`, `admin`, `manager`, `receptionist`) |
| `php artisan admin:set-role email@... admin` | adminin rolunu dəyişir (son sahibkarı rolsuz qoymur) |
| `php artisan crm:recalculate-customer-stats` | müştəri statistikasını sifarişlərdən yenidən hesablayır |
| `php artisan whatsapp:check` | WhatsApp bağlantısını yoxlayır (nömrə və biznes hesabı Meta-dan oxunur) |
| `php artisan campaigns:plan` | aktiv kampaniyalar üçün bayramın növbəti tarixinə icra planlayır |
| `php artisan campaigns:launch-due` | vaxtı çatan icraları başladır, bayramı keçənləri bağlayır |
| `php artisan reminders:plan` | yaxın 24 saatın xüsusi gün xatırlatmalarını növbəyə qoyur |
| `php artisan messages:dispatch` | növbədəki mesajları limitlər daxilində göndərişə verir |
| `php artisan messages:expire` | vaxtı keçmiş və yarımçıq mesajları bağlayır, gecikmiş statusları emal edir |
| `php artisan products:diagnose-images` | məhsul şəkillərinin hansı ünvana açıldığını göstərir |
| `php artisan optimize:clear` | keşləri təmizləyir (`.env` dəyişəndən sonra) |

## Testlər

```bash
php artisan test
```

Testlər yalnız yaddaşdakı müvəqqəti SQLite bazasında işləyir (`phpunit.xml`); başqa bazaya qoşulsalar, dərhal dayanırlar və mağazanın bazasına toxunmurlar.

## Dizaynı dəyişmək (yalnız developer üçün)

Saytın stilləri `resources/css/store.css`, skriptləri `resources/js/`-dədir. Dəyişiklikdən sonra `npm install && npm run build` işlədin və `public/build` qovluğunu yükləyin. Admin panelin stilləri `public/css/admin.css` və `public/css/crm.css`-dədir (yığma tələb etmir).

## Növbəti mərhələlər

- Bank kartı ilə onlayn ödəniş (bankın e-ticarət xidməti qoşulanda).

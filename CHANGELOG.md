# Dəyişikliklər

## 2026-10-22 (ikinci buraxılış) — MariaDB-də miqrasiya düzəlişi

- **Düzəliş:** `campaign_runs` cədvəli MariaDB və MySQL 5.7-də (Laragon, XAMPP, bir çox shared hostinq) yaradılmırdı — «Invalid default value for 'deadline_at'» xətası miqrasiyanı yarıda dayandırırdı, ondan sonrakı cədvəllər (xatırlatma qaydaları, mesajlar, webhook jurnalı) heç yaranmırdı. İki tarix sütunu artıq `nullable` yazılır; serverdən asılı olmayaraq eyni cür yaranır. Düzəlişdən sonra sadəcə `php artisan migrate --force` işlətmək kifayətdir — əvvəl yaranmış cədvəllərə toxunulmur.
- **Panel yarımçıq bazada da açılır:** cədvəl yoxdursa, «Bu gün» səhifəsi xəta verməyib aydın xəbərdarlıq göstərir: «Verilənlər bazası tam qurulmayıb — `php artisan migrate --force` işlədin».
- **Yeni test:** heç bir miqrasiyada `nullable` olmayan `timestamp` sütunu qalmasın (bu səhv bir daha təkrarlanmasın deyə).

## 2026-10-22 — Yeni sayt görünüşü, ilk sifariş endirimi və kateqoriya şəkilləri

Quraşdırma: `php artisan migrate --force`, sonra `php artisan optimize`.

- **Üstdə telefon:** saytın ən yuxarısında telefon nömrəsi, iş saatları, ünvan, WhatsApp və Instagram zolağı. Telefon Parametrlərdə yazılmayıbsa, zolaq ümumiyyətlə görünmür. Telefonda nömrə başlıqda ayrıca düymə kimi də var.
- **Üç xətli menyu düyməsi:** başlıqdakı «≡ Kateqoriyalar» düyməsi şəkilli kateqoriya siyahısını açır (kompüterdə açılan panel, telefonda aşağıdan qalxan vərəq). Köhnə yan menyu silindi.
- **Kateqoriya şəkilləri:** kateqoriya əlavə edərkən və ya düzəldərkən şəkil yüklənir (JPG/PNG/WEBP, sistem WEBP-ə çevirir), saytda kateqoriya kartlarında və menyuda görünür. Şəkli silmək də olur; kateqoriya silinəndə şəkli də silinir.
- **Ana səhifə Queen's quruluşunda:** slayderli hero (ox, nöqtə və sürüşdürmə ilə; seçilmiş məhsulların şəkilləri), üç sütunlu zolaq (çatdırılma · iş saatları · WhatsApp — yalnız Parametrlərdə yazılanlar), endirim banneri, şəkilli kateqoriyalar, məhsullar, «Üç sadə addım», xüsusi günlər, WhatsApp bölməsi və əlaqə.
- **Telefonda aşağıda sabit panel:** Əsas · Kataloq · Səbət · WhatsApp.
- **İlk sifariş endirimi (işlək):** Parametrlər → «İlk sifariş endirimi» — aktivlik, faiz və minimum məbləğ. Müştəri nömrəsini yazan kimi səbətdə endirim sətri görünür; server sifariş yaradılarkən endirimi öz məlumatına görə yenidən hesablayır (brauzerin yazdığına inanmır) və sifarişə yazır. Ləğv edilmiş sifariş «ilk sifariş» hüququnu yandırmır; çatdırılma haqqı məhsulların cəminə görə hesablanır. Sifariş səhifəsində və admin panelində endirim ayrıca sətirdir.
- **Təhlükəsizlik:** endirim yoxlaması `POST /api/first-order-discount` ilə olur — nömrə yalnız sorğunun gövdəsində gedir, cavab yalnız «hə/yox» və faizdir, dəqiqədə 20 sorğu limiti var.
- **Testlər:** 189 test (əvvəl 173) — endirim, kateqoriya şəkilləri, yeni başlıq və slayder.

## 2026-10-13 — Avtomatik bayram kampaniyaları və WhatsApp inteqrasiyası

Quraşdırma: `php artisan migrate --force`, sonra `php artisan optimize`. Cron sətri dəyişib — README.md → «Quraşdırma (cPanel)», 6-cı bənd. WhatsApp qoşulmayana qədər hər şey əvvəlki kimi işləyir: kampaniyalar yaradılır və planlanır, **heç bir mesaj göndərilmir və heç biri göndərilmiş kimi yazılmır**.

- **Bayram kampaniyaları (yeni bölmə):** bayram, şablon, mətn, şəkil, məhsul və ya link, bayramdan neçə gün əvvəl, saat (Bakı vaxtı), hər il təkrar və auditoriya seçilir. Kampaniya qaralama kimi yaranır; yalnız administrator və ya sahibkar aktivləşdirir. Siyahı, status filtrləri, önizləmə, uyğun müştəri sayı, növbəti göndəriş vaxtı, göndəriş tarixçəsi, hər icranın səhifəsi (hər alıcının real statusu), dayandır / davam et / ləğv et.
- **Auditoriyalar:** kampaniya razılığı olan bütün müştərilər; müəyyən tarix aralığında sifariş edənlər; əvvəllər həmin bayram üçün sifariş edənlər; adminin seçdiyi müştəri qrupu. Müştərinin neçə sifarişi olsa da, hər kampaniyanın hər illik icrasında ona bir mesaj düşür.
- **Bayramlar (yeni bölmə):** 8 Mart, 14 Fevral, 23 Fevral, 31 Dekabr, Novruz, Ramazan, Qurban — bir kliklə, **deaktiv halda** əlavə olunan təkliflər (heç biri özü-özünə yaranmır). Tarixi hər il dəyişən bayramların tarixi hər il üçün əl ilə yazılır; tarix dəyişəndə başlamamış icralar yenidən planlanır.
- **Xüsusi gün xatırlatmaları (yeni bölmə):** «filan növ gündən N gün əvvəl, saat HH:MM, bu şablonla» qaydası. Hər xüsusi günə ildə bir xatırlatma, yalnız xatırlatma razılığı olanlara. Növ üçün qayda ümumi qaydadan üstündür.
- **WhatsApp İnteqrasiyası (yeni bölmə):** rəsmi WhatsApp Business Platform (Cloud API). Phone number ID, WABA ID, access token, App Secret, App ID — `APP_KEY` ilə şifrələnir, panelə yalnız son 4 simvolu qayıdır, frontend-ə heç vaxt düşmür. «Bağlantını yoxla» uğurlu olmadan göndərişi aktiv etmək olmur. Webhook ünvanı, verify token, dəqiqəlik sürət, 24 saatlıq limit, tezlik limiti və test nömrələri buradadır; «Son cron» sətri cron-un işləyib-işləmədiyini göstərir.
- **Şablonlar (yeni bölmə):** Meta-nın təsdiqlədiyi şablonlar — yazmaq, dəyişənlərin mənbəyini seçmək (müştərinin adı, bayramın adı, kampaniya mətni, link, münasibət, neçə gün qalıb…), Meta-ya göndərmək, WhatsApp Manager-dəki şablonları panelə çəkmək. Təsdiqlənməmiş şablonla nə kampaniya aktivləşir, nə mesaj gedir.
- **Göndəriş mexanizmi:** bir cron sətri (`schedule:run`) hər şeyi aparır — planlama (10 dəq), icranın başladılması və mesajların növbəyə verilməsi (hər dəqiqə), növbənin emalı (hər dəqiqə, ən çox 50 saniyə). **Daimi işləyən queue worker və VPS lazım deyil.** Təkrar göndəriş mümkün deyil: hər mesajın unikal açarı var (`run:{icra}:customer:{müştəri}`, `event:{gün}:{tarix}`) və «növbədə → göndərilir» keçidi tək SQL əmri ilə olur.
- **Xətalar Meta-nın kodlarına görə:** müvəqqəti xətalar 1, 5 və 15 dəqiqə sonra təkrarlanır; alıcı imtina edibsə (131050) razılığı sübutla geri götürülür; alıcıya limit (131049, 131056) və çatmayan nömrə (131026) təkrarlanmır; şablon xətasında icra dayandırılır; token və hesab xətasında (190, 368, 131031, 131048) bütün göndəriş dayanır və panel xəbərdarlıq verir. Meta-nın real cavabı saxlanılır; göndərişi yarımçıq kəsilən mesaj «naməlum» olur və avtomatik təkrarlanmır.
- **Statuslar:** webhook-dan gələn «çatdırıldı», «oxundu» və «uğursuz» tarixçəyə yazılır; status yalnız irəli gedir (gec gələn «çatdırıldı» «oxundu»-nu geri qaytarmır). Hər webhook sorğusunun imzası App Secret ilə yoxlanılır, imzasız sorğu emal olunmur; sorğular 30 gün saxlanılır.
- **Razılıq:** marketinq mesajı yalnız kampaniya razılığı olanlara gedir, razılıq göndərişdən dərhal əvvəl bir daha yoxlanılır. Müştəri «STOP» yazanda, şablonun «Reklamları dayandır» düyməsini basanda və ya WhatsApp ayarlarından söndürəndə razılıq sübutla geri götürülür; WhatsApp-dakı «resume» razılığı özü bərpa etmir. Bir müştəriyə bütün kampaniyalar üzrə 3 gündə ən çox bir marketinq mesajı (Parametrlərdən dəyişilir).
- **Müştəri profilində** «WhatsApp mesajları» paneli: nə vaxt, nə üçün, hansı statusda.
- **İcazələr:** kampaniya və bayramları menecer hazırlayır; aktivləşdirmək, dayandırmaq, ləğv etmək və test mesajı göndərmək administrator və sahibkarındır; şablonlar, xatırlatma qaydaları və inteqrasiya administrator və sahibkarındır.
- **Verilənlər bazası:** 11 yeni cədvəl — yalnız sxem, heç bir biznes sətri yaratmır, geri qaytarıla bilir.
- **Testlər:** 172 test (əvvəl 89) — göndəriş axını, xətalar, webhook, razılıq, auditoriyalar, tarixlər, icazələr, inteqrasiyasız rejim.

## 2026-10-13 — Afrodit's Bouquet: yeni sayt, admin panel və CRM ekranları

Quraşdırma: README.md → «Quraşdırma (cPanel)». Yeni, boş verilənlər bazası ilə başlayın.

- **Yeni sayt (vitrin):** ana səhifə, kataloq (kateqoriya, axtarış, qiymətə görə sıralama, səhifələmə), məhsul səhifəsi, səbət və sifariş forması, sifarişin təsdiq ekranı. Fil sümüyü fon, qara tipoqrafiya, az miqdarda tünd yaşıl; Playfair Display + Inter şriftləri saytın öz serverindən yüklənir (Azərbaycan hərfləri və ₼ işarəsi daxil). Mobil üçün ayrıca menyu.
- **Loqo:** başlıq, footer, admin panel, favicon, telefon ikonu və paylaşım şəkli (og-image) yeni loqodandır.
- **Köhnə mağazadan heç nə qalmayıb:** Queen's Flowers adı, şəkilləri, köhnə səhifələr və skriptlər, saxta statistika («1000+ məmnun müştəri»), saxta promo-kod, işləməyən «fərdi sifariş» forması, saxta rəylər və reytinqlər, köhnə çatdırılma şərtləri və əlaqə məlumatları silindi.
- **Əlaqə və çatdırılma — Parametrlər:** telefon, WhatsApp, Instagram, ünvan, iş saatları, çatdırılma haqqı, pulsuz çatdırılma həddi, çatdırılma saatları, şərtlər və saytın yuxarısındakı elan admin paneldən dəyişdirilir; boş qalan məlumat saytda göstərilmir. Hər dəyişiklik audit-ə yazılır. Bu səhifəni yalnız sahibkar və administrator görür.
- **Sifariş forması:** xüsusi gün bloku (münasibət, kim üçün, gün və ay), iki ayrı və öncədən işarələnməmiş razılıq (xatırlatma yalnız tarix yazılanda görünür), sahələrin yanında Azərbaycan dilində xəta mesajları, iki dəfə göndərmədən qorunma. Çatdırılma haqqı yalnız Parametrlərdə yazılıbsa göstərilir və hesablanır.
- **CRM ekranları:** Müştərilər (axtarış, filtrlər, statistika), müştəri profili (profil, rəqəmlər, WhatsApp razılıqları və sübutu, komanda qeydləri, xüsusi günlər, sifarişlər, fəaliyyət tarixçəsi), yeni müştəri / redaktə (eyni nömrə ilə ikinci müştəri yaranmır), xüsusi gün əlavə et / düzəlt / təsdiqlə / arxivə göndər, «Xüsusi günlər» siyahısı (7/30/90 gün). WhatsApp qısayolu yalnız müştərinin xatırlatma razılığı olanda görünür.
- **Admin panel:** yeni dizayn və giriş səhifəsi; «Bu gün» ekranında günün rəqəmləri və yaxın 7 gündəki xüsusi günlər; sifariş siyahısında axtarış və status filtri; sifariş səhifəsində məhsullar, çatdırılma haqqı, münasibət və müştəri profilinə keçid. Saxta «Rəylər» və «Parametrlər» (heç nə saxlamayan) bölmələri, «Yeni sifariş — tezliklə» düyməsi və işləməyən qısayol ipucu silindi. Məhsul formasında saxta reytinq/rəy sahələri yoxdur.
- **İcazələr:** düymələr rola görə göstərilir (məs. operator məhsul düyməsini görmür), əlaqə nömrəsi yalnız icazəsi olanlara tam göstərilir; server hər əməliyyatı yenə yoxlayır.
- **Düzəlişlər:**
  - Məhsul şəkilləri: `public/storage` symlink-i olmayanda şəkillər 403 verirdi — Laravel-in daxili `/storage` marşrutu bizim ehtiyat marşrutu əvəz edirdi. İndi şəkillər symlink olmadan da açılır.
  - İçində məhsul olan kateqoriya silinmir (əvvəl məhsulları da silirdi); kateqoriya adı təkrarlana bilmir; ad dəyişəndə kateqoriya linki dəyişmir.
  - Sifariş silinməsi audit-ə yazılır; «bu gün» hesabları Bakı vaxtı ilədir; çatdırılma tarixi Bakı vaxtı ilə yoxlanır.
  - Admin girişindən sonra əvvəl açılmaq istənən səhifəyə qayıdılır.
  - İşləməyən `/admin/products/{id}` və `/admin/categories/{id}` səhifələri və istifadə olunmayan açıq kataloq API-ləri (`/api/products`, `/api/categories`) silindi.
- **SEO:** hər səhifənin başlığı və təsviri, Open Graph şəkli, məhsul üçün structured data, `sitemap.xml`, `robots.txt`.
- **Testlər:** 89 test (sayt, sifariş, CRM ekranları, parametrlər, icazələr).

## 2026-10-09 — CRM, 1-ci hissə: müştəri bazası (server tərəfi)

Quraşdırma: `php artisan migrate`, sonra `php artisan db:seed` (yalnız xüsusi gün növlərini əlavə edir).

- **Sxem:** 12 yeni migration — yalnız cədvəl və sütunlar, heç bir biznes sətri yaratmır: `customers`, `customer_notes`, `customer_consents`, `consent_events`, `event_types`, `customer_events`, `settings`, `audit_logs`; `admins`-ə rol və aktivlik, `orders`-ə müştəri / xüsusi gün / `subtotal` / `delivery_fee`, `order_items`-ə məhsul adı, `products`-a soft delete. Hamısı geri qaytarıla bilir (`migrate:rollback`). Mövcud adminlər sahibkar (owner) olur; mövcud sifarişlərdə `subtotal` cəmə, sətirlərdə məhsul adı cari ada bərabər doldurulur.
- **Müştəri profili:** hər sifariş telefon nömrəsinə görə bir müştəriyə bağlanır. Nömrə `+994XXXXXXXXX` formatına salınır; `050 123 45 67`, `0501234567`, `994501234567`, `+994 (50) 123-45-67` eyni müştəridir. Ad, email və ya ünvan müştəriləri birləşdirmir; fərqli adla gələn sifariş profili dəyişmir, audit-ə qeyd olunur.
- **Statistika:** sifariş sayı (ləğv olunmayanlar), tamamlanan sifarişlər və xərclənən məbləğ (yalnız tamamlananlar) hər dəfə sifarişlərdən yenidən hesablanır; gecə 03:00-da bütün müştərilər üçün yoxlanır.
- **Xüsusi gün (API):** `POST /api/orders` istəyə bağlı `occasion` və `consents` sahələrini qəbul edir. Tarix yalnız müştərinin özünün yazdığı gün/aydır — sifariş və ya çatdırılma tarixindən heç vaxt götürülmür. Tarix verilməsə, sifarişdə yalnız münasibət növü qalır. 30 fevral rədd edilir, 29 fevral uzun olmayan illərdə 28 fevral sayılır. Checkout formasında bu blok növbəti mərhələdə əlavə olunacaq.
- **Razılıqlar:** xatırlatma və marketinq razılıqları ayrıdır, heç biri öncədən işarəli deyil. Hər razılıq göstərilən dəqiq mətn, versiya, IP və brauzerlə sübut kimi saxlanılır; sübut dəyişdirilə və silinə bilmir.
- **Rollar:** sahibkar, administrator, menecer, operator (`config/permissions.php`). Məhsul və kateqoriya dəyişmək menecer və yuxarı tələb edir; qərarı server verir. Deaktiv admin daxil ola bilmir, daxil olubsa çıxarılır. Yeni əmrlər: `admin:create --role=...`, `admin:set-role {email} {rol}` (son sahibkarı rolsuz qoymur).
- **Audit log:** giriş, uğursuz giriş, sifariş, status dəyişikliyi, müştəri, xüsusi gün və razılıq əməliyyatları; yazılar dəyişdirilə və silinə bilmir, 24 aydan köhnələri avtomatik təmizlənir.
- **Sifariş tarixçəsi:** məhsul silinəndə sifariş sətirləri artıq silinmir — məhsul gizlədilir (soft delete), sətir alış anındakı məhsul adını saxlayır.
- **Çatdırılma haqqı** artıq serverdə hesablanır (`settings` → `delivery.fee`, `delivery.free_threshold`). Dəyərlər çatdırılma şərtləri verilənə qədər boşdur, ona görə sifariş cəmi əvvəlki kimidir.
- **Düzəliş:** "Alan şəxs" boş göndəriləndə sifariş artıq xəta vermir.
- **Testlər:** 65 test (telefon formatları, tarix hesablamaları, checkout → müştəri/xüsusi gün/razılıq, statistika, rollar, audit, migration geri qaytarma). MySQL 8-də migration-lar köhnə data ilə və rollback ilə yoxlanılıb.

## 2026-10-09 — P0 təhlükəsizlik düzəlişləri

- **Admin panel (stored XSS):** müştəri və məhsul məlumatları — ad, telefon, ünvan, kart mesajı, çatdırılma saatı, məhsul və kateqoriya adı — artıq HTML kimi yox, mətn kimi göstərilir. Checkout-a yazılan zərərli kod admin brauzerində işləyə bilmir. "Zəng et" düyməsi telefon mətnini yox, sifarişin ID-sini ötürür. Kart mesajındakı sətir keçidləri qorunur.
- **`/__image-check`** diaqnostik səhifəsi silindi (giriş tələb etmədən məhsul və fayl yollarını göstərirdi).
- **Admin login:** eyni email + IP üçün 5 uğursuz cəhddən sonra 60 saniyəlik kilid; bir IP-dən dəqiqədə ən çox 10 cəhd. Xəbərdarlıqlar Azərbaycan dilindədir.
- **`POST /api/orders`:** bir IP-dən dəqiqədə ən çox 10 sifariş; limit aşılanda Azərbaycan dilində 429 cavabı.
- **Seeder-lər:** `php artisan db:seed` heç bir biznes datası yaratmır. `AdminSeeder` (kodda yazılmış şifrə), `CategorySeeder` və `ProductSeeder` (demo məhsullar) silindi.
- **Yeni əmr:** `php artisan admin:create` — şifrə gizli daxil edilir (ən azı 12 simvol, hərf və rəqəm), bazada yalnız hash saxlanılır.
- **Testlər:** `tests/Feature/SecurityHardeningTest.php` (9 test). Testlər yalnız in-memory SQLite bazasında işləyir; başqa bazaya qoşulsalar, dərhal dayanırlar.

# Aquarius WordPress

Repository dedicat WordPress, separat de proiectul Astro/Laravel și de instalarea de pe hosting: https://github.com/serbanraiescu/daser_hotel_manager. Repository public creat de proprietar, cu publicarea codului autorizată. Nu conține WordPress core, baza de date, utilizatori, rezervări, facturi, configurații locale, tokenuri sau backupuri.

## Componente

- `themes/daser-aquarius-hotel`: tema proprie Daser Aquarius Hotel, fără conflict cu Aquarius/wplovin.
- `plugins/aquarius-hotel`: administrare camere, galerii, conținut. Bookingul comercial nu este încă portat.
- `plugins/aquarius-coming-soon`: landing pentru public; administratorii văd site-ul în lucru.
- `plugins/daser-aquarius-updates`: actualizări manuale din release-uri GitHub pentru cele patru componente.

Conținutul importului inițial este un punct de pornire. Datele fiscale, emailurile neconfirmate și tarifele locale au fost eliminate din acest repository. Modificările comerciale existente în WordPress nu sunt suprascrise de un update al fișierelor. Fotografiile și identitatea hotelului rămân ale titularilor lor; publicarea surselor nu acordă drepturi de reutilizare a acestora.

## Instalare și configurare update

1. Construiește ZIP-urile cu `python scripts/build.py`. Instalează individual din `dist/`; nu încărca ZIP-ul întregului repository în WordPress.
2. Activează Daser Aquarius — Actualizări. Repository-ul public `serbanraiescu/daser_hotel_manager` este preconfigurat; nu este necesar un token. Pentru alt repository, folosește **Setări → Actualizări Aquarius**.
3. Pentru repository privat, creează în contul GitHub un fine-grained personal access token limitat la acest repository, **Contents: read**, cu expirare. Introdu tokenul numai în formularul WordPress, prin HTTPS, niciodată în chat, cod, Git sau documentație. Alternativ, definește `DASER_AQUARIUS_GITHUB_TOKEN` în configurația privată a serverului. Tokenul din formular este stocat în baza WordPress fără autoload și nu se reafișează; backupurile bazei trebuie protejate.
4. Verifică **Panou → Actualizări**. Sunt oferite numai versiuni stabile `vMAJOR.MINOR.PATCH`, cu ZIP-uri de release având numele și directoarele fixe. Este necesar ca fiecare componentă să fie instalată inițial manual.
5. Tu alegi când apeși Actualizează. Updaterul dezactivează instalarea automată în fundal pentru componentele sale. Nu se face deploy pe hosting la push.

Tokenul GitHub al WordPress este doar pentru citire. Accesul local de dezvoltare/push se configurează separat prin autentificarea GitHub, fără folosirea tokenului WordPress pentru scriere. Dacă tokenul lipsește/expiră sau repository-ul nu are un release publicat, nu apare update nou. Diagnosticul conexiunii și primul update real trebuie validate după conectarea GitHub.

## Administrarea camerelor

Listele categoriilor și camerelor fizice arată fotografia, capacitatea/categoria, inventarul asociat, galeria și starea. Limitele necunoscute nu sunt deduse, iar camerele nepublicate sunt indicate separat. Formularul grupează ocuparea și suprafața, dotările și secțiunea pliabilă SEO/identificatori. Galeria are previzualizare și mutare Sus/Jos, pe lângă drag-and-drop; eliminarea unui rând nu șterge fișierul Media.

„Editează” și „Adaugă” deschid editorul dedicat Aquarius, cu taburi Prezentare, Fotografii, Dotări, Capacitate, Camere asociate (pentru categorii) și SEO. Nu necesită WooCommerce. Panoul din dreapta gestionează starea și fotografia principală. Galeriile sunt independente; alegerea fotografiei principale se face din galeria înregistrării. Descrierile HTML existente sunt păstrate, iar valorile necunoscute rămân goale.

Previzualizarea din editor este internă: arată galeria curentă și galeriile camerelor asociate pe care utilizatorul are dreptul să le editeze. Nu publică pagina, nu garantează atribuirea unei camere și nu activează rezervarea. Butonul Rezervă este inactiv aici. Selectorul public de fotografii pe website este o etapă separată.

Salvarea verifică nonce-ul, drepturile, identificatorii, fotografiile și versiunea datelor înaintea scrierii. Modificările sunt aplicate tranzacțional pe tabele InnoDB. O eroare de validare păstrează datele existente și reafișează formularul; un conflict de editare cere verificarea versiunii curente. Sunt afișate numai erori generale, fără interogări SQL sau detalii private.

Testul de salvare `tests/editor-wordpress.php` necesită runtime-ul WordPress prin `AQ_WORDPRESS_ROOT`, `AQ_TEST_DB_PASSWORD` pentru utilizatorul limitat `aquarius_test` și un director de fixture-uri `AQ_TEST_UPLOAD_DIR`. Folosește exclusiv baza `aquarius_laravel_test` la 127.0.0.1:13326 și prefixul `aq_editor_test_`; numai tabelele acelui prefix sunt create/șterse, fără a atinge tabele Laravel sau baza demo. Emailurile și HTTP extern sunt oprite. Nu configura acest test pe hosting. Previzualizările locale pot fi generate cu `AQ_EDITOR_PREVIEW_DIR`.

Verificări de integrare read-only: setează `AQ_WORDPRESS_ROOT` către o instalare izolată cu baza `aquarius_wordpress_demo` și rulează `php tests/admin-wordpress.php` cu mysqli activ. Opțional, `AQ_ADMIN_PREVIEW_DIR` generează preview-uri locale din datele demo, fără salvarea conținutului. Nu folosi această verificare pe hosting sau pe o bază cu date reale.

## Release

Toate componentele folosesc aceeași versiune de suită. Actualizează `release.json` și câmpul Version din cele patru componente, rulează testele, apoi commit/push și tag `vX.Y.Z`. Workflow-ul validează PHP, testează updaterul și construiește pachetele. La tag, publică un GitHub Release cu patru ZIP-uri și sumele SHA-256. Nu folosi arhiva automată a surselor GitHub pentru update WordPress.

Pentru verificări locale: `php tests/updater.php`, lint PHP și `python scripts/build.py`. Pentru verificarea funcțională a întregului site este necesară o instalare WordPress izolată. Automatizarea nu include configurări comerciale, rezervări, plăți sau activarea indexării.

## Lansare și revenire

Backup privat al fișierelor și bazei înaintea unui update pe hosting. Testează întâi separat, apoi actualizează manual componentele. Păstrează ZIP-urile versiunii anterioare pentru revenire; revenirea fișierelor nu anulează modificări de date efectuate de alte componente. Landingul rămâne activ până la lansarea aprobată. Golește cache-ul hostingului/CDN la activare/dezactivare; cache-ul de dinaintea WordPress poate ocoli pluginurile. Noindex nu protejează documente private din Media.

Verificările locale nu înlocuiesc primul test complet de actualizare în WordPress-ul de pe hosting.

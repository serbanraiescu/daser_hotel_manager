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

## Informații hotel — versiunea 1.4.0

În **1.4.1**, catalogul se completează automat la prima accesare administrativă după update cu facilitățile documentate Aquarius, fără dublarea sau suprascrierea înregistrărilor existente. Piscinele, cele patru saune, fitnessul, terenurile de sport și aBistro au fost reconfirmate de proprietar. **Piscina exterioară este disponibilă doar vara**. Detaliile exclusiv istorice sunt adăugate inactive pentru revizuire. Wi-Fi și minibarul își păstrează configurația existentă; noile facilități nu sunt atribuite automat camerelor și nu presupun acces gratuit. Vezi [lista și regulile importului](docs/FACILITIES_CATALOGUE.md). Testele se extind cu `AQ_TEST_FACILITIES_SEED=1`.

Meniul **Aquarius Hotel → Informații hotel** centralizează opt taburi verticale: General, Facilități, Servicii, SPA & Piscină, Restaurant, Fitness, Politici și Bibliotecă iconițe. Toate modificările formularului se salvează împreună; adăugarea/editarea unui element din catalog folosește același buton. Nu necesită WooCommerce. Schimbarea paginii fără salvare afișează avertizarea browserului.

Catalogul păstrează un UUID permanent `aqc-…`, separat de slugul editabil. Elementele au categorie/subcategorie, tip, descriere, iconiță, program, condiții, ordine, stare și regim gratuit/contra cost/la cerere. „De confirmat” păstrează necunoscutele existente. Elementele pot fi disponibile camerelor sau aplicate tuturor categoriilor; inactivarea păstrează asocierile. Nu există ștergere în interfață.

La prima accesare administrativă după instalarea codului se migrează tranzacțional dotările/serviciile și textele existente. Postările și metadatele originale rămân intacte; catalogul păstrează și un snapshot privat al surselor. Migrarea este repetabilă, iar o eroare anulează scrierile și permite reîncercarea. Importul inițial rescanează numai sursele lipsă, fără a înlocui editările catalogului. La revenirea la codul anterior rămân vizibile datele originale; editările ulterioare ale catalogului nu sunt sincronizate înapoi în textele vechi.

Tabul Dotări din editorul camerelor selectează ID-uri din catalog. Camerele fizice moștenesc categoria și păstrează selecții/excluderi proprii. După schimbarea categoriei unei camere, salvează și reîncarcă pentru actualizarea listei moștenite. Galeriile și fotografia principală nu se modifică prin migrare.

Biblioteca include 101 SVG-uri locale Lucide 1.94.0, licențele în `assets/lucide/LICENSE.txt`, filtre tematice, căutare RO/EN, dialog de previzualizare și favorite per administrator, păstrate la salvare. SVG-urile proprii se încarcă doar aici, maximum 128 KB, sunt reduse la forme vectoriale sigure și păstrate în opțiunile pluginului. Uploadul SVG general în Media nu este activat. Pe frontend nu se încarcă biblioteca: sunt incluse inline doar iconițele necesare.

`aq_catalog_export($roomId)`, `aq_catalog_room_items($roomId)` și `aq_catalog_amenity_schema($roomId)` oferă date reutilizabile pentru pagini, filtre și viitoare integrări. Ruta GET `/wp-json/aquarius/v1/hotel-info` exportă identitatea publică, secțiunile confirmate, elementele active și numai iconițele utilizate. Nu exportă snapshoturi, ID-uri interne WP, date fiscale sau valori financiare istorice. Protecțiile existente ale landingului se aplică în continuare rutelor REST. Paginile publicate ale camerelor folosesc catalogul și schema HotelRoom/amenityFeature, fără oferte sau tarife presupuse.

Testare: `AQ_TEST_CATALOG=1` extinde `tests/editor-wordpress.php` cu migrare, salvare, rollback și selecție. Fixture-urile sintetice se generează prin `AQ_EDITOR_PREVIEW_DIR`; `tests/catalog-browser.cjs` le verifică la localhost:4340 pe 1440/768/390 px, cu Playwright/Edge și axe instalate în mediul de dezvoltare. Testele nu trimit emailuri, rezervări sau plăți. Versiunea 1.4.0 include modulul și migrarea; actualizarea în WordPress este aleasă manual de administrator.

Cu `AQ_TEST_CATALOG_UPLOAD=1` se verifică suplimentar un upload multipart real printr-un server PHP temporar, accesibil exclusiv pe loopback și protejat cu un secret efemer. Folosește aceeași bază/prefix de test, se oprește înainte de curățarea fixture-ului și nu intră în ZIP. Verifică stocarea sanitizată, selectarea/favorizarea iconiței, respingerea entităților XML, a fișierelor peste 128 KB și a numelor goale după curățare. SVG-urile XML cu prefix de namespace sunt respinse explicit; formele acceptate trebuie să poată fi afișate inline în HTML.

## Prețuri și reguli — versiunea 1.5.0

**Aquarius Hotel → Prețuri și reguli** este editabil, cu cinci taburi și un singur buton de salvare: Tarife camere, Copii și adulți, Single și avans, Taxe și beneficii, Check-in / Check-out. Formularul este disponibil administratorilor. Nu este necesar WooCommerce.

Tarifele standard se introduc în lei / cameră / noapte, cu perioadă inclusivă. Tabelul citește categoriile existente după ID-urile `aq-room-01`–`aq-room-06` și numerele fizice asociate; nu creează categorii, nu schimbă ID-uri, galerii sau capacități și nu ghicește mapări PMS. Un ID duplicat blochează salvarea. Sumele goale rămân neconfigurate, iar zero înseamnă explicit gratuit. Nu sunt introduse tarife sau procente inițiale.

Intervalele pentru copii folosesc vârste împlinite 0–17 ani, limite incluse, maximum 20 de reguli și fără suprapuneri. Adăugarea/eliminarea se aplică numai la salvare. Suplimentele pentru copii și adultul suplimentar pot fi pe noapte sau o dată pe sejur. Single permite reducere procentuală sau tarif fix. Avansul permite prima noapte, procent, sumă fixă sau fără avans. Valorile introduse în opțiunile inactive sunt păstrate când schimbi modul. Taxa de stațiune are controale separate pentru mod, copii și includere, cu opțiune neconfigurată. Check-in/out folosesc HH:MM; nu se presupune că sunt în aceeași zi.

Sunt acceptate sume cu punct sau virgulă și cel mult două zecimale, fără separatori de mii/exponenți/valori negative. Conversia folosește exclusiv șiruri și întregi. În `aq_pricing`, `resort_tax_cents` rămâne întreg în bani; câmpul din interfață este în lei. Celelalte sume sunt șiruri zecimale canonice. Tarifele WordPress sunt în `room_rates`, indexate după ID-ul permanent al categoriei, cu `amount` și `currency: RON`; `starts_on`/`ends_on` definesc perioada. Înregistrările neasociate și metadatele suplimentare se păstrează. Orice tabel `rooms` importat cu ID-uri Laravel/PMS rămâne nemodificat: nu se deduc mapări între baze.

Prima salvare păstrează exact configurația anterioară în opțiunea privată `aq_pricing_editor_original`, fără autoload. Câmpurile necunoscute ale opțiunii sunt păstrate; `price_source` și identificatorii externi nu sunt editabili aici. Formularul verifică nonce, drepturi, versiunea datelor/inventarului și validează totul înainte de scriere. Salvarea este tranzacțională pe InnoDB și este anulată dacă snapshotul sau configurația nu se păstrează integral. Conflictele cer reîncărcare; erorile de validare păstrează intrările sigure pentru corectare. Datele nu se exportă în API-ul public al facilităților.

Aceasta este administrarea configurației WordPress. Nu implementează calculul ofertelor, încasări, rezervări sau actualizarea tarifelor 5starDesk. Landingul și booking-ul nu sunt modificate. Verificarea cu PMS și activarea comercială rămân etape separate.

`AQ_TEST_PRICING=1` extinde fixture-ul WordPress izolat cu conversii exacte, salvare, păstrarea importului/snapshotului, validare, conflicte și rollback. Împreună cu `AQ_EDITOR_PREVIEW_DIR` generează `pricing.html`; testul browser include formularul la 1440/768/390 px. Toate valorile din fixture sunt sintetice și nu sunt copiate în datele hotelului.

## Channel manager — versiunea 1.6.0

Corecția **1.6.1** acceptă datele calendarului atât în ISO (`2026-12-23`), cât și cu luna abreviată în engleză (`23 Dec 2026`). Normalizează cheile disponibilității și ale prețurilor împreună, fără rotunjiri sau prețuri lipsă înlocuite cu zero. Zilele duplicate după normalizare sunt respinse. Erorile de interpretare apar în panou și într-o etapă separată a jurnalului, astfel încât succesul HTTP nu este confundat cu validarea calendarului. După actualizare, repetă citirea pentru a procesa un răspuns nou; raportul anterior nu este modificat automat. Testul „Testează conexiunea” citește numai calendarul; pentru oferte se folosește butonul dedicat din Verificare.

**Aquarius Hotel → Channel manager** pregătește conexiunea 5starDesk și asocierile, în mod de citire. Fila Conexiune permite introducerea manuală a cheilor și activarea verificărilor; salvarea nu face apeluri externe. Câmpurile parolelor rămân goale pentru păstrarea cheilor. Nicio cheie nu este preluată automat din PDF, Laravel sau backupuri.

Cele 13 ID-uri fizice confirmate în proiect apar ca propuneri în fila Camere fizice. Se aplică numai după verificarea și confirmarea explicită a formularului. Categoria comercială rămâne distinctă de unitatea fizică și de reprezentantul/planul returnat în API. Asocierile sunt separate de galerii și nu modifică tarifele, capacitățile, conținutul camerelor sau inventarul. Un formular de cameră deschis înainte de modificarea ID-ului extern poate cere reîncărcare la salvare; fișierele Media nu se șterg.

Testează mai întâi conexiunea, apoi citește calendarul și ofertele pentru un scenariu explicit. În fila Categorii alegi categoria corespunzătoare din calendarul 5starDesk și salvezi. Asocierile fizice au formular separat. Numele de calendar deja salvate și unice se reutilizează. Rezultatele sunt private și istorice; schimbarea configurației cere o nouă verificare. Absența unui ID dintr-o interogare nu îl dezactivează. Stocurile grupate nu se însumează și nu garantează selectarea unei camere fizice exacte. Nu există cron, sincronizare automată sau endpoint public de disponibilitate în acest modul.

Clientul de diagnostic din Channel manager execută numai `get_calendar` și `get_avail`; respinge `send_booking` și `platit` înainte de HTTP. Din 1.8.0, modulul separat de rezervări de test are o cale controlată pentru `send_booking`, dezactivată implicit; `platit` nu are cale de execuție. Endpointul este fix, HTTPS/TLS verificat, fără redirecturi sau retry automat, timeout total 12 secunde per apel, limită răspuns 2 MB. Un diagnostic complet face maximum două apeluri. Nu există import automat de tarife/capacități, scrieri de prețuri în PMS sau activare a booking-ului/plăților.

Cheile sunt păstrate fără autoload, criptate cu implementarea OpenSSL AES-256-GCM, cu cheie derivată prin HKDF din salturile WordPress și contextul site-ului. Schimbarea salturilor sau mutarea fără configurația privată necesită reintroducerea cheilor. Alternativ se pot defini `DASER_AQUARIUS_5STAR_T` și `DASER_AQUARIUS_5STAR_T1` în configurația privată; câmpurile respective devin ne-editabile în panou. Nu include aceste valori în repository sau în frontend. Rapoartele folosesc whitelist și redacție a ecourilor cheilor; jurnalul reține numai metodă/cod/durată/dată, maximum 20 de intrări. Detalii: [Channel manager](docs/CHANNEL_MANAGER.md).

`AQ_TEST_CHANNEL=1` extinde fixture-ul WordPress cu teste de asocieri, păstrarea galeriilor/tarifelor, conflicte, rollback, stocarea cheilor, transport HTTP simulat, metode de scriere blocate și normalizarea răspunsurilor. Nu folosește chei reale și nu interoghează contul 5starDesk. `AQ_EDITOR_PREVIEW_DIR` produce `channel.html` pentru verificarea interfeței la 1440/768/390 px.

## Release

Toate componentele folosesc aceeași versiune de suită. Actualizează `release.json` și câmpul Version din cele patru componente, rulează testele, apoi commit/push și tag `vX.Y.Z`. Workflow-ul validează PHP, testează updaterul și construiește pachetele. La tag, publică un GitHub Release cu patru ZIP-uri și sumele SHA-256. Nu folosi arhiva automată a surselor GitHub pentru update WordPress.

Pentru verificări locale: `php tests/updater.php`, lint PHP și `python scripts/build.py`. Pentru verificarea funcțională a întregului site este necesară o instalare WordPress izolată. Automatizarea nu include configurări comerciale, rezervări, plăți sau activarea indexării.

## Lansare și revenire

Backup privat al fișierelor și bazei înaintea unui update pe hosting. Testează întâi separat, apoi actualizează manual componentele. Păstrează ZIP-urile versiunii anterioare pentru revenire; revenirea fișierelor nu anulează modificări de date efectuate de alte componente. Landingul rămâne activ până la lansarea aprobată. Golește cache-ul hostingului/CDN la activare/dezactivare; cache-ul de dinaintea WordPress poate ocoli pluginurile. Noindex nu protejează documente private din Media.

Verificările locale nu înlocuiesc primul test complet de actualizare în WordPress-ul de pe hosting.

Mesajele pentru clienți sunt disponibile prin `aq_channel_public_notice`, cu previzualizare în panou. Textul tehnic al providerului nu este transmis publicului, iar nopțile minime nu sunt inventate. Formularul public live nu este activat de acest update; tema păstrează contactul pentru rezervări.

## Rezervări individuale și de grup — 1.12.0

Versiunea 1.12.0 adaugă tariful pentru pătuț bebeluș, solicitarea experimentală a plății integrale și deschiderea linkului valid emis de 5starDesk. Revenirea pe site necesită configurarea furnizorului. Suma efectivă din proformă și încasarea se verifică în PMS. Instrucțiunile și limitele sunt în [ghidul rezervărilor](docs/BOOKING_TEST.md).

Deschide **Rezervă acum** în tema WordPress sau folosește **Aquarius Hotel → Rezervări și istoric → Deschide pagina de rezervare**. Din 1.9.0, fluxul se află la `/rezervare/`. Numai administratorii autentificați pot căuta sau salva cereri; vizitatorii continuă să vadă landingul. Actualizează și tema pentru butonul de test din zona de disponibilitate; fără tema actualizată poți folosi linkul din administrare.

Pe pagina principală și în pagina de rezervare, alege perioada, persoanele și numărul camerelor. Pentru două sau mai multe camere poți modifica repartizarea propusă. Prețurile în RON se calculează în WordPress, pentru fiecare cameră. Verifică varianta aleasă, solicitările, datele de contact și facturarea în rezumat.

Trimiterea reală este oprită implicit. Salvarea cererii este locală. Administratorul activează separat trimiterea și confirmă fiecare cerere. Confirmarea poate crea o rezervare reală în PMS chiar cu landingul activ. Toate camerele se verifică din nou și se transmit împreună. Nu se execută plăți, calcul de avans, emailuri sau reîncercări automate.

Istoricul persistă în tabele proprii; panoul include perioadele căutate frecvent. n8n poate citi incremental un API privat folosind un utilizator separat cu rolul **Aquarius rapoarte — numai citire** și parolă de aplicație WordPress prin HTTPS. Nu sunt exportate contacte, tokenuri sau vârstele copiilor. Toate evenimentele sunt marcate `is_test=true`; nu le confunda cu trafic comercial. Workflow-ul n8n și autentificarea pe hosting nu sunt configurate automat.

Detalii: [Rezervări de test, stări și API pentru rapoarte](docs/BOOKING_TEST.md). `AQ_TEST_BOOKING=1` extinde fixture-ul WordPress cu teste de căutare, salvare, control trimitere, idempotency, timeout/reconciliere, roluri, REST și păstrarea datelor; necesită și `AQ_TEST_CHANNEL=1`.

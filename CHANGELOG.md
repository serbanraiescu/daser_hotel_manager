# Aquarius 1.15.0 — Despre noi și contact

- Prezentarea hotelului și contactul sunt accesibile dintr-o singură pagină. Adresele vechi de prezentare redirecționează către pagina de contact.
- Documentat fluxul de plată directă EuPlătesc și înregistrarea avansului sau a plății integrale în 5starDesk.

# Aquarius 1.14.3 — Linkuri în footer

- Footerul folosește un singur link pentru zona SPA și piscine.

# Aquarius 1.14.2 — Credit în footer

- Creditul Daser Design Studio apare în dreapta copyrightului și trimite către daserdesign.ro.

# Aquarius 1.14.1 — Footer reorganizat

- Contactul și datele firmei apar sub logoul Aquarius. Linkurile utile au o coloană proprie, iar metodele de plată ocupă locul rubricii Noutăți & Oferte.

# Aquarius 1.14.0 — Metode de plată și linkuri în footer

- În Informații hotel → General se pot afișa sau ascunde metodele de plată și se pot adăuga, edita ori elimina opțiuni proprii.
- Footerul afișează siglele EuPlătesc, Edenred, Pluxee și Up România pentru metodele selectate, cu fișiere incluse în temă.
- Linkurile de informare folosesc paginile WordPress, ANPC și platforma SAL. Administratorii pot previzualiza schițele. Vizitatorii primesc linkuri către paginile publicate.

# Aquarius 1.13.0 — Rezervare directă și tarif pe noapte

- Ofertele afișează media pe noapte, numărul nopților și totalul. Pentru grupuri, media acoperă întregul grup.
- Ultimul pas trimite rezervarea direct și deschide plata după confirmarea PMS. Persistența și prevenirea duplicatelor rămân interne.
- Confirmarea datelor include linkul către politicile de rezervare și anulare. Pagina se creează ca schiță și trebuie completată de hotel înainte de publicare. Revizia acceptată se păstrează în cerere.
- Plata integrală este dezactivată deoarece testul real a generat numai prima noapte. Avansul continuă să fie gestionat în 5starDesk.

# Aquarius 1.12.0 — Plată online și pătuț bebeluș

- Opțiune de solicitare a plății integrale, cu confirmare administrativă pentru testul parametrului experimental 5starDesk. Avansul existent rămâne implicit.
- Redirecționare către linkul valid returnat după crearea rezervării și reluarea plății din aceeași cerere. Linkurile sunt criptate și excluse din istoric și export.
- Tarif configurabil pentru pătuț bebeluș, implicit două bucăți, calcul exact pe noapte sau pe sejur și verificarea disponibilității locale la trimitere. Recepția confirmă stocul folosit în celelalte canale.
- Revenire pregătită pe pagina rezervării, dependentă de configurarea furnizorului. Starea încasării rămâne neconfirmată în WordPress.
- Migrare fără ștergerea cererilor și export n8n extins cu opțiunea de plată și numărul pătuțurilor.
- Verificări locale cu răspunsuri PMS simulate. Fluxul comercial de plată integrală și revenirea de la procesator necesită verificare pe contul hotelului.

# Aquarius 1.11.0 — Rezervări individuale și de grup

- Pagina principală și pagina de rezervare folosesc același formular pentru date, camere, adulți și vârstele copiilor. Pe telefoane, bara de jos păstrează la îndemână butonul „Rezervă acum”.
- Pentru mai multe camere, oaspeții se pot repartiza automat sau manual. Fiecare variantă acoperă tot grupul și prezintă totalul în RON, cu prețul fiecărei camere.
- Fluxul include solicitări de servicii, contact, facturare pe persoană fizică sau firmă și verificarea rezumatului. Trimiterea se face separat, după confirmarea administratorului și o nouă verificare a întregii selecții.
- Istoricul și exportul n8n includ numărul camerelor. Diagnosticul diferențiază lipsa tarifului categoriei de perioada tarifară incompletă.

# Aquarius 1.10.0 — Asociere de categorie și tarife WordPress

- În Channel manager, fiecare categorie Aquarius se asociază cu o categorie din calendarul 5starDesk. Salvarea înregistrează selecția direct. Legăturile existente pe nume se păstrează, iar camerele fizice se gestionează separat.
- Rezervările folosesc tarifele RON din Prețuri și reguli pentru fiecare noapte. Sunt aplicate regulile WordPress configurate pentru single, copii și adulți suplimentari. O regulă necesară sau o noapte fără tarif oprește oferta.
- 5starDesk furnizează disponibilitatea și identificatorii tehnici pentru rezervare. Alegerea planului are loc automat dacă răspunsul conține o singură opțiune sau un singur plan Standard clar. Prețurile providerului rămân vizibile în diagnoza administrativă.
- Trimiterea pentru administrator folosește totalul WordPress și verifică din nou stocul, moneda, identificatorii și configurația locală. Cererile vechi cu preț PMS rămân în istoric și trebuie refăcute pentru o trimitere nouă.

# Aquarius 1.9.0 — Rezervare în tema WordPress

- Pagina /rezervare/ folosește antetul și subsolul temei active și afișează căutarea, ofertele, formularul de contact și confirmarea PMS. Butoanele din antet, homepage și camere duc la aceeași pagină.
- Înainte de trimitere, pasul de confirmare arată categoria, planul, perioada, componența și totalul. 5starDesk reconfirmă stocul și prețul la trimiterea autorizată.
- Accesul în această etapă este pentru administratori autentificați. Adresa anterioară redirecționează către pagina de rezervare și păstrează o referință validă. Filtrul de mentenanță își aplică în continuare regulile pentru vizitatori.
- Verificările locale folosesc simularea 5starDesk pentru trimitere și confirmare. Testul real necesită o asociere confirmată, o ofertă eligibilă și confirmarea administratorului.

# Aquarius 1.8.1 — Rezultatul căutării în testul de rezervare

- Căutarea afișează câte oferte a trimis 5starDesk și câte se pot selecta. Pentru ofertele excluse, administratorul vede motivul, categoria și planul returnate.
- Previzualizarea recuperează referința căutării din notificarea temporară dacă redirecționarea nu o păstrează în adresă.
- Verificările de asociere, stoc și ocupare se aplică și la trimiterea cererii. Detaliile despre ofertele excluse rămân în fluxul autentificat.

# Aquarius 1.8.0 — Rezervare de test autentificată și istoric pentru rapoarte

- Flux pe site numai pentru administratori, cu landingul păstrat pentru vizitatori: perioadă/persoane, oferte eligibile cu prețuri PMS proaspete, cerere locală și trimitere separată.
- O cameră per cerere; total exact de sejur din PMS, fără taxe/suplimente locale, avans calculat, încasări sau emailuri automate. Verifică asocierile confirmate și limitele de ocupare PMS/locale.
- Comutator de trimitere dezactivat implicit, confirmare separată la activare și la fiecare rezervare reală de test. Prețul, moneda, maparea și stocul sunt reverificate; modificările opresc trimiterea.
- Intenție și revendicare de trimitere persistate înainte de HTTP, chei unice pentru cereri și fără retry. Timeouturile și răspunsurile neclare rămân de reconciliat manual. Nicio rută pentru platit.
- Istoric persistent în tabele proprii InnoDB: căutări, inclusiv fără oferte/erori, cereri locale, intenții și rezultate PMS. Contactele sunt criptate separat, fără răspunsuri brute sau IP-uri în export.
- Administrare cu istoric recent și perioade căutate frecvent; toate evenimentele acestei etape sunt marcate ca teste.
- API GET privat paginat pentru n8n, cu rol dedicat numai citire, filtre UTC și export fără contacte, vârste copii, tokenuri sau rapoarte brute. Landingul permite numai această rută pentru rolul de raportare autentificat.
- Verificări: 590 aserțiuni WordPress pe DB izolată, 32 updater, 30 scenarii browser la trei lățimi fără probleme axe grave/critice, PHP/JavaScript syntax; transportul PMS este simulat. Nu s-au creat rezervări reale și nu s-a configurat automat un workflow n8n.

# Aquarius 1.7.0 — Selecție oferte PMS și mesaje pentru clienți

- Dropdown cu perechile ofertă/plan observate în 5starDesk, nume și ID-uri vizibile; citire explicită pentru perioada și ocuparea afișate.
- Asocierea de categorie este independentă de camerele fizice. Salvarea din fila Categorii nu aplică propunerile fizice și nu mută camere. Asocierile vechi sunt păstrate, fără migrare automată.
- Numele de calendar se selectează separat, fără potrivire automată după nume. Perechile neobservate, listele schimbate, conexiunile diferite și reprezentanții confirmați duplicat sunt respinși la salvare.
- Mesaje publice dintr-o listă fixă pentru sejur minim, ocupare, indisponibilitate și probleme tehnice, cu previzualizare în administrare. Numărul de nopți apare numai dintr-o explicație explicită, neambiguă; detaliile furnizorului rămân private.
- Tema nu are încă o căutare publică live. Mesajele sunt pregătite pentru integrarea formularului, fără activarea booking-ului sau a unui endpoint public PMS.
- Fără modificări la landing, tarife locale, fotografii, rezervări sau plăți. Verificări: 511 aserțiuni WordPress izolat, 32 updater, 24 scenarii browser la trei lățimi (inclusiv dropdown fără overflow și audit axe), PHP/JavaScript syntax; răspunsuri PMS simulate.

# Aquarius 1.6.2 — Diagnostic pentru refuzurile ofertelor

- Separă refuzul explicit 5starDesk de un indicator de status incompatibil.
- Afișează în raportul privat un extras limitat și redactat din explicația furnizorului; exclude corpuri brute, SQL, credențiale și diagnostice de server. Jurnalul nu păstrează explicația.
- Arată componența transmisă și păstrează ultimul scenariu valid în formular.
- Parametrii get_avail sunt păstrați. Cauza refuzului real trebuie confirmată prin repetarea verificării; această versiune nu demonstrează rezolvarea lui.
- Fără apeluri reale în teste, scrieri PMS sau modificări ale landingului. Pachete pregătite pentru actualizare din WordPress.

# Aquarius 1.6.1 — Compatibilitate calendar și diagnostic

- Corectată interpretarea datelor get_calendar: acceptă atât YYYY-MM-DD, cât și formatul documentat cu lună abreviată în engleză, de exemplu 23 Dec 2026.
- Disponibilitatea și prețurile sunt indexate după aceeași dată normalizată, păstrând sumele exacte și prețurile lipsă ca neconfirmate; aliasurile duplicate ale aceleiași zile sunt respinse, fără cumularea stocului.
- Numele numerice din obiectele JSON sunt păstrate ca etichete de calendar, fără a deduce ID-uri de categorie.
- Erorile de interpretare sunt afișate explicit și înregistrate separat de rezultatul HTTP, fără chei sau răspunsuri brute.
- Testul numai de conexiune explică faptul că ofertele nu au fost cerute și nu mai afișează un tabel gol de oferte.
- Cheile, asocierile, fotografiile și regulile existente sunt păstrate. Fără scrieri PMS, rezervări sau plăți.

# Aquarius 1.6.0 — Channel manager 5starDesk, citire și asocieri

- Pagină administrativă cu Conexiune, Categorii, Camere fizice și Verificare. Cheile se introduc manual; cele salvate sunt criptate prin OpenSSL AES-256-GCM și nu sunt afișate sau importate din Laravel/PDF.
- Propuneri pentru cele 13 ID-uri fizice confirmate anterior în proiect, fără aplicare automată. Asocierile se salvează explicit, cu verificarea inventarului, ID-urilor duplicate, categoriilor și reprezentanților.
- Verificare manuală prin get_calendar și get_avail, endpoint fix HTTPS, fără redirecturi/retry și cu răspuns limitat. Parsare exactă a banilor și ID-urilor, rapoarte private cu whitelist și jurnal tehnic fără chei/răspunsuri brute.
- Stocul grupat și camerele neobservate sunt semnalizate fără a însuma oferte sau a garanta atribuirea unui număr fizic. Tarifele, planurile și capacitățile observate nu se importă automat.
- Salvări protejate de nonce, drepturi administrator, versiune formular, lock/tranzacție și snapshot privat. Modificările paralele ale galeriilor sunt păstrate.
- Scrierile PMS, rezervările și plățile rămân neimplementate/blocate. Landingul își păstrează comportamentul; toate componentele primesc versiunea suitei 1.6.0.

# Aquarius 1.5.0 — Prețuri și reguli editabile

- Înlocuită pagina de consultare cu cinci taburi verticale și salvare centralizată: tarife camere, copii/adulți, single/avans, taxe/beneficii și check-in/out.
- Tarife în lei pentru categoriile cu ID-uri Aquarius confirmate, perioadă inclusivă și lista camerelor fizice asociate, fără modificarea inventarului sau a capacităților.
- Intervalele de vârstă se adaugă și se elimină din formular, cu maximum 20 de reguli, vârste 0–17 ani și fără suprapuneri. Suplimente configurabile pe noapte sau pe sejur.
- Sume exacte, fără float, cu acceptarea separatorului zecimal virgulă/punct; taxa se editează în lei și se păstrează în bani. Gol și zero rămân distincte.
- Păstrate datele importate și valorile opțiunilor inactive; copie privată a configurației originale înainte de prima salvare. Validare, drepturi administrator, nonce, controlul conflictelor și rollback la erori.
- Configurația nu activează rezervări, plăți sau scrieri PMS. Landingul își păstrează comportamentul; toate componentele primesc versiunea suitei 1.5.0.

# Aquarius 1.4.1 — Facilități Aquarius precompletate

- Completare automată a catalogului la prima accesare administrativă după update, cu 41 de definiții documentate și iconițe locale.
- Active la creare: piscine, patru saune, fitness, terenuri de sport și aBistro, reconfirmate de proprietar; piscina exterioară este marcată exclusiv pentru sezonul de vară. Wi-Fi/minibarul își păstrează configurația existentă.
- Cele 30 de detalii documentate numai în arhivă rămân inactive pentru revizuire; fără prețuri, program zilnic sau includere în tariful camerei inventate.
- Import tranzacțional și repetabil, cu reutilizarea UUID-urilor existente, inclusiv nume/sluguri editate; fără suprascrierea activării, textelor, regimului, galeriilor sau asocierilor camerelor.
- Documentație de proveniență în docs/FACILITIES_CATALOGUE.md și teste de rollback, recuperare și păstrare a editărilor.
- Fără schimbări ale landingului sau booking-ului; toate componentele primesc versiunea suitei 1.4.1.

# Aquarius 1.4.0 — Informații hotel

- Opt taburi verticale și salvare centralizată, fără dependență WooCommerce.
- Catalog cu UUID permanent, categorii/subcategorii, regim, program, acces, ordine și activare.
- Migrare tranzacțională și repetabilă; sursele, textele originale, valorile financiare și galeriile sunt păstrate.
- Selecție din catalog în editorul camerelor, moștenire din categorie și suplimente/excluderi pentru camere fizice.
- 101 iconițe Lucide locale, căutare RO/EN, favorite per utilizator și upload SVG cu sanitizare strictă.
- Test de upload multipart real în baza izolată: stocare, selecție/favorite și respingere sigură; validare explicită pentru nume goale după sanitizare și SVG-uri cu prefix XML.
- Afișare publică a dotărilor, export REST filtrat și schema HotelRoom/amenityFeature. Fără oferte sau tarife presupuse.
- Landingul provizoriu și booking-ul își păstrează comportamentul. Toate componentele primesc versiunea suitei 1.4.0; pluginurile de landing și actualizări au doar numărul versiunii schimbat.

# Aquarius 1.3.1

- Corectată înregistrarea paginii ascunse a editorului, independent de meniul și submeniurile WordPress.
- Linkurile de creare folosesc parametrul propriu aq_type, fără conflict cu post_type rezervat de WordPress.
- Linkurile vechi din 1.3.0 sunt normalizate înainte de afișarea editorului.
- Adăugate verificări de regresie cu meniul administrativ WordPress complet pentru editare/creare, categorii/camere fizice.
- Fără modificări de date, galerii sau indexare.

# Aquarius 1.3.0

- Editor dedicat pentru categorii și camere fizice, cu taburi și panou de salvare, fără WooCommerce.
- Galerii independente, fotografie principală aleasă din galerie și navigare către camerele asociate.
- Previzualizare internă a galeriilor, fără rezervare activă sau promisiunea unui număr de cameră.
- Verificarea drepturilor, nonce-ului și a conflictelor de editare; validare înainte de scriere și salvare tranzacțională pe InnoDB.
- Erorile de validare păstrează înregistrarea existentă și permit corectarea formularului.
- Fără migrare de date comerciale, modificări PMS, plăți sau activarea indexării.

# Aquarius 1.2.0

- Liste pentru categorii și camere fizice cu fotografii, capacitate, asocieri, galerie și stare.
- Formulare grupate, câmpuri SEO/tehnice pliabile și etichete de administrare în română.
- Galerie cu previzualizare și reordonare accesibilă Sus/Jos; datele și fișierele Media existente se păstrează.
- Butonul WordPress Verifică din nou reîncarcă și cache-ul metadatelor GitHub.
- Fără modificări de tarife, rezervări, plăți sau indexare.

# Aquarius 1.1.0

- Identitate unică Daser Aquarius Hotel, independentă de tema publică wplovin.
- Tema și modulele existente sunt versionate într-un repository WordPress separat.
- Landingul provizoriu rămâne disponibil public, cu bypass pentru administratori.
- Updater GitHub pentru release-uri stabile; instalare manuală, fără deploy automat la push.
- Pachetele de distribuție nu includ date fiscale, tarife locale, configurații sau tokenuri.
- Rezervările comerciale, plățile și integrarea PMS nu sunt activate prin această versiune.

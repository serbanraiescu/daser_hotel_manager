# Rezervare autentificată și istoric — 1.13.0

## Modificări curente

Din 1.13.0, ultimul pas „Rezervă acum” persistă intern cererea și execută trimiterea confirmată fără un ecran intermediar de salvare. Confirmarea administrativă de rezervare reală se află în rezumat, împreună cu acceptarea politicilor. Pătuțurile solicitate necesită în continuare confirmarea recepției. Comutatorul de trimitere trebuie să fie activ.

Pagina „Termeni și condiții de rezervare și anulare” se creează ca schiță la accesarea administrării după update. Textul este o structură de completat. Administratorul poate consulta previzualizarea din formular. Hotelul trebuie să completeze și să publice documentul înainte de lansare. Acceptarea din test înregistrează identificatorul și revizia schiței.

Plata integrală este dezactivată în formular și pe server. Testul real a arătat avansul primei nopți în locul totalului solicitat. Secțiunile istorice despre experimentul integral de mai jos descriu 1.12.0 și nu se mai aplică trimiterilor noi. Suportul trebuie confirmat de 5starDesk înainte de reactivare.


## Activare și testare pe hosting

1. Actualizează Aquarius Hotel, tema Daser Aquarius Hotel și pluginul de landing la aceeași versiune. Updaterul primește aceeași versiune de suită. Landingul nu se dezactivează.
2. Deschide **Aquarius Hotel → Rezervări și istoric**. Prima accesare administrativă creează numai tabelele proprii `aq_booking_events` și `aq_booking_requests` în prefixul WordPress existent, fără a modifica inventarul, galeriile, prețurile sau datele anterioare. Instalarea și upgrade-ul nu șterg date.
3. Configurează conexiunea pentru citire. În Channel manager → Categorii, alege pentru fiecare tip Aquarius categoria din calendarul 5starDesk și salvează. În Prețuri și reguli completează tarifele și perioada pentru test.
4. Deschide **Rezervă acum** din tema WordPress sau **Deschide pagina de rezervare** din administrare. Din 1.9.0, pagina `/rezervare/` folosește antetul și subsolul temei. Pentru permalinkuri simple se folosește `/?aq_booking=1`. Adresa de previzualizare din versiunile anterioare redirecționează către pagina de rezervare. Accesul este limitat la administratori autentificați și pagina folosește no-cache/noindex. Landingul își aplică separat regulile pentru vizitatori.
5. Alege perioada, adulții, vârstele copiilor și numărul camerelor. Poți începe direct de pe pagina principală. Pe mobil, sub 650 px, butonul fix „Rezervă acum” revine la căutare sau deschide pagina de rezervare. Căutarea citește calendarul o dată și apelează `get_avail` pentru fiecare componență distinctă. Între căutările aceluiași administrator există o pauză de trei secunde.
6. Alege oferta, solicitările, contactul și facturarea. Verifică rezumatul. **Salvează cererea locală** nu execută `send_booking`, nu ține stoc și nu trimite emailuri. Contactul și facturarea sunt criptate. Nu apar în URL, jurnal sau export.
7. Dacă dorești o rezervare REALĂ de test, activează explicit trimiterea în administrare și confirmă avertismentul. Fiecare cerere are separat confirmarea de creare reală și butonul **Rezervă acum**. Agentul și testele automate nu activează această opțiune pe hosting și nu execută rezervări reale.
8. Dezactivează trimiterea după test. Comutatorul nu anulează o cerere deja în curs. Anularea/ștergerea unei rezervări de test se verifică în PMS; nu există un endpoint de anulare inventat în acest modul.

## Tarife și eligibilitate

Administratorul poate verifica între 1 și 13 camere. Categoriile în lucru sunt etichetate și rămân nepublicate. Pentru o cameră se aplică validarea existentă a canalului. Pentru grupuri se acceptă până la 26 de adulți și 26 de copii de 0–17 ani, cu cel puțin un adult în fiecare cameră. Fiecare copil are o vârstă și o singură cameră. Repartizarea inițială se poate edita. Fără JavaScript, vârstele se introduc prin virgulă și repartizarea este automată.

Se caută cel mult trei combinații pentru numărul de camere și repartizarea selectate, în limita unui buget de căutare. Prețul minim global nu este garantat. Sunt verificate capacitatea, numărul de camere fizice asociate și stocul comun al fiecărei categorii și al fiecărui ID PMS. Unitatea exactă este atribuită de recepție. Dacă nu există o combinație completă, modifică repartizarea sau perioada. Înainte de trimitere se verifică din nou componența, categoria, identificatorii, stocul și prețul fiecărei camere. O singură cerere conține întregul grup în `rooms`. Disponibilitatea reală și interpretarea de către 5starDesk a ID-urilor repetate trebuie confirmate la un test controlat.

Serviciile active selectate se confirmă separat la recepție. Datele de facturare, observațiile și solicitările însoțesc trimiterea în câmpul `notes`. Pentru pătuțuri se aplică regulile descrise mai jos.

Din 1.10.0, totalul cazării vine din **Prețuri și reguli** în WordPress. Tariful standard pe noapte trebuie să acopere fiecare noapte, cu ultima noapte în ziua dinainte de check-out. Se aplică regulile configurate de single, copii și adulți suplimentari. Pentru un adult cu copii, tariful standard include copilul cel mai mare, conform regulii existente a hotelului. Dacă o regulă este necesară, dar lipsește, oferta este blocată. Se folosesc bani întregi și șiruri zecimale. Modulul calculează cazarea și suplimentele de ocupare. Avansurile, plățile, taxele de achitat separat și produsele extra se gestionează distinct.

5starDesk furnizează disponibilitatea și limitele de capacitate. Pentru acest cont, câmpul `ocupare_min` a fost identificat drept capacitate, conform documentației etapei Laravel. Fluxul verifică stocul pozitiv, maximum de adulți și total raportat, plus limitele locale. Asocierea se rezolvă prin numele unic din calendar sau prin identificatorul fizic verificat, dacă răspunsul nu conține un nume de categorie recunoscut. Un plan unic sau un singur Standard identificabil este ales intern. Disponibilitatea observată în diagnoză nu garantează o ofertă eligibilă pentru toate componențele.

Ofertele locale expiră în 15 minute și sunt legate de revizia conexiunii, mapărilor, inventarului și tarifelor. La trimitere se reverifică disponibilitatea, moneda RON, identificatorii PMS și tariful WordPress. `send_booking` primește totalul cazării calculat local. Primul test real trebuie să verifice și suma stocată în 5starDesk. Căutările și cererile create pe vechiul calcul rămân vizibile în istoric. Repetă căutarea pentru a crea o cerere nouă cu tarif WordPress.

## Trimitere și stări

Clientul diagnostic `aq_channel_request` rămâne read-only. Calea separată `aq_booking_send` necesită administrator, confirmare per cerere, comutator activ, cerere locală deținută de acel utilizator și reverificare. Controllerul POST verifică nonce specific operațiunii. Niciun endpoint REST nu creează rezervări.

Cererea locală are referință UUID și chei unice pentru căutare/idempotency. Dublarea formularului nu creează o a doua cerere; un conținut diferit pentru aceeași căutare este respins. Lock-ul per cerere, intenția persistentă și revendicarea atomică înainte de HTTP împiedică dubla trimitere. Nicio cerere deja încercată nu este retrimisă automat sau prin repetarea butonului.

| Stare | Înțeles |
| --- | --- |
| `local_request` | Numai cerere locală, fără stoc blocat în PMS |
| `sending` | Intenția este salvată înainte de apel; dacă rămâne astfel, necesită verificare manuală |
| `pms_confirmed` | PMS a răspuns cu succes și ID de rezervare; plata este necunoscută |
| `pms_rejected` | Refuz explicit PMS; fără retry automat |
| `needs_reconciliation` | Timeout, HTTP/răspuns ambiguu sau rezultat neconfirmat; poate exista deja rezervarea în PMS |

Endpointul este fix HTTPS, TLS verificat, fără redirecturi/retry, timeout 12 secunde și limită 2 MB. `send_booking` este singura scriere, exclusiv după confirmările de mai sus. Nu există cale pentru `platit`. Nu se importă chei din PDF/Laravel/backupuri. Dacă o cerere rămâne neclară, verifică PMS după referința locală înainte de a crea orice copie. Modulul nu pretinde sincronizare de anulări/plăți sau reconciliere automată.

## Plată și pătuțuri în versiunea 1.12.0

În **Prețuri și reguli → Taxe și beneficii**, configurează „Pătuț bebeluș”. Inventarul implicit este 2, iar 0 dezactivează selecția. Prețul trebuie configurat explicit, inclusiv 0 pentru gratuitate, pe noapte sau pe sejur. Eligibilitatea păstrează regula existentă de 0–2 ani inclusiv. Costul este calculat în bani întregi, distribuit pe camere și inclus o singură dată în prețul transmis. Produsele extra PMS rămân goale pentru a evita dublarea.

Stocul local verifică fiecare noapte și cererile în curs, confirmate sau neclare. Înainte de trimitere, administratorul confirmă separat disponibilitatea din celelalte canale cu recepția. Anulările PMS nu se sincronizează automat. Stocul unei cereri confirmate sau neclare rămâne ocupat pentru perioada ei până la reconciliere. Nu există încă interfață pentru eliberarea anticipată a pătuțului după anulare.

Opțiunea „Vreau să achit integral sejurul” include cazarea și pătuțurile. Celelalte servicii și taxele separate se verifică la recepție. Implicit se păstrează proforma de avans configurată în 5starDesk. Plata integrală folosește experimental `rooms[].procent_plata` cu suma exactă și sufixul RON, după confirmarea administrativă separată. Poziția parametrului și efectul asupra proformei nu sunt confirmate în contractul API disponibil. Un răspuns de rezervare reușită nu validează suma facturată. Verifică proforma înainte de autorizarea unei plăți și oprește testul dacă suma diferă.

După confirmarea rezervării, un `link_plata` valid permite redirecționare HTTP 303. Sunt acceptate numai HTTPS și domeniile exacte 5stardesk.com, www.5stardesk.com, euplatesc.ro, www.euplatesc.ro și secure.euplatesc.ro. Adresa se păstrează criptată separat, asociată cererii și proprietarului. Reluarea plății deschide aceeași adresă fără retrimiterea rezervării. Dacă linkul lipsește sau este respins, rămâne vizibilă confirmarea rezervării.

Adresa de revenire este afișată în **Rezervări și istoric**. Cu permalinkuri standard, aceasta este `/rezervare/?aq_payment_return=1`. Furnizorul trebuie să confirme și să configureze suportul pentru această revenire. Modulul nu inventează parametri API de revenire. În aceeași sesiune de administrator, se redeschide cererea memorată. Dacă există mai multe plăți deschise, administratorul alege cererea din istoric. Revenirea nu marchează plata ca încasată. Verificarea încasării rămâne în 5starDesk.

Upgrade-ul adaugă coloanele pentru linkul criptat și numărul pătuțurilor, păstrând istoricul. Cererile vechi rămân vizibile. Pentru o trimitere nouă trebuie refăcută căutarea.

## Istoric și date private

Evenimentele includ ID numeric monoton, referință, dată UTC, perioadă solicitată, adulți, copii, tip și stare. Numărul camerelor apare în istoric și în exportul n8n în `room_count` pentru evenimentele cu sejur. Pentru sejururile anterioare versiunii 1.11.0 se raportează o cameră. O căutare de grup se numără o singură dată. Căutările cu oferte, fără oferte și erorile sunt separate. Confirmările locale și cele PMS au stări distincte. Toate evenimentele acestei etape au `is_test=true`, chiar dacă un test poate crea o rezervare reală în PMS.

Contactele cererilor sunt criptate separat cu OpenSSL AES-256-GCM, IV aleator și context dedicat, folosind cheia derivată existentă din salturile WordPress. Modificarea salturilor poate face contactele necitibile. Nu există fallback plaintext. Rapoartele nu exportă contacte, vârstele copiilor, actori WordPress, payloaduri brute, tokenuri sau linkuri de plată. Nu se colectează IP/user-agent. Nu există ștergere automată a istoricului; o politică de retenție/ștergere pentru etapa publică trebuie configurată separat.

Panoul arată ultimele 50 de evenimente și primele zece perechi check-in/check-out după numărul de căutări, pentru testele administratorilor. Invalidările fără un interval calendaristic valid nu intră în topul perioadelor.

## Citire n8n

Ruta este `GET /wp-json/aquarius/v1/booking-history`, numai citire. Creează un utilizator separat cu rolul **Aquarius rapoarte — numai citire** (`aq_booking_reporter`), apoi generează o parolă de aplicație WordPress în profilul acelui utilizator. Configurează în n8n o credențială HTTP Basic prin HTTPS cu utilizatorul și parola de aplicație, păstrate numai în depozitul de credențiale n8n. Nu folosi tokenurile 5starDesk pentru rapoarte. Nu salva parole în workflow JSON/Git/chat.

Landingul permite acest GET/HEAD numai rolului de raportare autentificat sau administratorului. Nu permite alte rute REST, nici POST, nici vizualizarea website-ului acelui rol. Callbackul REST verifică independent drepturile și returnează `Cache-Control: private, no-store`. Autentificarea reală și propagarea Authorization pe hosting trebuie verificate după update; testele locale nu validează configurația hostingului.

Parametri:

| Parametru | Descriere |
| --- | --- |
| `after_id` | ID exclusiv, inițial `0`; cursor ascendent |
| `limit` | 1–200, implicit 100 |
| `from`, `to` | Date ISO pentru intervalul de apariție a evenimentelor, în UTC, inclusiv zilele-limită |
| `is_test` | `1` pentru teste, `0` pentru viitoarele evenimente comerciale; acum acestea din urmă nu sunt produse |

Răspunsul conține `schema_version`, `timezone`, `items`, `next_after_id`, `has_more`. ID-urile și `price_cents` sunt șiruri exacte; nu converti sumele la float. Perioada căutată (`checkin`/`checkout`) este distinctă de `occurred_at` (data interogării). Evenimentele noi includ opțiunea `payment_choice` și numărul `crib_count`. Linkul de plată nu intră în export.

Pentru procesare incrementală, citește pagina, salvează evenimentele în destinație cu cheia unică `id`, apoi persistă cursorul numai după succes. Când `has_more=true`, continuă imediat. Păstrează același set de filtre pentru un cursor; schimbarea intervalului/filtrelor cere un cursor separat. Evită recalcularea cumulată a aceleiași pagini după retry prin deduplicare după ID.

Pentru cerere pe perioade, numără numai `event_type=search` și grupează după check-in/check-out; separă `available`, `no_offers`, `failed`. Pentru conversie, numără distinct `reservation_ref` cu `event_type=pms_confirmed`, nu orice rând cu `status=pms_confirmed` (un eveniment ulterior poate repeta starea). Nu considera `local_request_created` rezervare finalizată, și nu considera `payment_status=unknown` o plată. n8n poate calcula rapoarte fără contacte personale. Modulul nu creează automat workflow-uri sau rapoarte trimise prin email.

## Verificări

`AQ_TEST_BOOKING=1 AQ_TEST_CHANNEL=1` extinde fixture-ul WordPress pe baza izolată `aquarius_laravel_test`, prefix `aq_editor_test_`. Sunt simulate toate apelurile HTTP, inclusiv `send_booking`; HTTP extern rămâne blocat. Sunt verificate accesul, stocul/ocuparea, precizia prețurilor, expirarea, păstrarea datelor, idempotency, comutatorul, confirmările, timeout/reconciliere, interdicția retrimiterii, exportul paginat, rolul de raportare, REST și landingul. Nicio rezervare reală nu este creată de teste. Fișierele HTML sintetice includ `booking.html` și `booking-admin.html` pentru verificarea responsive/axe.

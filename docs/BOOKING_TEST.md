# Rezervare autentificată și istoric — 1.8.0

## Activare și testare pe hosting

1. Actualizează Aquarius Hotel, tema Daser Aquarius Hotel și pluginul de landing la aceeași versiune. Updaterul primește aceeași versiune de suită. Landingul nu se dezactivează.
2. Deschide **Aquarius Hotel → Rezervări și istoric**. Prima accesare administrativă creează numai tabelele proprii `aq_booking_events` și `aq_booking_requests` în prefixul WordPress existent, fără a modifica inventarul, galeriile, prețurile sau datele anterioare. Instalarea și upgrade-ul nu șterg date.
3. Configurează conexiunea pentru citire. În Channel manager → Categorii, alege pentru fiecare tip Aquarius categoria din calendarul 5starDesk și salvează. În Prețuri și reguli completează tarifele și perioada pentru test.
4. Deschide **Rezervă acum** din tema WordPress sau **Deschide pagina de rezervare** din administrare. Din 1.9.0, pagina `/rezervare/` folosește antetul și subsolul temei. Pentru permalinkuri simple se folosește `/?aq_booking=1`. Adresa de previzualizare din versiunile anterioare redirecționează către pagina de rezervare. Accesul este limitat la administratori autentificați și pagina folosește no-cache/noindex. Landingul își aplică separat regulile pentru vizitatori.
5. Alege perioada, adulții și vârstele copiilor. Căutarea execută `get_calendar` și `get_avail`, fără cache de oferte sau retry. O căutare nereușită poate opri fluxul după primul apel. Există limitare de trei secunde între căutările aceluiași administrator.
6. Alege categoria de cameră și completează datele de contact. **Salvează cererea locală** nu execută `send_booking`, nu ține stoc și nu trimite emailuri. Contactul nu este pus în URL, în jurnal sau în export.
7. Dacă dorești o rezervare REALĂ de test, activează explicit trimiterea în administrare și confirmă avertismentul. Fiecare cerere are separat confirmarea de creare reală și butonul **Trimite în 5starDesk**. Agentul și testele automate nu activează această opțiune pe hosting și nu execută rezervări reale.
8. Dezactivează trimiterea după test. Comutatorul nu anulează o cerere deja în curs. Anularea/ștergerea unei rezervări de test se verifică în PMS; nu există un endpoint de anulare inventat în acest modul.

## Tarife și eligibilitate

Etapa este numai pentru test administrator, cu o cameră per cerere și componența pentru acea cameră. Nu împarte automat o familie în mai multe camere. Categoriile draft pot fi văzute numai în acest flux administrativ și sunt etichetate; nu sunt publicate.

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

Endpointul este fix HTTPS, TLS verificat, fără redirecturi/retry, timeout 12 secunde și limită 2 MB. `send_booking` este singura scriere, exclusiv după confirmările de mai sus. Nu există cale pentru `platit`. Nu se importă chei din PDF/Laravel/backupuri și nu se activează experimente de avans. Dacă o cerere rămâne neclară, verifică PMS după referința locală înainte de a crea orice copie. Modulul nu pretinde sincronizare de anulări/plăți sau reconciliere automată.

## Istoric și date private

Evenimentele sunt adăugate persistent, cu ID numeric monoton, referință, dată UTC, perioadă solicitată, adulți/copii, tip și stare. Căutările cu oferte, fără oferte și erorile sunt separate. Confirmările locale/PMS și încercările oprite sunt distincte. Toate evenimentele acestei etape au `is_test=true`, chiar dacă un test poate crea o rezervare reală în PMS. Nu le interpreta ca cerere comercială reală a clienților.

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

Răspunsul conține `schema_version`, `timezone`, `items`, `next_after_id`, `has_more`. ID-urile și `price_cents` sunt șiruri exacte; nu converti sumele la float. Perioada căutată (`checkin`/`checkout`) este distinctă de `occurred_at` (data interogării).

Pentru procesare incrementală, citește pagina, salvează evenimentele în destinație cu cheia unică `id`, apoi persistă cursorul numai după succes. Când `has_more=true`, continuă imediat. Păstrează același set de filtre pentru un cursor; schimbarea intervalului/filtrelor cere un cursor separat. Evită recalcularea cumulată a aceleiași pagini după retry prin deduplicare după ID.

Pentru cerere pe perioade, numără numai `event_type=search` și grupează după check-in/check-out; separă `available`, `no_offers`, `failed`. Pentru conversie, numără distinct `reservation_ref` cu `event_type=pms_confirmed`, nu orice rând cu `status=pms_confirmed` (un eveniment ulterior poate repeta starea). Nu considera `local_request_created` rezervare finalizată, și nu considera `payment_status=unknown` o plată. n8n poate calcula rapoarte fără contacte personale. Modulul nu creează automat workflow-uri sau rapoarte trimise prin email.

## Verificări

`AQ_TEST_BOOKING=1 AQ_TEST_CHANNEL=1` extinde fixture-ul WordPress pe baza izolată `aquarius_laravel_test`, prefix `aq_editor_test_`. Sunt simulate toate apelurile HTTP, inclusiv `send_booking`; HTTP extern rămâne blocat. Sunt verificate accesul, stocul/ocuparea, precizia prețurilor, expirarea, păstrarea datelor, idempotency, comutatorul, confirmările, timeout/reconciliere, interdicția retrimiterii, exportul paginat, rolul de raportare, REST și landingul. Nicio rezervare reală nu este creată de teste. Fișierele HTML sintetice includ `booking.html` și `booking-admin.html` pentru verificarea responsive/axe.

# 5starDesk în WordPress — citire și asocieri

## Ce este pregătit

Pagina Aquarius Hotel → Channel manager păstrează separat conexiunea, categoriile comerciale, unitățile fizice și observațiile returnate de provider. Acest panou rămâne pentru verificări administrative de citire și asocieri. Din 1.8.0, modulul separat [Rezervări de test și istoric](BOOKING_TEST.md) folosește aceste asocieri și are control distinct pentru send_booking. Clientul diagnostic rămâne read-only; nu implementează plăți sau actualizarea tarifelor PMS.

## Configurare de către administrator

1. Instalează update-ul Aquarius 1.6.0. Intră în Channel manager → Conexiune.
2. Introdu manual t și t1 în câmpurile de parolă, selectează verificări permise și salvează conexiunea. Nu trimite cheile în chat. Salvarea nu apelează providerul.
3. În Camere fizice, verifică numerele, categoriile și ID-urile propuse din proiect. Bifează confirmarea de sub tabel și salvează asocierile. Nicio propunere nu este aplicată automat.
4. Testează conexiunea; această acțiune face numai get_calendar pentru intervalul ales în Verificare.
5. În Verificare, alege perioada și scenariul de adulți/vârste, apoi citește calendarul și ofertele. Această acțiune face cel mult un get_calendar și un get_avail, fără retry.
6. În Categorii, apasă „Citește din 5starDesk” sau folosește ultima citire reușită pentru aceeași conexiune. Selectează perechea ofertă/plan și numele exact din calendar pentru fiecare categorie. Confirmă manual și salvează. Lista este limitată la perioada/ocuparea citite; nu este inventarul complet al camerelor fizice.

Cheile și asocierile folosesc formulare separate. O verificare folosește exclusiv configurația deja salvată. Nu se deduc planuri sau ID-uri reprezentative din ordinea rândurilor și nu se atribuie arbitrar primul ID al categoriei.

## Propuneri explicite din proiect

Sursă: inventarul de 13 camere și maparea fizică confirmată anterior de proprietar, preluată selectiv din `backend/database/seeders/data/pms-physical-room-map.json`. Doar ID-uri și relații, fără chei, tarife, conturi, rezervări sau rapoarte private. Aceste ID-uri fizice nu sunt presupuse a fi ID-uri de categorie.

| Număr cameră | Categorie locală stabilă | ID fizic 5starDesk propus |
|---|---|---|
| 101 | aq-room-01 | 12379 |
| 102 | aq-room-01 | 12380 |
| 103 | aq-room-02 | 12381 |
| 104 | aq-room-02 | 12382 |
| 105 | aq-room-02 | 12383 |
| 106 | aq-room-05 | 12377 |
| 201 | aq-room-04 | 12387 |
| 202 | aq-room-03 | 12384 |
| 203 | aq-room-03 | 12385 |
| 204 | aq-room-03 | 12386 |
| 205 | aq-room-05 | 12378 |
| 206 | aq-room-06 | 12375 |
| 207 | aq-room-06 | 12376 |

## Semantica răspunsurilor

Începând cu 1.6.1, datele sunt normalizate strict din YYYY-MM-DD sau zi/lună abreviată engleză/an, de exemplu `01 Nov 2026` și `1 Nov 2026`. Sunt validate calendaristic, fără interpretare de expresii relative sau date numerice ambigue. Prețurile și disponibilitățile folosesc aceeași cheie ISO după normalizare. Mai multe chei sursă care desemnează aceeași zi sunt respinse, nu însumate sau suprascrise. Prețurile lipsă rămân neconfirmate. Numele de calendar care devin chei numerice în array-urile PHP sunt păstrate ca etichete literale.

Jurnalul distinge etapa HTTP de etapa de interpretare. Un HTTP reușit poate fi urmat de respingerea structurii sau a unei valori; panoul afișează motivul prin mesaje locale dintr-o listă fixă. În 1.6.2, refuzurile explicite pot include și un extras privat de maximum 320 de caractere din mesajul furnizorului, după eliminarea credențialelor, adreselor și fragmentelor tehnice sensibile. Explicația nu intră în jurnal. Indicatorii de status incompatibili sunt separați de refuzurile explicite. Testul numai de conexiune nu raportează un tabel gol ca și cum ofertele ar fi fost solicitate. Pentru verificarea corecției trebuie repetat testul după update; rapoartele istorice nu sunt rescrise.

Contractul existent al proiectului folosește POST JSON către `https://www.5stardesk.com/apih.php`, cu `actiune`, `t`, `t1`. Sunt permise strict cele două acțiuni de citire. Payloadul se reconstruiește server-side din câmpuri validate, astfel încât un parametru injectat nu poate înlocui metoda, cheile sau endpointul. TLS este verificat; redirecturile sunt refuzate. Timeout 12 secunde per apel, conectare cURL 3 secunde, fără retry, maximum 2 MB.

get_calendar furnizează `disp`, `pret_minim` și `moneda`. Nu se fabrică zile lipsă sau prețuri zero. Calendarul afișat exclude ziua de checkout și provine numai din această metodă. Intervalul este validat în Europe/Bucharest, de azi până la limita de 300 de zile din contract.

get_avail furnizează oferte cu id_camera/id_rateplan, nume, pret_camera, numar_camere și limitele de ocupare. Succesul fără câmp ok este acceptat conform contractului. Răspunsurile incompatibile, prea mari sau ambigue sunt respinse; ofertele pentru alte componențe sunt păstrate ca observații, fără a fi transformate în oferte eligibile pentru booking. Prețurile JSON sunt convertite în șiruri înainte de decodare, apoi în bani întregi. Niciun calcul financiar nu folosește float.

Ofertele pot reprezenta stoc grupat sub ID-ul unei camere fizice. Nu se însumează stocurile între planuri sau reprezentanți și nu se promite atribuirea acelui număr fizic. Prețul observat este total de sejur, nu tarif zilnic sau avans calculabil. Absența unei camere poate însemna ocupare, restricții, lipsă tarif sau grupare; nu șterge și nu dezactivează asocierea. Planurile, capacitățile și tarifele rămân observații și nu sunt importate în configurația locală.

## Păstrarea datelor

Salvarea asocierilor verifică drepturi, nonce, confirmare explicită, inventarul formularului, versiunea metadatelor, unicitatea ID-urilor fizice și apartenența reprezentantului la categoria sa. Folosește lock și tranzacție InnoDB. Înainte de prima aplicare păstrează un snapshot privat al asocierilor și al existenței metadatelor. Se actualizează numai _aq_type_id/_aq_external_id și opțiunea proprie de mapare, fără wp_update_post și fără a atinge galerii, texte, capacități sau tarife.

Revizia mapărilor exclude galeriile pentru a nu suprascrie editările foto paralele, dar include numerele, categoriile și ID-urile externe. Un formular vechi de cameră poate cere reîncărcare după schimbarea asocierii. Reprezentanții duplicați, mutați în altă categorie sau modificați în editor sunt considerați neconfirmați efectiv. Nu se rescriu singuri pentru a se potrivi. Rapoartele anterioare sunt marcate istorice după o schimbare de configurație.

## Chei și informații private

Nu se importă credentiale din PDF, Laravel, .env sau backupuri. Administratorul le introduce manual în WordPress sau în constantele private DASER_AQUARIUS_5STAR_T / DASER_AQUARIUS_5STAR_T1. Opțiunea de stocare este fără autoload și conține numai versiunea/IV/tag/ciphertext, prin OpenSSL AES-256-GCM și HKDF standard din salturile WordPress/contextul site-ului. Nu există fallback plaintext. Cheile nu sunt rehidratate în HTML și nu sunt păstrate în recuperarea formularelor. După schimbarea salturilor trebuie reintroduse.

Raportul privat are numai câmpuri allowlist, cu ecourile cheilor redactate. Nu sunt salvate mesaje brute de eroare, răspunsuri brute, clienți sau payloaduri cu t/t1. Jurnalul tehnic păstrează maximum 20 de înregistrări metodă/cod/durată/dată. Nu există rute REST publice, cron sau apeluri automate la simpla deschidere a paginii.

## Limite înainte de booking real

Trebuie verificată conexiunea reală de către administrator, apoi confirmate perioadele/planurile și semantica stocurilor grupate cu 5starDesk. Configurația WordPress de prețuri nu este modificată și nu devine automat sursă de ofertare. Clientul diagnostic blochează send_booking și platit înainte de transport. Nicio rezervare, plată sau promisiune de cameră fizică nu rezultă din panoul Channel manager. Calea separată de test administrativ din 1.8.0 este documentată în BOOKING_TEST.md și nu se activează prin acest panou.

## Testare

AQ_TEST_CHANNEL=1 extinde fixture-ul WordPress izolat din aquarius_laravel_test/aq_editor_test_. Toate răspunsurile HTTP sunt simulate, iar HTTP extern este blocat în fixture. Sunt verificate ID-urile/propunerile, confirmarea și rollback-ul, păstrarea foto/tarifelor, concurența, stocarea cheilor, metodele blocate, redacția, precizia banilor/ID-urilor mari, lipsa retry-ului și statutul ofertelor grupate. Previzualizarea channel.html și testele browser nu transmit formulare către un site real.

## Diagnostic 1.6.2

Formularul păstrează ultimul scenariu valid și raportul arată adulții și vârstele copiilor trimise efectiv. Parametrii cererii rămân checkin/checkout ISO, adulti, copii și varste_copii. Calendarul disponibil nu confirmă eligibilitatea unei oferte pentru ocuparea și planul cerut. Motivul incidentului real nu poate fi dedus din vechiul cod generic pms_rejected; trebuie repetată verificarea după instalarea corecției. Nu au fost folosite chei sau apeluri reale în teste.

## Lista de asociere 1.7.0

Alegerile sunt construite exclusiv din ultimul raport cu calendar și oferte reușite pentru conexiunea curentă. Raportul nou include revizia conexiunii; un raport 1.6.2 poate fi reutilizat numai dacă revizia completă încă se potrivește. Lista nu constituie cache pentru booking și nu dovedește eligibilitatea ofertei pentru o rezervare viitoare. Nu se inventează apeluri de inventar sau date lipsă. Schimbarea conexiunii invalidează alegerile și confirmările bazate pe oferte.

La salvare, serverul rezolvă perechea din lista observată, verifică amprenta listei și numele de calendar și repetă validarea sub lock. Nu are încredere în ID-uri completate prin JavaScript. Reîmprospătarea nereușită nu șterge asocierile deja salvate; modificarea listei într-un alt tab cere reîncărcare pentru o selecție nouă. Nu se auto-selectează o ofertă după asemănarea numelui. Datele istorice rămân păstrate.

## Mesaje pentru clienți

`aq_channel_public_notice(WP_Error)` produce numai coduri publice și texte fixe pentru sejur minim, ocupare, indisponibilitate, selecție invalidă și indisponibilitate tehnică. Nu returnează explicația furnizorului, mesajul privat al erorii, ID-uri, chei sau date din raport. Numărul minim de nopți este extras numai când explicația confirmă explicit o valoare unică în nopți; valorile ambigue, exprimate în zile sau negate/condiționate primesc mesajul general. Panoul oferă o previzualizare lângă explicația redactată.

Tema actuală trimite spre contact și nu execută o căutare publică în PMS. Funcția este pregătită pentru viitorul formular și nu introduce un endpoint public, nu activează rezervările și nu publică raportul administrativ.

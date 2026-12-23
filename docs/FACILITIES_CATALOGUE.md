# Catalog facilități Aquarius — versiunea 1.4.1

Completare cerută de proprietar pe baza proiectului și a surselor publice ale hotelului. Proprietarul a reconfirmat piscinele, cele patru saune, sala fitness, terenurile de fotbal/minifotbal/tenis și aBistro. Piscina exterioară este disponibilă exclusiv în sezonul de vară. Wi-Fi și minibarul provin din configurația existentă aprobată.

Cele 41 de definiții nu sunt o listă de servicii inventate. Detaliile documentate doar în arhivă sunt importate inactive, pentru revizuire. Nu sunt importate tarife, capacități, dimensiuni, temperaturi sau reguli medicale istorice. Nicio includere în tariful camerei nu este dedusă pentru SPA, sport, restaurant sau mic dejun.

| Element | Grup | Stare la creare |
|---|---|---|
| Wi-Fi | hotel / Internet și conectivitate | Activ (configurație existentă) |
| Parcare | hotel / Acces și transport | Inactiv — de revizuit |
| Minibar | room / Confort și băuturi | Activ (configurație existentă) |
| Piscină interioară | spa / Piscine | Activ (confirmat de proprietar) |
| Piscină exterioară | spa / Piscine | Activ (confirmat de proprietar) |
| Saună uscată | spa / Saune | Activ (confirmat de proprietar) |
| Saună cu sare | spa / Saune | Activ (confirmat de proprietar) |
| Saună umedă | spa / Saune | Activ (confirmat de proprietar) |
| Saună cu infraroșu | spa / Saune | Activ (confirmat de proprietar) |
| Dușuri în zona SPA | spa / Igienă și confort | Inactiv — de revizuit |
| Sală de fitness | fitness / Fitness | Activ (confirmat de proprietar) |
| Terenuri de sport | fitness / Sport în aer liber | Activ (confirmat de proprietar) |
| Restaurant aBistro | restaurant / Restaurant | Activ (confirmat de proprietar) |
| Mic dejun | restaurant / Mic dejun | Inactiv — de revizuit |
| Aer condiționat | room / Climatizare | Inactiv — de revizuit |
| Frigider | room / Confort și băuturi | Inactiv — de revizuit |
| Smart TV | room / Internet și divertisment | Inactiv — de revizuit |
| Pat matrimonial | room / Paturi și odihnă | Inactiv — de revizuit |
| Canapea extensibilă | room / Paturi și odihnă | Inactiv — de revizuit |
| Paturi suprapuse | room / Paturi și odihnă | Inactiv — de revizuit |
| Dormitor separat | room / Compartimentare | Inactiv — de revizuit |
| Zonă de zi | room / Compartimentare | Inactiv — de revizuit |
| Fereastră de mansardă | room / Compartimentare | Inactiv — de revizuit |
| Halat de baie | room / Baie și confort | Inactiv — de revizuit |
| Papuci de cameră | room / Baie și confort | Inactiv — de revizuit |
| Articole de toaletă | room / Baie și confort | Inactiv — de revizuit |
| Cameră pentru nefumători | room / Confort și reguli | Inactiv — de revizuit |
| Aparat pentru abdominali | fitness / Echipamente de forță | Inactiv — de revizuit |
| Aparat pentru oblicii abdominali | fitness / Echipamente de forță | Inactiv — de revizuit |
| Aparat pentru fluturări | fitness / Echipamente de forță | Inactiv — de revizuit |
| Presă multifuncțională | fitness / Echipamente de forță | Inactiv — de revizuit |
| Aparat multifuncțional | fitness / Echipamente de forță | Inactiv — de revizuit |
| Bancă Scott | fitness / Echipamente de forță | Inactiv — de revizuit |
| Bancă pentru împins | fitness / Echipamente de forță | Inactiv — de revizuit |
| Bancă pentru lombari | fitness / Echipamente de forță | Inactiv — de revizuit |
| Aparat pentru fesieri | fitness / Echipamente de forță | Inactiv — de revizuit |
| Bare pentru antrenament | fitness / Echipamente de forță | Inactiv — de revizuit |
| Gantere | fitness / Echipamente de forță | Inactiv — de revizuit |
| Bicicletă fitness | fitness / Echipamente cardio | Inactiv — de revizuit |
| Bicicletă eliptică | fitness / Echipamente cardio | Inactiv — de revizuit |
| Spațiu pentru conferințe în aBistro | services / Evenimente și business | Inactiv — de revizuit |

## Import și păstrarea editărilor

La prima accesare administrativă după update, importul catalogului existent rulează înainte de completarea facilităților. În instalările noi, completarea așteaptă existența inventarului inițial de camere, astfel încât Wi-Fi/minibarul existente să poată fi reutilizate. Numai un administrator poate porni operațiunea.

Numele și aliasurile (cu normalizare RO), titlurile surselor vechi și cheile permanente ale importului identifică înregistrările deja existente. Se păstrează UUID-ul, slugul, categoria, textele, iconița, regimul, programul, activarea și toate asocierile. Nu se reactivează înregistrări dezactivate și nu se schimbă valorile comerciale editate de proprietar. Importul nu modifică opțiunile generale, secțiunile, tarifele, galeriile sau dotările selectate ale camerelor. Noile elemente nu se aplică automat tuturor camerelor.

Operațiunea este tranzacțională și folosește același lock ca editorul central. Markerul de finalizare se salvează numai după verificarea scrierilor. La eroare se revine la starea anterioară și următoarea accesare administrativă reîncearcă. Cheile private de proveniență evită duplicatele și dacă markerul se pierde după redenumirea elementelor. Aceste metadate nu sunt exportate public.

## Surse

- Configurația aprobată existentă: `plugins/aquarius-hotel/data/hotel.json` (Wi-Fi / minibar).
- [Camere Aquarius](https://aquarius-center.ro/camere/) și arhiva publică selectată în proiect.
- [Saunele Aquarius](https://aquarius-center.ro/saunele-aquarius/).
- [Piscine](https://aquarius-center.ro/piscina/).
- [Fitness](https://aquarius-center.ro/fitness/).
- [Terenuri de sport](https://aquarius-center.ro/terenuri-de-sport/).
- [aBistro](https://aquarius-center.ro/abistro/).

Paginile vechi pot fi vizibile numai în cache-ul motorului de căutare; homepage-ul actual este landingul provizoriu. Confirmarea proprietarului prevalează față de disponibilitatea istorică. Programele zilnice și tarifele rămân de confirmat.

## Verificare

`AQ_TEST_FACILITIES_SEED=1`, împreună cu `AQ_TEST_CATALOG=1`, adaugă cazurile de completare la fixture-ul WordPress izolat. Sunt testate aliasurile, păstrarea UUID-urilor/editărilor/inactivării, condiția de vară, datele istorice inactive, lipsa modificărilor în galerii/tarife/asocieri, rollback, reîncercare, idempotență și recuperare după pierderea markerului.

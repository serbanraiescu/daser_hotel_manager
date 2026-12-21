Aquarius — Website în pregătire, 1.2.0

INSTALARE
WordPress > Module > Adaugă modul nou > Încarcă modul > alege aquarius-coming-soon.zip > Instalează acum > Activează.
Nu extrage ZIP-ul în public_html și nu modifica index.php. Nu lăsa index.html din landingul Astro în rădăcina WordPress.

UTILIZARE
Activarea afișează landingul pentru vizitatori. Numai utilizatorii cu manage_options (administratorii unei instalări normale) văd site-ul real și pot folosi editorul. Autentificarea, wp-admin, AJAX și cron rămân disponibile. Testează public într-o fereastră incognito.
Nu există setări noi sau date salvate în baza de date. Pentru lansare dezactivează pluginul din Module și golește cache-urile. Landingul nu depinde de tema activă, Astro, Composer, Node sau servicii externe.

INDEXARE ȘI RĂSPUNSURI
Noindex/nofollow pe landing; robots.txt virtual interzice accesul crawlerelor, sitemapul nativ este oprit. Homepage-ul răspunde 200. Celelalte rute publice WordPress, inclusiv căutare și feeduri, afișează landing cu 503/Retry-After 3600. REST API este restricționat cu 503 pentru cei fără drepturi administrative; editorul admin autentificat cu nonce REST rămâne funcțional. La dezactivare toate aceste filtre dispar. Eventuala setare WordPress „Descurajează motoarele de căutare” trebuie verificată separat la lansare.

CACHE ȘI LIMITE
Pluginul cere no-cache și definește DONOTCACHEPAGE. Un cache de hosting/CDN sau advanced-cache.php poate răspunde înainte de încărcarea pluginurilor: golește-l la activare/dezactivare și exclude paginile HTML din cache cât lucrăm; nu servi pagini autentificate vizitatorilor. Un robots.txt fizic are prioritate față de filtrul WordPress și trebuie verificat separat. Pluginul nu configurează hostingul și nu este un control de acces la fișierele Media: URL-urile imaginilor încărcate pot rămâne publice. Nu încărca documente private în Media.

CONȚINUT
Contactele provin din auditul existent al hotelului; reconfirmă telefoanele și adresa înainte de folosirea publică. Emailul a fost omis din cauza surselor contradictorii. Fotografia este din arhiva hotelului, cu aprobarea finală a proprietarului necesară. Nu sunt tarife, rezervări online, plăți, analytics sau cookie-uri proprii landingului.

LICENȚE
Cod plugin GPL-2.0-or-later. Fonturi locale Inter și EB Garamond: vezi licențele incluse. Identitatea vizuală și fotografiile aparțin deținătorilor lor; nu sunt acordate drepturi de reutilizare.

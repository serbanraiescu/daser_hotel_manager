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

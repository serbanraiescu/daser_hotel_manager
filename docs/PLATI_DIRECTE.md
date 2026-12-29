# Plată prin site și înregistrare în 5starDesk

## Ce este documentat

- WordPress poate stabili valoarea comenzii și poate trimite oaspetele la pagina de plată găzduită de EuPlătesc. Procesatorul documentează notificarea directă către server și verificarea stării tranzacției. [Documentația comerciantului EuPlătesc](https://manager.euplatesc.ro/v3/?page=docs)
- Documentația API pentru Aquarius descrie acțiunea `platit` la pagina 10. Ea primește identificatorul rezervării întors de `send_booking`, suma încasată în RON și tipul de plată, de exemplu card. Apelul înregistrează o încasare pentru o rezervare existentă.

## Fluxul propus

1. Revalidăm oferta și disponibilitatea, apoi obținem o rezervare în 5starDesk sau o blocare care garantează disponibilitatea pe durata plății. Confirmăm cu furnizorul cum se evită proforma sau linkul de avans generat automat pentru acest flux și cum se eliberează stocul pentru plățile abandonate.
2. WordPress calculează avansul configurat sau totalul sejurului în bani întregi. Trimite suma exactă și referința unică a comenzii la EuPlătesc. Oaspetele introduce datele cardului pe pagina procesatorului.
3. La notificarea EuPlătesc validăm semnătura, comerciantul, suma, moneda și referința comenzii. Folosim un identificator unic al tranzacției pentru a înregistra o singură dată încasarea. La întoarcerea oaspetelui afișăm starea verificată pe server.
4. După confirmarea încasării trimitem către `platit` suma efectiv încasată și ID-ul rezervării. WordPress calculează soldul și afișează starea parțială sau integrală. Un timeout la înregistrarea PMS intră la reconciliere până putem verifica dacă plata a fost deja înscrisă.

## Ce rămâne de confirmat înainte de implementare

- Cu 5starDesk, permisiunea apelului pe contul hotelului, cumularea mai multor încasări, evidența soldului, deduplicarea după referința tranzacției sau o metodă de citire pentru reconciliere. Confirmăm și cum se tratează notificările către oaspeți și anulările.
- Cu EuPlătesc, disponibilitatea terminalului direct al hotelului, mediul de test și cardurile de vacanță activate pentru acest terminal.
- Testăm avansul, plata integrală, refuzul, abandonul, notificările duplicate și cazul în care 5starDesk nu răspunde după încasare. Verificăm separat rambursările și actualizarea în 5starDesk.

Acest document descrie o opțiune de integrare. Publicarea lui nu activează plățile și nu execută scrieri în 5starDesk.

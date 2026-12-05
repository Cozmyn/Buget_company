# Etapa 4 — Cheltuieli, facturi, plăți
## Fluxuri
- Registru în secțiunea existentă Cheltuieli și facturi: Facturi de cumpărare / Cheltuieli manuale. Perioada globală selectează documentele cu alocare în perioada respectivă (manuale: luna bugetară). Filtre furnizor, categorie, departament, centru, stare, căutare; chipuri, sortare, 25/pagină, 3 totaluri. Totalurile registrului de facturi însumează documentele integrale selectate; realizatul bugetar însumează doar alocările în perioada respectivă. Nu confunda aceste valori.
- Factură: 1 Date factură, 2 Linii (cantitate, preț unitar, TVA, categorie și dimensiuni), 3 Distribuție pe luni și atașament. Totalurile se calculează din linii; alocările fiecărei linii trebuie să coincidă exact cu totalul ei în RON. Distribuție uniformă exactă sau editare lună/sumă. Preview impact înainte de salvare, fără scriere în buget.
- Cheltuială manuală: dată, lună bugetară, descriere, categorie, departament, centru, furnizor opțional, total brut/TVA în RON, status și document privat. Draft și finalizată, cu anulare.
- Drafturile se pot edita și finaliza. Documentele finalizate nu sunt rescrise; anularea este permisă dacă nu există plăți/stornări active, altfel se corectează înregistrările. Audit pe câmp și istoric în drawer.
- Plăți manuale: data, suma în moneda facturii, metoda, cont/casă, notă și document; respinge supraplata, recalculează automat statusul, permite anularea înregistrării plății cu audit. Nu execută tranzacții și nu modifică bugetul.

## Decizii financiare, de confirmat înainte de producție
- Baza statistică este configurabilă per companie, brut sau net, conform deciziei definitive de mai jos (implicit brut). TVA este procent configurabil pe linie (nu se impun cote legale sau tratament fiscal); subtotalul și TVA se rotunjesc half-up pe linie. Preț unitar cu 2 zecimale, cantitate cu 4, procent TVA cu 2.
- RON, EUR, USD, GBP, CHF (monede cu două zecimale). Curs RON/unitate introdus manual, 6 zecimale, stocat pe document. RON = 1. Conversie per linie brută, rotunjită la bani; total bugetar = suma liniilor convertite, nu reconversia totalului agregat. Plățile sunt în moneda facturii; sumarul RON folosește cursul fix al documentului, fără diferențe de curs contabile.
- Storno: document pozitiv ca stocare, negativ în realizat. Factura originală finalizată, același furnizor, monedă și curs; limita cumulată a documentului și dimensiunilor. Corecția poate fi în altă lună. Stornările reduc restul original, nu constituie plată. Dacă factura a fost deja plătită, soldul creditor este afișat statistic, fără rambursare automată. Storno manual referă cheltuiala originală cu aceleași dimensiuni. Documentele normale și stornările nu se dublează în realizat.
- Realizatul din ExpenseVarianceQuery include alocări de facturi finalizate/plătite și cheltuieli manuale finalizate, minus stornări. Draft/anulat/șters excluse. Plățile nu intră. Panoul și Plan vs Realizat folosesc aceeași sursă. Avertismentul temporar din etapa 3 se elimină după această integrare.
- Lunile închise protejează planul, nu înregistrarea realizatului. Nu există flux de aprobare.

## Fișiere și securitate
- invoice_attachments, invoice_payments.attachment_path și expenses.attachment_path sunt salvate exclusiv pe discul private_documents, validare MIME și max. 10 MB. Descărcare doar prin documents.download după autentificare, tenant și policy. Dacă tranzacția eșuează, fișierul nou este șters; documentele vechi rămân private pentru istoric, fără acces prin URL public.
- Pentru venituri există deja infrastructura privată, iar formularul și testul de upload vor fi implementate în etapa 5.
- Toate scrierile trec prin FinancialWriter și tranzacție cu lock pe companie, validare dimensiuni și autorizare. Nu acceptă company_id din client. Corecțiile sunt limitate la documente din aceeași companie.

## Acceptare
PHPUnit pe SQLite și MySQL, build Vite, lint Blade și Playwright la 1440 × 1000 și 390 × 844. Artefact stage4-screenshots; teste de alocări, TVA/curs, stornări, drafturi, plată fără dublare, documente private, rollback, permisiuni, istoric, registru și wizard. Datele DemoSeeder numai local/testing.
Nu se trece la etapa 5 fără aprobarea utilizatorului. Nu se deployează această versiune în producție; veniturile, rapoartele și exporturile au etape dedicate.

## Verificări suplimentare
- Stornările nu pot depăși nici alocările originale în RON, chiar dacă suma în moneda facturii este corectă și rotunjirea pe mai multe linii ar crea o diferență. Repartizarea liniilor trebuie corectată explicit; nu se ajustează cursul și nu se ascunde diferența.
- Descărcarea unui document lipsă pe disc răspunde 404, păstrând metadatele și auditul.


## Revizie înainte de etapa 5
- Factura normală fără plăți și cu credit integral are starea fully_credited (Stornată integral), nu paid. Originalul rămâne în realizat, storno este scăzut pe perioada alocării lui. La anularea creditului se recalculează starea. Dacă există plăți, soldul creditor este explicit; aplicația nu execută rambursări.
- Drafturi: păstrează ID-urile liniilor și alocărilor existente (alocările se compară după an/lună); update/insert/forceDelete pentru elementele modificate/adăugate/eliminate. Numai copii ai unui draft pot fi șterși fizic; parent-ul rămâne draft până la finalizarea tranzacției. Auditul ștergerii include o copie a câmpurilor pe factura părinte, fără căi private. Documentele finalizate nu sunt editabile direct.
- Atașamentele draft se pot elimina/înlocui la salvare; un nou fișier poate fi adăugat separat la factură. Pentru cheltuieli manuale, uploadul înlocuiește documentul existent. Audit fără căi private. Fișierele înlocuite/eliminate se curăță numai după commit și doar dacă nu mai sunt referite în niciunul dintre cele patru tabele, inclusiv în istoricul soft-deleted. Fișierele noi se curăță la rollback.
- Curățare orfani: php artisan documents:prune-orphans (simulare); php artisan documents:prune-orphans --apply (ștergere efectivă, vârstă minimă 24 h). Rulează din CLI cu acces la aplicație; opțional cron cPanel după instalarea finală. Nu pornește automat cron sau worker. Nu șterge fișiere încă referite.
- Luni închise: avertisment vizibil înainte de salvare și în detaliu, pentru facturi și cheltuieli manuale; nu blochează realizatul și nu modifică planul.
- Decizie definitivă: setarea companiei statistical_basis = gross / net, implicit gross pentru compatibilitate. Net = fără TVA, brut = inclusiv TVA, nu reprezintă un calcul de TVA deductibilă individual. Se păstrează ambele sume; alocările introduse sunt brute în RON, netul se distribuie proporțional după alocările brute, cronologic, prin rotunjire cumulativă exactă, fără float. Conversia netă se face la cursul fixat pe document. Facturile, plățile și soldurile furnizorilor rămân brute. Statistica bugetului, impactul, detaliile, graficele și viitoarele rapoarte/exporturi folosesc StatisticalBasis; veniturile existente folosesc aceeași bază. Conform consolidării din REGULI.md, baza se poate alege înainte de existența planului sau documentelor, după care schimbarea este blocată. Planul nu se convertește automat. Stornările nu depășesc totalul, TVA, netul sau alocările RON originale.
- Migrarea verifică reconcilierea alocărilor existente înainte de adăugarea coloanei net_amount_minor; oprește upgrade-ul dacă găsește linii nereconciliate. Se recomandă backup și test pe o copie înainte de producție.

- Șterge draftul elimină fizic și documentul părinte, cu audit păstrat; documentele finalizate nu pot fi șterse fizic. Schimbarea permisă a bazei TVA înainte de existența datelor financiare invalidează revizia unei grile deschise anterior.

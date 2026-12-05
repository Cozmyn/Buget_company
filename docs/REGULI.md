# Reguli obligatorii — Buget Company

Acest fișier este contractul permanent de implementare. Specificațiile originale prevalează. Nu se extinde produsul fără acordul utilizatorului.

## Arhitectură și securitate
- Laravel 12, PHP >=8.2, MySQL, Blade + Livewire, Tailwind, Fortify, ApexCharts local. Hosting shared cPanel. Nicio dependență de Docker, Redis, worker permanent, API extern, bancă, e-Factura, OCR, aprobări sau contabilitate completă.
- Exact 7 secțiuni principale, în ordine: Panou general, Buget, Venituri, Cheltuieli și facturi, Rapoarte, Nomenclatoare, Setări. Fiecare are componentă Livewire proprie; Workspace este baza comună și shell-ul este în Blade.
- CompanyContext din utilizatorul autentificat și company_users (un utilizator = o companie). Toate modelele de business folosesc BelongsToCompany. Fără context: citire zero, scriere interzisă. Nu accepta company_id din request. Autorizează fiecare acțiune, inclusiv Livewire, export și fișier. Global scope nu înlocuiește politicile. Fără withoutGlobalScopes sau query DB neizolat în fluxul utilizatorului; verifică actualizările bulk și FK compuse cu company_id. Admin și Utilizator; rolurile sunt gestionate în etapa 2.
- Sumele stocate integer bani, unsigned BIGINT și limite PHP int; rotunjire half-up la intrare, fără float în calcule monetare, format 12.500,00 lei. Soft deletes pentru bugete, venituri, cheltuieli, facturi; audit al modificărilor importante.
- Period(year:int, month:?int), null = tot anul. Un singur serviciu de perioadă. Datele se selectează pe interval [start,endExclusive).
- Cheltuieli = alocări de linii ale facturilor finalizate/plătite parțial/plătite; exclude draft, anulat și soft-deleted. Plățile nu consumă încă o dată bugetul. Bugetul rămâne plan independent. Cheltuielile manuale intră în calcul după etapa 4, fără dublare.
- Abatere cheltuieli = realizat minus buget; sold = buget minus realizat; procent = realizat / buget * 100. Sub 80% favorabil, 80–100% atenție, peste 100% depășire. La buget zero, procent nedefinit (nu 0% fals); realizat pozitiv = depășire fără plan. Venit favorabil când realizat >= plan; profit simplu = venituri minus cheltuieli.
- Etapa 1 a folosit date demo fără TVA; regula definitivă TVA/curs este stabilită în etapa 4, mai jos.

## Design
- Fundal #F8FAFC, carduri albe, radius 12px, umbră discretă; Inter, tabular-nums, spațiu alb, contrast accesibil, icon + text la stări, ținte >=44px. Culoare semantică: Buget #CBD5E1, Realizat #1E3A8A, Venituri/favorabil #16A34A, Cheltuieli #EA580C, Atenție #CA8A04, Depășire #DC2626. Pentru text mic sunt permise nuanțe mai închise doar pentru contrast; graficele folosesc culorile exacte.
- Fără pie/3D/animații lungi; maximum 5 culori, 2–3 linii, stroke 2–3px, axe clare, puține grile. Top 6 + Altele. Nu adăuga widgeturi decorative sau pagini.
- Selectoare globale An/Lună în topbar; desktop sidebar; mobil 4 iconuri, numai KPI + un grafic, tabele ca carduri.
- Panou: alertă doar pentru depășiri; exact 5 KPI (Venituri realizate, Cheltuieli realizate, Profit, % buget cheltuieli folosit, Sold rămas), comparație plan și săgeată; coloane grupate 12 luni, toggle Cheltuieli/Venituri/Ambele și profit cumulat; bare categorii Top 6 + Altele, Top 5 depășiri; max 5 facturi scadente în 14 zile. Pe mobil ascunde graficele secundare și facturile.
- Buget: Editare plan / Plan vs Realizat. Grilă 12 luni, grupuri pliabile cu total, coloană categorie fixă, Tab, editare directă, Copiază din anul trecut, Import CSV, Distribuie uniform, Salvează. Comparare: Buget | Realizat | Diferență lei | Diferență % | Stare; drawer cu facturi.
- Facturi: Data, Furnizor, Nr. factură, Categorie, Total, Plătit, Stare; o bară de filtre, chipuri, 3 totaluri, 25/pagină, sortare vizibilă; 3 pași Date factură → Linii → Distribuție pe luni și atașament; drawer impact live. Venituri în verde, opțiune recurent lunar, mini grafic plan vs realizat.
- Rapoarte: exact 6 carduri: Buget vs Realizat lunar, Venituri vs Cheltuieli, Cheltuieli pe categorii, Cheltuieli pe furnizori, Departamente și centre de cost, Explicația abaterii (waterfall). Filtre, grafic, tabel, export Excel/PDF. Clasamentele Top 10 funcționale rămân în rapoarte, nu widgeturi noi.
- Interfață și validări în română, skeleton, empty state cu acțiune reală, toast la salvare, fără dark mode sau fotografii decorative.

## Verificare și lucru etapizat
- Exact șapte etape, fără trecerea la următoarea fără aprobare explicită. Commit-uri mici, criterii verificabile, rezultate și blocaje documentate.
- Înainte de aprobare: build Vite, test suite, migrare, capturi desktop/mobil și verificare a accesibilității și calculelor. Nu prezenta codul publicat drept runtime verificat.
- DemoSeeder se rulează explicit numai local/testing, date pe 12 luni, cont demonstrativ niciodată în producție. Nu afișa valori fictive în producție.
- Teste obligatorii: izolare companii, FK între companii, varianță, praguri, buget zero, rotunjire, perioade, statusuri, soft deletes și lipsa dublării.

## Invariante adăugate înainte de etapa 3
- Liniile bugetului: exact una dintre expense_category_id / income_category_id este nenulă. CHECK în MySQL 8.0.16+, echivalent prin trigger INSERT/UPDATE în SQLite. Cele două chei unice existente asigură unicitatea fiecărui tip de linie inclusiv la soft delete. La recreare se restaurează/actualizează linia existentă, nu se inserează o dublură. Testele folosesc SQL direct, nu doar Eloquent.
- Corecții: document_type normal/storno pentru facturi, venituri și cheltuieli manuale. Sumele absolute rămân unsigned BIGINT, iar storno se scade exact o dată din realizat. Bugetul rămâne nenegativ. Realizatul lunar net poate fi negativ; graficul trebuie să afișeze și valori sub zero. În etapa 4 se validează referința la documentul original, totalurile liniilor/alocărilor și relația cu plățile; în etapa 5 se integrează stornările veniturilor. Nu se transformă o plată într-o cheltuială.
- Venituri: date este obligatorie; received_date poate fi null. Nu stoca year/month în incomes. IncomeRecognition derivă perioada și interogările din regula companiei; la data încasării fără received_date venitul nu apare în perioada realizată. Schimbarea regulii recalculează statisticile istorice; interfața trebuie să explice acest efect.
- Documente: exclusiv discul private_documents (storage/app/private/documents), căi relative generate companies/{company_id}/{uuid}.{ext}, MIME/limită 10 MB. Acces numai prin ruta documents.download cu lookup scoped + policy și verificarea căii. Fără URL public, storage:link sau acces direct la fișier. invoice_attachments.path, incomes.attachment_path, expenses.attachment_path, invoice_payments.attachment_path urmează același contract. În etapele 4–5 se testează upload, rollback/ștergere logică, download, fișiere lipsă și tenant străin pentru fiecare formular.
- Verificare înainte de aprobarea etapei 2: PHPUnit SQLite/MySQL, build, Playwright cu două contexte de browser și înregistrare reală a unei a doua companii, editare străină respinsă HTTP 404, captură desktop Nomenclatoare. Revizuire manuală separată a capturii și a fluxurilor; nu se confundă CI automat cu inspecția manuală.

## Contractul editorului bugetar
- Editorul salvează tranzacțional doar celulele schimbate din contextul an/tip/departament/centru, cu validare și controlul reviziei. Nu suprascrie în tăcere un plan modificat din altă sesiune. Importul, copierea și distribuția sunt draft până la salvare.
- Luna închisă este comună tuturor centrelor și ambelor tipuri de buget din companie; actualele nu sunt blocate. Redistribuirea păstrează valorile lunilor închise și totalul exact.
- Tabelele de comparație folosesc datele reale disponibile, fără amestec de venit și cheltuială, cu detaliul alocărilor și stornărilor. Procentul diferenței nu este procentul de utilizare. Categoria inactivă rămâne în istoric, dar nu acceptă modificări noi.
- Niciun workflow de facturi/venituri, plăți sau export Excel nu se declară implementat în etapa 3. Vezi docs/etapa-3.md.

## Contractul cheltuielilor și facturilor — etapa 4
- FinancialWriter este calea comună de scriere: autorizare, tranzacție, lock companie, FK și dimensiuni active. Facturile au totaluri calculate din linii, alocări RON reconciliate exact. Cheltuielile manuale intră o singură dată în realizat. Plățile schimbă soldul/statusul, nu planul sau realizatul.
- Valute RON/EUR/USD/GBP/CHF, curs manual cu 6 zecimale fix pe document, conversie exactă pe linie, fără preluare automată sau contabilitate fiscală. Baza statistică brut/net se configurează per companie.
- Stornări cu referință la original, limită cumulată per document/dimensiune, semn negativ în realizat, sold creditor separat. Drafturile editabile, finalizatele prin anulare/corecție documentată.
- Documentele private sunt stocate numai prin PrivateDocuments; rollback curăță fișierele nou scrise. Nu folosi storage public pentru nicio factură, plată sau cheltuială. Venituri: verificarea uploadului efectiv rămâne etapa 5.


## Contract definitiv TVA și drafturi
- StatisticalBasis este sursa unică a bazei statistice pe companie: gross (implicit) / net. În statisticile veniturilor și cheltuielilor: brut = suma integrală; net = fără TVA. Alocările facturilor păstrează amount_minor brut și net_amount_minor în RON; netul este proporțional, cu rotunjire cumulativă exactă. Aceeași bază în buget, impact, dashboard, detalii, toate rapoartele și exporturile. Registrul de documente/plăți rămâne brut, etichetat distinct. Planul se introduce în baza aleasă, nu se convertește automat la schimbarea setării. Istoricul realizat se recalculează; audit al setării.
- Starea fully_credited este pentru factura integral stornată fără plăți. Include originalul în realizat și scade documentele storno; nu confunda rest zero cu plata integrală. Cazul trebuie păstrat în filtre, rapoarte și teste.
- Drafturi: diferențiere după ID de linie și an/lună a alocării, păstrează identitățile, ștergere fizică exclusiv în draft cu audit ancorat în documentul părinte. Atașamente șterse/înlocuite doar la salvare; curățare după commit, verificare referințe inclusiv soft-deleted și comandă orfani cu dry-run implicit.
- Luna închisă protejează planul; realizatul rămâne permis cu avertisment vizibil pentru fiecare perioadă afectată. Nu se introduc aprobări.

- Schimbarea bazei TVA invalidează reviziile bugetare vechi. Draftul eliminat fizic păstrează un audit ancorat în ID-ul documentului, fără căi private.


## Contract Venituri — etapa 5
- IncomeWriter este calea comună de scriere: autorizare, tranzacție, lock companie, dimensiuni active, număr de factură unic pe companie, TVA <= brut. Factura de vânzare este înregistrare statistică, nu document fiscal emis de aplicație. Veniturile sunt în RON.
- IncomeRecognition determină data/perioada și statusurile realizate; IncomeStatistics este sursa comună pentru plan, totaluri lunare, categorii, dashboard și viitoarele rapoarte. Nu introduce year/month în incomes. Baza StatisticalBasis este obligatorie; documentele neîncasate pot apărea în registru la data documentului dar nu în realizat dacă regula este received_date.
- Recurența generează explicit drafturi unice (companie, sursă, lună), fără numere inventate, fișiere copiate, încasări sau valori realizate automat. Câmpul recurrence_month este cheie de idempotency, nu perioadă statistică. Stornările nu sunt recurente. Nu există worker obligatoriu.
- Corecțiile veniturilor: original normal, aceleași dimensiuni/client/tip, limite cumulate brut/net/TVA. Drafturile editabile și șterse fizic cu audit; finalizatele se corectează prin storno/anulare, data încasării se modifică separat cu audit. Atașamentele respectă PrivateDocuments și OrphanDocuments.
- Panoul general primește KPI reale pentru venituri și profit simplu; restul dashboard-ului și exporturile sunt etapa 6. Nicio secțiune principală suplimentară.


## Contract raportare — etapa 6
- ReportEngine folosește ExpenseVarianceQuery, IncomeStatistics și StatisticalBasis. ReportSelection validează filtrele pe companie. Afișarea și exportul provin din același dataset; sume în bani întregi; conversie în lei numai la afișare. Nu suma plățile cu realizatul și nu aduna documente întregi când sunt alocate parțial pe perioadă.
- Exact șase carduri; niciun modul suplimentar. Furnizor/stare fără plan corespondent: nu calcula abatere artificială. Waterfall însumează toate contribuțiile semnate, inclusiv Altele. Dashboard-ul avertizează și la depășiri de categorie/lună când totalul este sub plan. Scadențe 14 zile de la data curentă, rest brut, maximum 5.
- Exporturi XLSX/PDF autentificate, date live, private/no-store, limite explicite fără trunchiere, text explicit în XLSX pentru a preveni formula injection. Documentele/fișierele private nu sunt expuse în export. Vezi docs/etapa-6.md.

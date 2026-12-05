# Etapa 6 — Dashboard și rapoarte avansate

## Panou general
Ordinea este strictă: alertă doar pentru depășiri; exact cinci KPI (venituri, cheltuieli, profit, utilizare, sold); grafic anual 12 luni cu comutator Cheltuieli/Venituri/Ambele și profit cumulat de la începutul anului; două grafice secundare (Top 6 categorii + Altele, Top 5 abateri pozitive); maximum cinci facturi scadente în următoarele 14 zile. Pe mobil rămân KPI și un singur grafic (plus alerta când există).
Alerta detectează depășirea categoriei pe perioada selectată, depășirile categorie/lună și depășirea totalului lunar, chiar dacă totalul anual este sub plan. Fereastra scadențelor este relativă la ziua curentă, independentă de selectorul bugetar; restul de plată este brut în moneda documentului, calculat după plăți și stornări.
Graficul anual păstrează cele 12 luni și evidențiază luna globală. KPI și graficele secundare respectă perioada globală.

## Cele șase rapoarte
1. Buget vs Realizat lunar: tip venit/cheltuială, plan, realizat, diferență, procent și total pentru selecție.
2. Venituri vs Cheltuieli: plan și realizat pentru ambele tipuri, profit planificat și efectiv, grafic combinat.
3. Cheltuieli pe categorii: categorie/subcategorie, comparație și detalii documente/alocări; filtre furnizor/stare.
4. Cheltuieli pe furnizori: clasament, detaliu factură/lună/categorie/centru; cheltuielile manuale fără furnizor apar separat.
5. Departamente și centre de cost: comutator grupare, tip venit/cheltuială, plan/realizat/abatere.
6. Explicația abaterii: waterfall de la buget la realizat, contribuțiile semnate pe categorie, 6 cele mai mari în valoare absolută + Altele, tabel complet.
Toate folosesc perioada globală, filtre de departament/centru; categorie unde este relevantă. Filtrul categorie selectează categoria exactă, nu atribuie automat subcategorii; pentru părinți, opțiunea direct înseamnă numai înregistrările directe. Rapoartele de categorii și furnizori permit filtrare suplimentară după furnizor și stare realizată. Nu există buget pe furnizor/stare: când filtrele nu au corespondent bugetar, afișează numai realizatul, nu inventa o abatere. Topurile sunt sortate descrescător; tabelul include toate pozițiile. Altele reconciliază exact totalurile. Niciun grafic circular/3D.

## Exporturi
- Fiecare dintre cele șase rapoarte are Excel .xlsx și PDF, cu același contract de date, filtre și totaluri, plus detaliile documentelor când raportul le conține.
- Din Buget, Venituri și Cheltuieli și facturi: Excel pentru planul salvat, registrul de venituri, cheltuielile manuale și facturile. Exportă toate pozițiile din selecția filtrată, nu doar pagina curentă. Buget în mod Editare exportă anul complet și dimensiunile selectate; în mod comparație exportă planul perioadei. Nu exportă draftul nesalvat al grilei.
- Exporturile registrului facturilor reprezintă documentul integral selectat, cu moneda, valori brute și sold; raportul pe furnizori reprezintă alocările reale din perioada aleasă, fără multiplicarea sumelor. În exportul registrului de venituri și cheltuieli manuale, coloana Realizat respectă baza TVA și statusurile; celelalte coloane sunt valorile documentului.
- Biblioteci PHP: PhpSpreadsheet ^5.0, Dompdf ^3.1; necesită PHP 8.2+, gd, mbstring, dom, simplexml, xmlreader, xmlwriter, zip, fileinfo, iconv, ctype (plus extensiile Laravel/MySQL existente). Fără servicii externe, remote resources dezactivate. PDF landscape cu DejaVu Sans și antete repetate; Excel tipuri numerice și formule injectate tratate ca text. Valorile peste 15 cifre semnificative în bani sunt păstrate ca text exact, nu rotunjite silențios.
- Limite actualizate: Excel/PDF/CSV au plafoane de rânduri și celule reduse dinamic după memory_limit și max_execution_time. Nu se trunchiază. Vezi [operare-cpanel.md](operare-cpanel.md) pentru praguri și benchmark; verificarea hostingului real rămâne obligatorie. Fișierele temporare Excel sunt eliminate după generare. Download-ul necesită autentificare și context de companie, filtrele sunt verificate, cache-control private/no-store.
- Exporturile sunt generate la cerere din datele actuale. Nu se persistă copii publice. Planul rămâne independent de realizat. Profitul este statistic simplu, nu profit fiscal.

## Validare
PHPUnit pe SQLite și MySQL: reconciliere pe ambele baze TVA, recunoașterea veniturilor, plățile nu dublează realizatul, filtre, waterfall exact, scadențe, export XLSX deschis cu reader și PDF cu semnătură validă, formula injection, acces neautorizat și izolare între companii. Playwright desktop 1440 × 1000/mobil 390 × 844: cinci KPI, toggle grafic, șase carduri, rapoarte și filtre, export efectiv Excel/PDF, layout fără overflow. Capturile și exemplele exportate sunt în artifact stage6-screenshots, numai cu date demo.
Confirmarea utilizatorului precede etapa 7 (optimizare, revizuire finală, instalare cPanel și instrucțiuni). Operațiunile consolidate de import și copiere sunt documentate în [buget-consolidat.md](buget-consolidat.md).

## Consolidare înainte de etapa 7
Regulile comune sunt în [REGULI.md](REGULI.md), iar semantica storno în [Reguli venituri](reguli-venituri.md). Cache-ul scoped al bazei TVA și recunoașterii reduce interogările repetate din grafice și exporturi; baza TVA nu se schimbă pe o companie cu date financiare. Testele compară ambele baze folosind date de test controlate, nu schimbarea interzisă din setări.

## Revizuirea capturilor și pregătirea operațională
Graficele orizontale au etichete de categorie, profitul cumulat are axă distinctă, iar scadențele au coloana Monedă fără total între valute. Filtrul categorie afișează explicit că selectează doar categoria directă. CSV disponibil la toate exporturile; throttle și lock de companie. Vezi [operare-cpanel.md](operare-cpanel.md).

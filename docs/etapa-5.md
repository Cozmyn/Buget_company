# Etapa 5 — Venituri

## Utilizare
- Registrul Venituri permite înregistrare manuală sau factură de vânzare (evidență statistică, nu emitere fiscală/e-Factura), cu dată document, dată încasare opțională, client opțional din nomenclatoare, descriere, categorie finală, departament/centru, valoare brută și TVA în RON, stare, document privat opțional.
- Numărul facturii de vânzare este unic pe companie; obligatoriu la finalizare, opțional în draft. Drafturile nu intră în realizat. Finalizatele pot fi corectate prin storno ori anulare explicită, nu editare directă.
- Data încasării integrale se înregistrează în detaliu, cu audit; eliminarea ei revine la starea Finalizat. Nu există plăți efectuate, încasări parțiale inventate sau tranzacții bancare. Data documentului rămâne neschimbată. Data încasării trebuie să fie între data documentului și azi, inclusiv.
- Setări: regula facturii/documentului sau a încasării și baza statistică brut/net sunt comune întregii companii; baza TVA este blocată după primul plan/document. IncomeRecognition derivă perioada, IncomeStatistics agregă planul și realizatul, StatisticalBasis stabilește suma. Veniturile și profitul din panoul general sunt conectate; dashboard-ul complet și exporturile rămân etapa 6.
- Registrul sub regula încasării arată și documentele fără dată de încasare în perioada datei documentului, însă acestea nu intră în realizatul statistic. Totalurile încasate/neîncasate sunt brute și aferente documentelor din selecție, nu un extras de fluxuri de numerar.
- Mini grafic anual plan vs realizat cu verde și gri, filtre categorie/departament/centru, luna globală evidențiată. Filtrele client, căutare, tip, stare și recurență acționează numai asupra registrului și celor trei totaluri ale acestuia; sortare și 25/pagină.
- Luni bugetare închise: avertisment înainte de salvare și la detaliu; realizatul rămâne permis, planul nu se modifică.

## Venituri recurente
Bifează Recurent lunar pe documentul normal, apoi finalizează-l. Din detaliu, alege o lună strict ulterioară lunii sursei, în fereastra luna curentă + următoarele două luni, și Generează draft lunar. Copiază datele comerciale și sumele din sursă, ziua documentului limitată la ultima zi a lunii. Apariția este unică după companie/sursă/lună, chiar dacă se apasă repetat. Nu generează număr de factură, încasare, atașament sau un venit realizat. Confirmă/editează draftul și finalizează când documentul real există. Oprirea recurenței afectează numai generațiile viitoare; documentele existente rămân. Un draft generat nu poate deveni o a doua sursă sau storno și nu își poate schimba luna documentului. Dacă draftul este șters fizic, luna poate fi regenerată; o apariție anulată rămâne în istoric. Nu necesită cron sau worker.

## Stornări și securitate
Storno se leagă de venitul original normal din aceeași companie, același client/tip/dimensiuni. Limite cumulative brut/net/TVA; contractul complet, inclusiv la încasare, este în [Reguli venituri](reguli-venituri.md).
Atașamente private PDF/imagini până la 10 MB, acces prin politica de companie, eliminare/înlocuire în draft, curățare după commit/rollback și comanda de orfani existentă. Drafturile se șterg fizic cu audit; finalizatele se anulează, nu se șterg fizic. Datele demo sunt numai local/testing.

## Acceptare
Build și lint Blade, PHPUnit SQLite/MySQL, Playwright desktop 1440 × 1000/mobil 390 × 844. Teste: date de recunoaștere, schimbarea brut/net, grafic și comparație, numere duplicate, stornări negative, recurență fără dubluri, izolare între companii, documente private, rollback, avertisment luni închise, 25/pagină. Capturi în artifact stage5-screenshots. Revizuire și confirmare explicită înainte de etapa 6.

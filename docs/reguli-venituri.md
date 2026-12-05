# Reguli de recunoaștere a veniturilor și stornărilor

Acesta este contractul unic pentru semantica veniturilor și stornărilor; implementarea centrală este IncomeRecognition, cu sumele semnate furnizate de StatisticalBasis și DocumentType. Nu este contabilitate fiscală și nu execută plăți.

## Data și semnul

- Document normal: valoare pozitivă.
- Storno: valoare negativă, stocată în bani absoluți, cu referință la originalul din aceeași companie. Limitele brute, TVA și nete cumulate se verifică la finalizare, chiar dacă stornarea nu este încă recunoscută statistic.
- Regula invoice_date: fiecare document finalizat/încasat este recunoscut la propria dată a documentului. Storno reduce realizatul la propria dată, nu la data originalului.
- Regula received_date: documentul normal este recunoscut la data încasării integrale efective. Pentru storno, același câmp received_date reprezintă data restituirii sau compensării efective, denumită Data regularizării în UI. Fără această dată, storno este vizibil în registru la data documentului, dar nu reduce realizatul. Nu se preia data originalului și nu se inventează încasări/regularizări.
- Originalul și creditul se recunosc independent, fiecare o singură dată. Într-o lună creditul poate produce realizat negativ; dacă originalul nu este încă recunoscut, sistemul nu îl marchează automat încasat. Anularea creditului sau eliminarea datei de regularizare îl exclude din realizat când regula aplicabilă o cere. Anularea originalului este interzisă cât timp există stornări finalizate active.
- Draft/anulat: exclus din realizat. Registrul poate afișa documentele neîncasate după data documentului, chiar dacă perioada statistică este alta. Totalurile brute încasate/neîncasate ale registrului sunt documente din selecție, nu un flux de numerar sau un calcul fiscal de creanțe.
- Data încasării/regularizării, dacă este prezentă, trebuie să fie o dată calendaristică între data documentului și azi, inclusiv. Regula este independentă de setarea de recunoaștere. Nu se înregistrează avansuri anterioare documentului în acest model statistic.
- Toate veniturile sunt în RON. Brut/net este baza unică pe companie, aleasă înainte de primul plan/document și blocată după apariția datelor. Net înseamnă fără TVA, nu TVA deductibilă parțial.

## Exemplu

| Document | Data documentului | Data încasării / regularizării | Valoare netă |
|---|---|---|---:|
| Factură normală | 10.03.2026 | 20.03.2026 | +1.000 lei |
| Storno | 01.04.2026 | necompletată | -500 lei |
| Storno după regularizare | același document, 01.04.2026 | 04.05.2026 | -500 lei |

La facturare: +1.000 lei în martie, -500 lei în aprilie. La încasare, înainte de regularizare: +1.000 lei în martie, 0 lei în aprilie. După regularizare: -500 lei în mai, total 500 lei. Ultimul rând descrie actualizarea aceluiași storno, nu un document suplimentar.

## Date istorice și upgrade

Validarea noilor scrieri nu rescrie datele deja existente. Înainte de instalarea în producție, verifică pe copia bazei de date înregistrările vechi cu date imposibile și corectează-le numai după verificarea documentelor reale, cu audit. Exemplu de verificare MySQL read-only (rulează din CLI administrativ, cu data curentă corectă pentru fusul Europe/Bucharest):

    SELECT company_id, id, date, received_date
    FROM incomes
    WHERE received_date IS NOT NULL
      AND (received_date < date OR received_date > CURRENT_DATE);

Nu modifica în masă datele de încasare pentru a forța trecerea validării. Nu modifica statistical_basis direct în baza de date pe o companie cu istoric; este necesară migrare controlată și reconciliere.

# Etapa 2 — date, roluri și nomenclatoare
## Implementare
- Toate cele 18 tabele de bază specificate, plus alocări lunare; chei externe compuse cu company_id pentru referințele financiare.
- Toate cele 13 subcategorii de venituri și 72 de subcategorii de cheltuieli în 2 și 10 grupuri. Provisioning tranzacțional la înregistrare; migrarea păstrează ID-urile categoriilor vechi dacă pot fi reutilizate.
- Nomenclatoare: categorii de venituri/cheltuieli, departamente, centre de cost, furnizori, clienți. Filtre, paginare, panou lateral, adăugare/editare/dezactivare; fără ștergere fizică. Categorii cu două niveluri. Centrele nu își schimbă departamentul pentru a proteja istoricul.
- Setări: datele companiei, regula datei facturii/încasării (utilizată în etapa 5), administrarea utilizatorilor. Admin poate gestiona compania, utilizatorii, nomenclatoarele și bugetul; Utilizator poate consulta și înregistra date financiare. Admin nu se poate retrograda singur. Nu există aprobare sau plăți externe.
- Audit per câmp modificat, fără parole sau căi private de fișiere. Observer pentru modelele financiare; operațiunile de administrare folosesc tranzacții și autorizare. Auditul rămâne disponibil în baza de date; afișarea istoricului facturii vine la etapa 4.
- Factory-uri și DemoSeeder local, fără date demo în producție.
## Verificare
Rulați composer install, npm install, npm run build, php artisan migrate, vendor/bin/phpunit și npm run test:visual după DemoSeeder și pornirea serverului. GitHub Actions verifică SQLite, MySQL și browser desktop/mobil. Capturile sunt artifact-uri ale execuției.
## Limite
Tabelele pentru venituri, cheltuieli manuale, plăți și atașamente sunt schema de bază; fluxurile complete, validarea totalurilor, TVA/curs, atașamente private, exporturile și integrarea în calcule vin în etapele 3–6. Nu se deployează această versiune în producție. Nu se începe etapa 3 fără aprobare.

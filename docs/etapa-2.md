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

## Revizuirea integrității înainte de etapa 3
MySQL 8.0.16+ obligatoriu pentru CHECK; SQLite folosește trigger echivalent. Testele încearcă duplicate de venit și cheltuială și ambele combinații invalide de categorii, inclusiv update. Stornările sunt documente cu sume absolute și semn aplicat în agregare; nota de credit nu consumă din nou bugetul. IncomeRecognition elimină redundanța year/month și centralizează intervalele. Regula companiei este dinamică: modificarea ei recalculează trecutul. Fișierele au disc privat dedicat și endpoint autorizat pentru toate cele patru tabele, fără a implementa încă formularele de încărcare.
 
### Revizuire locală / manuală
1. Într-un mediu local cu Composer, PHP 8.2+, PDO MySQL și MySQL 8.0.16+, instalați, construiți frontendul, migrați și rulați DemoSeeder conform etapei 1.
2. Autentificați-vă cu demo@example.test; deschideți Nomenclatoare pe desktop, verificați cele 6 grupuri, căutarea, paginarea, panoul lateral și aspectul la 1440 px.
3. Într-o fereastră privată înregistrați o altă companie. Verificați că dashboardul este gol, furnizorii primei firme lipsesc, iar categoriile implicite sunt independente. Rulați npm run test:visual pentru verificare HTTP 404 la editarea unui ID străin și capturile desktop/mobil.
4. Captura solicitată: artifacts/screenshots/desktop-catalogs.png (viewport 1440 × 1000), disponibilă în artifact-ul stage2-screenshots al execuției CI reușite. Aprobare numai după verificarea manuală a imaginii și a rezultatelor.

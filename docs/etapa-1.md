# Etapa 1 — revizuită
Fundație Laravel 12/Livewire/Fortify, shell responsive și 7 pagini independente. CompanyContext, BelongsToCompany, membership, Period, schema financiară minimală, calculul cheltuielilor din alocările facturilor, teste și DemoSeeder explicit.
 
## Instalare pentru verificare
```sh
composer install
cp .env.example .env
php artisan key:generate
# configurați baza MySQL în .env
php artisan migrate
npm install
npm run build
vendor/bin/phpunit
# strict APP_ENV=local:
php artisan db:seed --class=DemoSeeder
php artisan serve
```
Cont demo: demo@example.test / Demo-Local-2026!. Nu creați acest cont în producție. Seed-ul conține 12 luni de cheltuieli și bugete, fără venituri realizate deoarece modulul de venituri vine ulterior. Pentru cPanel document root public/, HTTPS, APP_DEBUG=false și APP_ENV=production. Nu publicați .env. Nu instalați versiunea intermediară în producție: politicile complete, nomenclatoarele și modulele financiare nu sunt încă implementate.
 
## Decizii și limite
Company_users este sursa unică a apartenenței. Fiecare înregistrare publică creează o companie nouă cu un admin; nu poate revendica o companie existentă. Conturile vechi fără membership nu primesc acces automat. În etapa 2 se completează administrarea utilizatorilor și politicile rolurilor.
 
Categoriile, furnizorii și dimensiunile au schema minimă înainte de UI; CRUD, toate categoriile implicite, factory-urile, auditul și celelalte tabele rămân în etapa 2. Alocările pe luni sunt în RON; regulile TVA/curs și tranzacția de reconciliere total factură/total linii/alocări sunt în etapa 4. Calculele curente acoperă facturile de cumpărare, nu cheltuielile manuale sau veniturile. Nu rulați build/teste în producție.
 
Criterii obligatorii de acceptare: verificare runtime, build Vite, migrare MySQL, test suite, capturi desktop/mobil; vezi [REGULI.md](REGULI.md). Dacă mediul nu le permite, etapa rămâne nevalidată.

# Buget Company

Platformă internă de planificare și control bugetar. Laravel 12, PHP 8.2+, MySQL 8, Livewire, Blade, Tailwind, ApexCharts. Limba română, RON, fără servicii de contabilitate/plată, OCR, API bancare sau e-Factura.

## Stadiu
Etapele 1–6 implementate, etapa 7 pregătire lansare. Acceptarea finală depinde de CI verde pe commitul livrat și probele pe hostingul real. Nu instala pe producție dintr-un commit cu CI eșuat. GitHub Actions generează pachetul buget-company-cpanel numai după verificări trecute.

## Instalare
Pentru cPanel folosește [ghidul de instalare](docs/instalare-cpanel.md), pachetul verificat din Actions, .env.production.example, și [procedurile de operare](docs/operare-cpanel.md). Nu ai nevoie de Node pe hosting dacă folosești frontendul compilat din release. Nu publica .env, vendor, storage privat sau dumpuri.
Pentru dezvoltare locală:
    composer install
    cp .env.example .env
    php artisan key:generate
    # configurează MySQL dedicat în .env
    php artisan migrate
    npm install
    npm run build
    php artisan serve
Demo numai local/testing: php artisan db:seed --class=DemoSeeder. Contul demo nu se utilizează în producție. Pentru primul administrator în producție, php artisan company:create-admin (interactiv).

## Verificări
    composer check-platform-reqs --no-dev
    php artisan app:preflight --production
    php artisan documents:audit
    php artisan finance:audit
    vendor/bin/phpunit
    npm run test:visual
Testele dev și browser se rulează într-un mediu de test, nu pe date de producție. CI testează SQLite și MySQL, exporturi, izolare între firme și restaurarea datelor sintetice. Fișierele lock din pachetul verificat fixează versiunile acelui build.

## Documentație
- [Reguli permanente](docs/REGULI.md)
- [Etapa 1](docs/etapa-1.md), [Etapa 2](docs/etapa-2.md), [Etapa 3](docs/etapa-3.md), [Etapa 4](docs/etapa-4.md), [Etapa 5](docs/etapa-5.md), [Etapa 6](docs/etapa-6.md), [Etapa 7](docs/etapa-7.md).
- [Import consolidat și copiere buget](docs/buget-consolidat.md)
- [Reguli venituri și stornări](docs/reguli-venituri.md)
- [Instalare cPanel](docs/instalare-cpanel.md)
- [Backup, SMTP, resurse, recuperare](docs/operare-cpanel.md)

Dacă cPanel impune directorul public_html, folosește scriptul `php scripts/install-cpanel-public.php` după extragerea aplicației în `$HOME/apps/buget` și crearea subdomeniului cu document root `$HOME/public_html/buget`. Vezi ghidul de instalare.

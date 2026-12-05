# Buget Company

Control bugetar intern pentru firme. Laravel 12 + Livewire + Tailwind + ApexCharts.

## Stadiu
Etapa 1: cod sursă pentru fundația tehnică și vizuală. Verificarea runtime este necesară. Nu utilizați în producție înainte de implementarea izolării companiilor.

## Pornire locală
Necesită PHP 8.2+, Composer 2, MySQL și Node.js 20.19+ sau 22.
```bash
composer install
cp .env.example .env
php artisan key:generate
# configurați MySQL în .env
php artisan migrate
npm install
npm run build
php artisan serve
```
Consultați [documentația etapei 1](docs/etapa-1.md).

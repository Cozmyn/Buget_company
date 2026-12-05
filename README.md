# Buget Company

Control bugetar intern pentru firme. Laravel 12 + Livewire + Tailwind + ApexCharts.

## Stadiu
Etapa 4: registru cheltuieli, facturi pe linii și alocări, plăți, stornări și documente private. Versiunea intermediară nu este pentru producție.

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

Reguli permanente: [docs/REGULI.md](docs/REGULI.md).

[Documentația etapei 2](docs/etapa-2.md).

[Documentația etapei 3](docs/etapa-3.md).

[Documentația etapei 4](docs/etapa-4.md).

[Documentația etapei 5 — Venituri](docs/etapa-5.md).

[Documentația etapei 6 — Dashboard, rapoarte și exporturi](docs/etapa-6.md).

[Regulile veniturilor, stornărilor și recunoașterii](docs/reguli-venituri.md). Consolidare înaintea etapei 7: [REGULI.md](docs/REGULI.md).

[Verificări cPanel, backup și SMTP](docs/operare-cpanel.md) · [Import consolidat și copiere companie](docs/buget-consolidat.md).

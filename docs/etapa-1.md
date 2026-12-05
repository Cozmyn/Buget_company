# Etapa 1 — fundație
Laravel 12, PHP >=8.2, MySQL, Fortify, Blade, Livewire 3, Tailwind 4, ApexCharts și Inter local. Fortify a fost ales în loc de Breeze, ambele fiind permise de specificații.
 
## Instalare pentru verificare
```sh
composer install
cp .env.example .env
php artisan key:generate
# configurați baza MySQL în .env
php artisan migrate
npm install
npm run build
php artisan serve
```
Pentru cPanel, document root trebuie să indice public/. Folosiți APP_ENV=production, APP_DEBUG=false și HTTPS. Nu publicați .env. Nu instalați etapa 1 în producție: izolarea companiilor și rolurile se implementează în etapa 2. Toate modulele financiare sunt momentan stări goale explicite, fără date fictive. Selectorul an/lună persistă în sesiune. Nu este necesar Redis sau un worker.
 
## Criterii de verificare
- Înregistrare, autentificare, deconectare, limitare încercări.
- Toate cele șapte rute protejate de autentificare.
- An/lună persistente între secțiuni.
- Navigare mobilă cu patru iconuri și acces la celelalte secțiuni prin Meniu.
- Inter, culori semantice, carduri 12px, cifre tabulare.
- ApexCharts configurat; graficele financiare reale vin la etapele 5–6.
- Verificări de build, runtime și capturi necesare înainte de aprobarea finală a etapei.

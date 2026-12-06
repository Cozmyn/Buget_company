# Etapa 7 — verificare finală și lansare
## Scop și livrabile
- Audit de securitate al autentificării, izolării, exporturilor și fișierelor: middleware de securitate, rate limiting, cookie-uri, sesiune criptată în producție, resetare token remember, înscriere publică configurabilă, inițializare CLI.
- Scadențe: agregare în SQL a plăților și creditelor cu chei de companie, filtrare sold pozitiv înainte de LIMIT 5. Fără N+1 per factură.
- Comenzi CLI read-only app:preflight, documents:audit, finance:audit; verificări integritate, date de încasare, sume facturi și alocări brute/nete. Nu sunt audit fiscal, pentest sau certificare. Comenzile scanează toate companiile, sunt exclusiv administrative; nu publica rezultatele.
- CI: SQLite, MySQL 8, Playwright desktop 1440×1000/mobil 390×844, benchmarkuri 128/256 MiB, platform requirements, audit dependențe și restaurare izolată MySQL + documente private. Pachet cPanel doar după CI verde pe main.
- Ghid de instalare, backup, SMTP, staging și actualizare în instalare-cpanel.md și operare-cpanel.md.
- Dependențele exacte ale pachetului sunt în composer.lock și package-lock.json din artefactul release. Dacă lockfile-urile lipsesc din repository, clonele pot rezolva versiuni diferite; păstrează artefactul verificat. Nu reutiliza pachete expirate fără reverificare.
## Criterii de acceptare
1. Build, compilare Blade, toate testele și audituri dependențe trecute pe commitul livrat.
2. Capturi reale și descărcări verificate, inclusiv grafic mobil și filtre.
3. Restore drill CI trecut, arhivă cPanel cu checksum verificat, fără .env/DB/date demo, vendor fără dev și frontend compilat.
4. Pe hosting: PHP web/CLI, MySQL 8, SSL, document root, permisiuni, SMTP real, probe de izolare, buget/rapoarte și backup-restaurare. Aceste verificări nu pot fi inferate din CI.
## Limitări
Nu există acces direct la cPanel-ul clientului, nu se efectuează deploy automat și nu există date reale în CI. MySQL 8 este motorul testat; alte motoare trebuie validate separat. Profilul exporturilor rămâne conservator; PDF nu conține grafice interactive. Funcția de backup este o procedură operațională, nu serviciu programat de producție; utilizatorul/furnizorul trebuie să o configureze și să testeze restaurarea. Nu se declară aplicația instalată sau certificată înainte de acceptarea staging.

Verificarea pachetului fără dev include migrarea unei baze CI MySQL goale, cache-ul de producție, preflight, audituri și verificarea dezactivării înregistrării publice. Probele HTTP resping accesul direct la .env, vendor, baza locală și documentele private. Configurația temporară CI nu este livrată în arhivă.

## Instalare cu public_html obligatoriu
Pachetul include `scripts/install-cpanel-public.php` pentru configurarea directorului public `$HOME/public_html/buget`, fără mutarea aplicației private în web root. Smoke test-ul pachetului creează un director simulat, verifică refuzul suprascrierii unui site, conservarea .htaccess/AutoSSL, public_path în Artisan, /up și /login, răspunsul unui asset CSS real și respingerea căilor private. Configurația temporară este eliminată din arhiva livrată. Apache/cPanel și regulile moștenite ale hostingului trebuie verificate pe serverul real.

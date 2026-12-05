# Verificări operaționale înainte de instalare

Acest document nu certifică un abonament cPanel concret. Nu avem acces la hostingul țintă. Etapa 7 trebuie să confirme versiunea PHP, limitele web și CLI, resursele contului, SMTP și restaurarea pe staging.

## PHP și exporturi
În cPanel: Select PHP Version / Extensions (dacă există CloudLinux) sau MultiPHP Manager și MultiPHP INI Editor, conform providerului. Selectează PHP 8.2+ compatibil cu Composer; activează gd, zip, xmlreader, xmlwriter, simplexml, dom, mbstring, fileinfo, iconv, pdo_mysql, openssl, curl și celelalte extensii Laravel. Nu ignora platform requirements.
Din directorul proiectului (alege binarul PHP corect al hostingului):
    php scripts/check-hosting.php
    composer check-platform-reqs --no-dev
CLI și PHP-FPM pot avea valori diferite: verifică memory_limit, max_execution_time, max_input_time, upload_max_filesize (cel puțin 10 MB), post_max_size (mai mare decât fișierul), limitele CPU/I/O și timeoutul proxy. Nu publica phpinfo sau .env.
În staging, execută exporturi reale din browser (inclusiv text lung, diacritice, 2 secțiuni). Rulează benchmarkul sintetic separat:
    php -d memory_limit=128M -d max_execution_time=30 scripts/benchmark-exports.php xlsx
    php -d memory_limit=128M -d max_execution_time=30 scripts/benchmark-exports.php pdf
    php -d memory_limit=128M -d max_execution_time=30 scripts/benchmark-exports.php csv
Repetă la limitele reale. Benchmarkul CLI nu include latența MySQL, traficul concurent sau timeoutul web; nu înlocuiește proba în cPanel.
Plafoane conservative maxime (256 MiB+ sau CLI nelimitat): XLSX 1000 rânduri/16000 celule; PDF 120/1920; CSV 3000/48000. La 128 MiB sunt înjumătățite; sub 128 MiB sunt încă reduse. Sub 96 MiB exporturile grele sunt refuzate; sub 64 MiB toate. La timp pozitiv sub 25 secunde plafoanele se înjumătățesc suplimentar. Benchmarkul inițial CI (16 coloane, date sintetice) a măsurat PDF 118 MiB la 125 rânduri/128 MiB și 212 MiB la 250 rânduri/256 MiB: prea aproape de plafon. Din acest motiv PDF a fost redus suplimentar la 60/120 rânduri; repetă măsurarea după această schimbare. Valorile nu sunt garanții. Redu EXPORT_XLSX_ROWS, EXPORT_PDF_ROWS, EXPORT_CSV_ROWS după măsurători. Se refuză explicit selecțiile prea mari, fără trunchiere. CSV este mai ușor, dar este și el bounded; datele sunt citite într-un dataset limitat, nu flux nelimitat.
Throttle implicit: 6 cereri/minut/utilizator, 15/minut/companie; un export simultan pe companie cu lock în cache. CACHE_STORE=file necesită storage/framework/cache/data scriibil și disponibil tuturor proceselor aceluiași server. HTTP 429 la depășire. Pentru mai multe servere ar trebui cache comun; nu face parte din modelul cPanel.
Setează APP_ENV=production, APP_DEBUG=false și document root la public/. Nu copia vendor sau .env în public. Nu expune storage/app/private.

## Backup și restaurare coerentă
Păstrează în aceeași generație: dump MySQL complet al bazei dedicate, directorul storage/app/private/documents (discul private_documents), versiunea codului/commit, configurația necesară restaurării inclusiv APP_KEY. Configurația și cheile se salvează criptat separat de pachetul accesibil utilizatorilor. Fără chei sau dumpuri în Git, public_html ori linkuri publice.
Planifică o fereastră de mentenanță: php artisan down, oprește cron/alte procese care scriu, așteaptă terminarea cererilor în curs. Nu considera simplul down suficient pentru tranzacții deja active. Creează într-un director privat cu umask 077; exemplu de comenzi adaptabile, nu executa pe o bază necunoscută:
    umask 077
    mkdir -p "$HOME/backups/buget-YYYYMMDD-HHMM"
    mysqldump --defaults-extra-file="$HOME/.my-backup.cnf" --single-transaction --no-tablespaces NUME_BAZA > "$HOME/backups/buget-YYYYMMDD-HHMM/database.sql"
    tar -C storage/app/private -czf "$HOME/backups/buget-YYYYMMDD-HHMM/private-documents.tar.gz" documents
    (cd "$HOME/backups/buget-YYYYMMDD-HHMM" && sha256sum database.sql private-documents.tar.gz > SHA256SUMS)
    php artisan up
Fișierul .my-backup.cnf (chmod 600) conține datele de conectare, nu parola în comandă. Dacă furnizorul nu oferă SSH, folosește exportul bazei și File Manager/Backup Wizard în aceeași fereastră fără scrieri. Verifică fiecare cod de ieșire și integritatea; un dump parțial nu este backup valid. Dacă operațiunea eșuează, marchează generația invalidă și repune aplicația în funcțiune numai după evaluare.
Păstrează copii criptate off-site, acces limitat, retenție zilnică/săptămânală conform politicii firmei. Nu șterge backupul precedent înainte de verificarea celui nou.
Restore de probă: într-o bază și director staging separat, verifică hashuri, restaurează dump-ul și exact discul privat din aceeași generație, APP_KEY original, permisiuni, cod compatibil. Verifică login, două companii, solduri/reconciliere, download documente, referințe lipsă și orfani (documents:prune-orphans fără --apply pentru simulare). Documente referențiate lipsă se investighează, nu se șterg automat. Abia după testare documentează RPO/RTO și procedura de restaurare producție.
Nu activa eliminarea automată a fișierelor orfane înaintea unei copii verificate.

## SMTP și resetarea parolei
Fortify resetPasswords activ: link token valabil 60 minute, parolă minimum 12 caractere, token consumat după resetare, throttle al brokerului. Local MAIL_MAILER=log (linkurile ajung în log, nu în producție). Pe cPanel creează sau configurează o căsuță de serviciu și preia setările oficiale ale providerului. În .env privat:
    MAIL_MAILER=smtp
    MAIL_SCHEME=smtp
    MAIL_HOST=mail.example.com
    MAIL_PORT=587
    MAIL_USERNAME=noreply@example.com
    MAIL_PASSWORD="PAROLA_REALĂ"
    MAIL_FROM_ADDRESS=noreply@example.com
    MAIL_FROM_NAME="Buget Company"
Exemplu port 587 STARTTLS; dacă furnizorul cere TLS implicit folosește smtps/465. Nu dezactiva validarea certificatelor. Nu pune parole în Git. Verifică SPF/DKIM și APP_URL HTTPS; php artisan config:clear && php artisan config:cache. Testează resetarea unui cont staging: primire email, link HTTPS pe domeniul corect, expirare, utilizare o singură dată, autentificare cu parola nouă și respingere parolă veche. Testele CI cu Notification::fake nu demonstrează livrarea SMTP.
În producție nu folosi mailer log, deoarece logul ar conține linkurile de resetare.

## Companii de test și baza TVA
La creare companie alegerea brut/net este obligatorie; schimbarea este blocată după primul plan/document. Pentru o companie de test folosește o bază dedicată, separată de producție. Preferă o companie nouă cu adresa de test unică și baza corectă. Pentru resetarea întregului mediu local/testing, după backup și verificarea explicită a DB_DATABASE, APP_ENV și absenței datelor reale: php artisan migrate:fresh --seed --seeder=DemoSeeder. Este distructiv pentru TOATE tabelele bazei selectate, nu doar compania; nu executa pe o bază comună sau producție. Directorul private_documents al mediului de test se reinițializează separat numai după verificarea că nu este cel de producție. Nu schimba direct statistical_basis pentru o companie cu date reale. Conversia istorică ar necesita proiect separat și reconciliere.

# Instalare cPanel — ghid de lansare
**Nu instala înainte de trecerea completă a CI și de verificarea staging.** Acest ghid presupune un singur server cPanel cu PHP 8.2+ 64 bit, MySQL 8, HTTPS și acces Terminal/SSH; MariaDB nu este certificată de testele actuale. Nu cere Node, Redis, Docker, worker permanent ori serviciu extern pe hosting. SMTP este pentru resetarea parolei.

## 1. Obține pachetul verificat
În GitHub Actions, alege run-ul verde al commitului dorit. Artifact buget-company-cpanel conține ZIP-ul aplicației (vendor PHP fără dev, public/build compilat), SHA256SUMS, release-info.json și lockfile-uri. Verifică hashul după descărcarea și extragerea arhivei Actions. Folosește ZIP-ul interior. Păstrează arhiva și manifestul în depozitul privat de release-uri; artefactele Actions expiră după 90 zile. Nu construi o versiune diferită la fiecare upload: pachetul include rezoluția exactă a dependențelor folosite în CI. Lockfile-urile sunt generate în CI dacă lipsesc din Git; reproducibilitatea este la nivelul arhivei păstrate, nu garantată pentru o clonă fără lockfile-uri.
    sha256sum -c SHA256SUMS
Nu încărca ZIP, dump sau .env în document root.

## 2. Configurează domeniul și PHP
Creează un subdomeniu, de exemplu buget.firma.ro, cu SSL/TLS valid (AutoSSL dacă este disponibil). Extrage aplicația în /home/CONT/apps/buget, în afara public_html. Înlocuiește CONT cu utilizatorul real. Dacă poți configura document root la /home/CONT/apps/buget/public, folosește instalarea Laravel standard. Dacă cPanel impune public_html, configurează document root la /home/CONT/public_html/buget (nu rădăcina site-ului principal), debifează Share document root și execută scriptul de mai jos. Nu publica întregul proiect în public_html. Scriptul nu modifică site-ul principal. Dacă nu ai Terminal/SSH, cere furnizorului să execute comenzile; fără migrare și verificare CLI instalarea nu este completă.
În MultiPHP Manager/Select PHP Version selectează PHP 8.2+ și aceleași extensii în CLI și web: pdo_mysql, gd, zip, xmlreader, xmlwriter, simplexml, dom, mbstring, fileinfo, iconv, openssl, curl, ctype, filter, hash, session, tokenizer, xml. Verifică memory_limit (128 MiB minim pentru profilul recomandat), max_execution_time (30 s recomandat), upload_max_filesize >= 10M, post_max_size > upload_max_filesize (de ex. 16M), max_input_time, quota, CPU și timeoutul proxy. Folosește binarul PHP selectat de hosting, nu presupune că php din PATH este aceeași versiune.
    cd /home/CONT/apps/buget
    php -v
    php scripts/check-hosting.php
    composer check-platform-reqs --no-dev
Ultima comandă necesită Composer; pachetul vine cu vendor, deci nu instala din nou dependențele fără motiv. Dacă nu ai Composer, preflight și proba web sunt obligatorii; nu ignora platform requirements.

### Document root obligatoriu în public_html (de exemplu buget.tavro.ro)
Pentru instalare NOUĂ, după extragerea arhivei în $HOME/apps/buget și crearea subdomeniului cu document root public_html/buget:
    cd "$HOME/apps/buget"
    php scripts/install-cpanel-public.php
Scriptul copiază exclusiv build-ul public și creează index.php cu calea reală către aplicația privată, adaugă regulile Laravel la .htaccess existent (păstrează handlerul PHP cPanel și o copie privată), lasă .well-known intact și scrie bootstrap/public-path.php în zona privată. Astfel web și Artisan folosesc același public_path. Nu edita manual index.php sau bootstrap/app.php. Refuză directoare cu fișiere de site existent sau symlink-uri; dacă cPanel a creat o pagină index.html implicită, verifică și mut-o înainte. Nu rula pe un site deja instalat. Fișierul bootstrap/public-path.php este local hostingului, nu se comite și nu se distribuie în arhive. Folosește APP_URL=https://buget.tavro.ro pentru acest domeniu. Dacă Apache moștenește reguli de rescriere din public_html, verifică accesul la /login, /up și /build; nu modifica .htaccess al site-ului principal fără un backup și verificarea furnizorului.

## 3. Baza de date și configurația
În MySQL Database Wizard creează bază dedicată, utilizator separat și acordă privilegiile necesare migrațiilor pe ACEA bază. Prefixul cPanel este parte din nume. Nu utiliza root. Copiază modelul de producție numai la instalare nouă:
    cp .env.production.example .env
    chmod 600 .env
Editează local/în File Manager privat: APP_URL=https://buget.firma.ro, DB_HOST (conform hostingului), DB_DATABASE, DB_USERNAME, DB_PASSWORD, MAIL_HOST, MAIL_USERNAME, MAIL_PASSWORD, MAIL_FROM_ADDRESS. Păstrează APP_ENV=production, APP_DEBUG=false, SESSION_SECURE_COOKIE=true, SESSION_ENCRYPT=true. CACHE_STORE=file, SESSION_DRIVER=file, QUEUE_CONNECTION=sync. AUTH_ALLOW_REGISTRATION=false în mod implicit pentru aplicație internă. Nu folosi MAIL_MAILER=log în producție; nu introduce secrete în Git. SMTP cu TLS și certificat valid.
    php artisan key:generate --force
    mkdir -p storage/app/private/documents storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
    chmod -R u+rwX,go-rwx storage bootstrap/cache
Ajustează proprietarul și permisiunile conform modelului PHP-FPM al furnizorului; nu folosi chmod 777. Documentele sunt private; NU crea symlink de la public la private_documents. Nu este necesar storage:link pentru documentele aplicației. Nu regenera APP_KEY la update/restore.

## 4. Migrare, verificare și administrator
Confirmă în .env baza dedicată și lipsa datelor reale înainte de prima migrare. Comenzile de mai jos NU șterg date.
    php artisan optimize:clear
    php artisan migrate --force
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    php artisan app:preflight --production
    php artisan documents:audit
    php artisan finance:audit
Dacă oricare comandă eșuează, nu deschide accesul. Nu rula migrate:fresh sau DemoSeeder în producție. DemoSeeder este restricționat la local/testing; DatabaseSeeder implicit nu introduce demo.
    php artisan company:create-admin
Comanda cere interactiv denumire companie, nume, e-mail, bază TVA (gross/net) și parolă ascunsă. Nu transmite parole ca argumente. Baza se poate modifica numai cât nu există plan sau document. Pentru înscrieri publice autorizate, AUTH_ALLOW_REGISTRATION=true și regenerează config/route cache; revino la false după onboarding dacă nu dorești înscrieri deschise.

## 5. Probe obligatorii pe staging, apoi pe producție controlată
Folosește două firme de test pe staging separat. În browser: verifică HTTPS și redirectul HTTP configurat în cPanel; /up returnează 200 (nu dovedește conectivitatea DB); verifică login și cookie Secure/HttpOnly/SameSite, logout, resetare parolă cu e-mail primit, că paginile /login, /panou-general, /buget se afișează fără erori. Verifică 7 secțiuni, 4 intrări mobile și navigarea completă, grilă, 2 companii, documente private și încercare de acces la ID străin (404), rol User fără drept de editare buget și nomenclatoare. Verifică buget brut/net, stornări, două alocări lunare, plată parțială și faptul că plățile nu dublează realizatul, venit factură/încasare și 6 rapoarte; exportă XLSX/PDF/CSV la dimensiuni reprezentative și la limitele de hosting. Verifică că /.env, /vendor/composer/installed.json, /storage/app/private/documents și /database nu sunt accesibile public. Niciun document privat nu trebuie să aibă URL static public. Verifică /up și rutele Livewire după cache.
Pentru limite: vezi operare-cpanel.md. CI sintetic a demonstrat PDF 60 rânduri/80 MiB la 128 MiB și 120/114 MiB la 256 MiB; nu promite aceste valori sub încărcare concurentă. Verifică PHP web, nu numai CLI. Corectează plafoanele în .env și regenerează config cache dacă e nevoie.
Nu considera serviciul lansat dacă probele SMTP, backup/restore, resurse și izolarea pe hosting nu au fost consemnate.

## 6. Backup și actualizare
Urmează operare-cpanel.md: backup coerent al bazei + storage/app/private/documents + cheia/configurația criptată + commit, într-o fereastră fără scrieri. Testează restaurarea pe staging înaintea upgrade. Păstrează arhiva veche, hash și versiunile dependențelor. Nu folosi backupuri cu date reale în CI sau Git.
Pentru actualizare, verifică mai întâi release-ul pe staging cu copia bazei. În configurația separată public_html/buget, păstrează bootstrap/public-path.php local, .htaccess cPanel și fișierele AutoSSL; actualizează build-ul și front controller-ul public împreună cu aplicația privată în mentenanță. Scriptul de instalare nouă refuză suprascrierea și nu este un updater. Oprește aplicația, așteaptă scrierile, fă backup complet. Extrage release-ul în director separat, păstrează .env/APP_KEY și storage privat din versiunea existentă, sincronizează atent directoarele (nu suprascrie cu storage gol), configurează document root pentru noul public sau efectuează schimbarea atomică a directorului. Rulează migrate --force, optimize:clear, config:cache, route:cache, view:cache, app:preflight --production și audituri; repornește aplicația numai după verificare. Nu presupune că rollback de cod este compatibil cu schema nouă. Dacă migrarea nu poate fi anulată în siguranță, restaurează împreună baza, fișierele și codul de dinainte, cu acceptarea pierderii scrierilor după backup. Nu executa migrate:rollback automat pe date reale. Evită cron de ștergere orfani până la backup verificat.

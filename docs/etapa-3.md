# Etapa 3 — Buget anual
## Utilizare
- În Buget, selectează anul global, tipul Cheltuieli / Venituri și departamentul + centrul de cost. Adminul editează grila celor 12 luni; Utilizatorul are comparația în mod consultare. Luna globală evidențiază coloana în editor și filtrează comparația.
- Introdu valori în lei, fără semn negativ. Exemple: 1250,50 / 12.500,50 / 1250.50; o valoare goală înseamnă zero. Totalurile se calculează în bani întregi pe rând, lună, grup și an. Tab trece la celula următoare; coloana categorie rămâne fixă desktop; mobilul prezintă rândurile drept carduri.
- Salvează scrie numai celulele modificate, în tranzacție. Verificarea reviziei previne suprascrierea planului deschis în altă sesiune. Reîncarcă aruncă draftul după confirmare. Schimbarea selecției este blocată când există draft.
- Copiază din anul trecut pregătește draftul pentru tipul, departamentul și centrul selectat. Numai categoriile cu plan în anul sursă sunt copiate; lunile lipsă din acele categorii devin zero. Lunile închise și categoriile inactive se păstrează. Salvarea este separată.
- Distribuie uniform: alege o categorie, introdu totalul anual; lunile închise rămân fixe, restul se împarte în bani întregi, restul de un ban în primele luni deschise.
- Închide / redeschide luna globală: efect la nivelul companiei pentru anul și luna selectate, pentru toate departamentele, centrele și ambele tipuri. Nu blochează realizatul și nu introduce un flux de aprobare.

## CSV
Descarcă modelul din panoul Import CSV. Codare UTF-8 (BOM acceptat), separator ;, antet fix:
categorie_id;categorie;ian;feb;mar;apr;mai;iun;iul;aug;sep;oct;noi;dec

ID-urile sunt ale companiei curente și ale tipului selectat; denumirea este informativă. Rândurile din fișier înlocuiesc cele 12 celule din draft, nu rândurile absente. Fără duplicate, categorii inactive, ID-uri străine, sume invalide sau modificarea lunilor închise. Maxim 1 MB / 1000 rânduri. Salvarea nu este implicită.

## Plan vs Realizat
Agregări distincte pentru plan și realizat, pe categoria și perioada globală, cu filtre opționale de departament/centru. Cheltuielile actuale provin din alocările facturilor finalizate/plătite, minus storno; veniturile recunoscute din datele existente prin IncomeRecognition (minus storno). Draft/anulat/șters nu intră. Detaliul categoriei listează documentele și suma atribuită perioadei, paginat 25. Cheltuielile manuale au fost conectate în etapa 4, iar fluxurile de venituri în etapa 5. Nu se inventează date reale.
Diferență = realizat - plan; % diferență = diferență / plan; sold = plan - realizat; procent de utilizare = realizat / plan. La plan zero procent nedefinit. Pragurile cheltuielilor rămân 80% și 100%. Pentru venituri obiectiv atins la realizat >= plan; sub plan altfel.

## Limite și decizii
Sumele bugetare sunt nenegative; o celulă este limitată la 9.999.999.999,99 lei. Nu modificați bugetul din facturi sau plăți. Pentru datele demo, DemoSeeder generează planuri pe doi ani și venituri/cheltuieli pentru 12 luni în local/testing; dacă există deja contul demo, seedul nu dublează datele (folosiți o bază locală proaspătă pentru capturi).
Exportul Excel complet rămâne la etapa 6, conform planului. Nicio pagină nouă de navigare.
## Acceptare
Build și lint Blade, PHPUnit SQLite și MySQL, Playwright desktop 1440 × 1000/mobil 390 × 844. Verifică editare, Tab, total exact, persistență, copiere, distribuire, CSV, blocare lună, comparație și drawer documente. Capturi: desktop/mobile-budget-grid.png, desktop/mobile-budget-comparison.png, desktop/mobile-budget-details.png în artifact-ul stage3-screenshots. Revizuire vizuală și aprobarea utilizatorului înainte de etapa 4.

## Revizie
Închiderea lunii rămâne la nivel de companie, nu departament. Dacă toate lunile sunt închise, distribuirea este respinsă chiar dacă totalul coincide. Totalul maxim al unui rând este 11.999.999.999.988 bani, sub limita signed BIGINT. Avertismentul temporar a fost eliminat după integrarea cheltuielilor manuale în etapa 4. Test browser cu trei celule și a doua sesiune deschisă înainte de închiderea lunii.

Baza statistică TVA (brut/net) din Setări este inclusă în revizia planului din etapa 4; un draft deschis înainte de schimbare nu se poate salva fără reîncărcare.

import { chromium } from 'playwright';
import { mkdir, readFile } from 'node:fs/promises';
const base = process.env.VISUAL_BASE_URL || 'http://127.0.0.1:8000';
await mkdir('artifacts/screenshots',{recursive:true});
const browser = await chromium.launch({headless:true});
try {
  for (const [label, viewport] of [['desktop',{width:1440,height:1000}],['mobile',{width:390,height:844}]]) {
    const page = await browser.newPage({viewport,deviceScaleFactor:1});
    const errors=[];
    page.on('pageerror',e=>errors.push(e.message));
    await page.goto(base+'/login');
    await page.locator('input[name=email]').fill('demo@example.test');
    await page.locator('input[name=password]').fill('Demo-Local-2026!');
    await page.getByRole('button',{name:'Conectare',exact:true}).click();
    await page.waitForURL('**/panou-general');
    await page.locator('.dashboard-main-chart .apexcharts-canvas').waitFor({state:'visible',timeout:15000});
    await page.evaluate(()=>document.fonts.ready);
    await page.screenshot({path:'artifacts/screenshots/'+label+'-dashboard.png',fullPage:true});
    if(await page.locator('.kpi-grid .kpi').count()!==5)throw new Error('Dashboard must have exactly five KPIs');
    if(label==='desktop'){
      await page.locator('.dashboard-secondary').waitFor({state:'visible'});
      await page.locator('.dashboard-due').waitFor({state:'visible'});
      if(await page.locator('.due-table tbody tr').count()>5)throw new Error('Too many due invoices');
      const currencies=await page.locator('.due-table tbody tr td:last-child').allTextContents();
      if(!currencies.includes('EUR')||!currencies.includes('RON'))throw new Error('Mixed currency due list missing');
      const labels=await page.locator('.dashboard-secondary .apexcharts-yaxis-texts-g text').allTextContents();
      if(!labels.some(s=>/[A-Za-zăîșț]/.test(s)))throw new Error('Horizontal charts have lost category labels');
    }else{
      await page.locator('.dashboard-secondary').waitFor({state:'hidden'});
      await page.locator('.dashboard-due').waitFor({state:'hidden'});
    }
    await page.getByRole('button',{name:'Ambele',exact:true}).click();
    await page.locator('.dashboard-main-chart .chart-legend').getByText('Venituri realizate',{exact:true}).waitFor();
    await page.locator('.dashboard-main-chart .chart-legend').getByText('Profit cumulat',{exact:true}).waitFor();
    await page.locator('.dashboard-main-chart .apexcharts-canvas').waitFor({state:'visible'});
    await page.screenshot({path:'artifacts/screenshots/'+label+'-dashboard-both.png',fullPage:true});
    if(label==='mobile'){
      const plot=page.locator('.dashboard-scroll-plot');
      if(!await plot.evaluate(el=>el.scrollWidth>el.clientWidth))throw new Error('Monthly chart should have a readable scrollable width');
      if(await page.evaluate(()=>document.documentElement.scrollWidth>window.innerWidth+1))throw new Error('Dashboard page overflow');
    }
    const selector=page.getByRole('combobox',{name:'Lună',exact:true});
    await selector.selectOption('3');
    await page.locator('.dashboard-main-chart .apexcharts-canvas').waitFor({state:'visible'});
    await page.waitForFunction(()=>document.querySelector('[aria-label="Lună"]').value==='3');
    const chartText=await page.locator('.expense-chart').innerText();
    if (!chartText.includes('Luna selectată')) {
      await page.getByText('Luna selectată',{exact:true}).waitFor({timeout:15000});
    }
    const nav=label==='desktop'?page.getByRole('navigation',{name:'Navigare principală'}):page.getByRole('navigation',{name:'Navigare mobilă'});
    // On desktop the aria label belongs to the aside; use explicit shell selectors.
    const expected=label==='desktop'?7:4;
    const count=await page.locator(label==='desktop'?'.nav-list .nav-item':'.mobile-nav > *').count();
    if(count!==expected)throw new Error('Număr de intrări navigare incorect: '+count);
    const overflow=await page.evaluate(()=>document.documentElement.scrollWidth>window.innerWidth+1);
    if(overflow)throw new Error('Overflow orizontal: '+label);
    if(errors.length)throw new Error(errors.join('\n'));
    // Stage 2: navigate through the existing shell, exercise a real catalog mutation.
    await page.goto(base+'/nomenclatoare');
    await page.getByRole('heading',{name:'Categorii cheltuieli',exact:true}).waitFor();
    await page.evaluate(()=>document.fonts.ready);
    await page.screenshot({path:'artifacts/screenshots/'+label+'-catalogs.png',fullPage:false});
    if(await page.evaluate(()=>document.documentElement.scrollWidth>window.innerWidth+1)) throw new Error('Overflow catalogs: '+label);
    await page.getByRole('button',{name:'Furnizori',exact:true}).click();
    await page.getByRole('heading',{name:'Furnizori',exact:true}).waitFor();
    await page.getByRole('button',{name:'Adaugă',exact:true}).first().click();
    const dialog=page.getByRole('dialog');
    await dialog.waitFor();
    await dialog.getByLabel('Denumire',{exact:true}).fill('Furnizor verificare '+label);
    await dialog.getByLabel('CUI / CIF (opțional)',{exact:true}).fill('RO123456');
    await page.screenshot({path:'artifacts/screenshots/'+label+'-catalog-drawer.png',fullPage:true});
    await dialog.getByRole('button',{name:'Salvează',exact:true}).click();
    await dialog.waitFor({state:'hidden',timeout:15000});
    await page.getByText('Furnizor verificare '+label,{exact:true}).waitFor();
    await page.goto(base+'/setari');
    await page.getByRole('heading',{name:'Datele companiei',exact:true}).waitFor();
    await page.getByRole('heading',{name:'Utilizatori',exact:true}).waitFor();
    await page.screenshot({path:'artifacts/screenshots/'+label+'-settings.png',fullPage:true});
    if(await page.evaluate(()=>document.documentElement.scrollWidth>window.innerWidth+1)) throw new Error('Overflow settings: '+label);
    await page.goto(base+'/buget');
    await page.getByRole('button',{name:'Operațiuni companie',exact:true}).click();
    const transfer=page.getByRole('dialog',{name:'Operațiuni buget companie'});
    await transfer.getByRole('button',{name:'Previzualizează',exact:true}).click();
    await transfer.getByText('Previzualizare, fără salvare',{exact:true}).waitFor();
    await page.screenshot({path:'artifacts/screenshots/'+label+'-budget-company-preview.png',fullPage:false});
    await transfer.getByRole('button',{name:'Închide',exact:true}).click();
    if(errors.length) throw new Error(errors.join('\n'));
    // Stage 3 — exercise real spreadsheet editing and inspect responsive views.
    await page.goto(base+'/buget');
    await page.getByRole('heading',{name:'Planificare bugetară',exact:true}).waitFor();
    const cell=page.getByRole('textbox',{name:'Chirie birou Ian',exact:true});
    await cell.waitFor({state:'visible',timeout:15000});
    const oldCell=await cell.inputValue();
    const row=cell.locator('xpath=ancestor::tr');
    const total=row.locator('[data-row-total]');
    await page.waitForFunction(()=>[...document.querySelectorAll('[data-row-total]')].some(x=>x.textContent!=='—'));
    const cents=s=>BigInt((s||'0').replace(/\./g,'').replace(',',''));
    const beforeTotal=cents(await total.innerText());
    const changed=label==='desktop'?'1234,56':'1234,57';
    await cell.fill(changed);
    if(cents(await total.innerText())!==beforeTotal-cents(oldCell)+cents(changed)) throw new Error('Incorrect immediate row total');
    await cell.press('Tab');
    const focused=await page.evaluate(()=>document.activeElement?.getAttribute('aria-label'));
    if(focused!=='Chirie birou Feb') throw new Error('Tab did not move to next month: '+focused);
    await page.getByRole('textbox',{name:'Chirie birou Feb',exact:true}).fill('2222,22');
    await page.getByRole('textbox',{name:'Chirie birou Apr',exact:true}).fill('4444,44');
    await page.getByRole('button',{name:'Salvează',exact:true}).click();
    await page.getByText('Salvat / fără modificări',{exact:true}).waitFor({state:'visible',timeout:15000});
    await page.reload();
    await page.getByRole('textbox',{name:'Chirie birou Ian',exact:true}).waitFor({state:'visible'});
    if(await page.getByRole('textbox',{name:'Chirie birou Ian',exact:true}).inputValue()!==changed) throw new Error('Budget was not persisted');
    if(await page.getByRole('textbox',{name:'Chirie birou Feb',exact:true}).inputValue()!=='2222,22' || await page.getByRole('textbox',{name:'Chirie birou Apr',exact:true}).inputValue()!=='4444,44') throw new Error('Three-cell save did not persist');
    await page.evaluate(()=>document.fonts.ready);
    await page.screenshot({path:'artifacts/screenshots/'+label+'-budget-grid.png',fullPage:false});
    if(await page.evaluate(()=>document.documentElement.scrollWidth>window.innerWidth+1)) throw new Error('Overflow budget: '+label);

    if(label==='desktop'){
      page.once('dialog',d=>d.accept());
      await page.getByRole('button',{name:'Copiază din anul trecut',exact:true}).click();
      await page.getByText('Anul precedent a fost copiat în grilă. Apasă Salvează.',{exact:true}).waitFor();
      page.once('dialog',d=>d.accept());
      await page.getByRole('button',{name:'Reîncarcă',exact:true}).click();
      await page.getByText('Salvat / fără modificări',{exact:true}).waitFor({state:'visible'});
      await page.getByRole('button',{name:'Distribuie uniform',exact:true}).click();
      const distribution=page.getByRole('dialog',{name:'Distribuie uniform'});
      await distribution.waitFor();
      await distribution.getByLabel('Categorie',{exact:true}).selectOption({label:'Chirie birou'});
      await distribution.getByLabel('Total anual (lei)',{exact:true}).fill('1200,01');
      await distribution.getByRole('button',{name:'Distribuie',exact:true}).click();
      await distribution.waitFor({state:'hidden'});
      await page.waitForFunction(()=>document.querySelector('[aria-label="Chirie birou Ian"]').value==='100,01');
      await page.screenshot({path:'artifacts/screenshots/desktop-budget-distributed.png'});
      page.once('dialog',d=>d.accept());
      await page.getByRole('button',{name:'Reîncarcă',exact:true}).click();
      await page.getByText('Salvat / fără modificări',{exact:true}).waitFor({state:'visible'});
      await page.getByRole('button',{name:'Import CSV',exact:true}).click();
      const importer=page.getByRole('dialog',{name:'Import CSV'});
      await importer.waitFor();
      const downloadPromise=page.waitForEvent('download');
      await importer.getByRole('button',{name:'Descarcă model CSV',exact:true}).click();
      const download=await downloadPromise;
      if(!download.suggestedFilename().endsWith('.csv')) throw new Error('Invalid template filename');
      const key=(await page.getByRole('textbox',{name:'Chirie birou Ian',exact:true}).getAttribute('wire:model')).split('.')[1].slice(1);
      const csv='categorie_id;categorie;ian;feb;mar;apr;mai;iun;iul;aug;sep;oct;noi;dec\n'+key+';Chirie;250,25;;;;;;;;;;;\n';
      await importer.locator('input[type=file]').setInputFiles({name:'buget.csv',mimeType:'text/csv',buffer:Buffer.from(csv)});
      await importer.getByRole('button',{name:'Importă',exact:true}).click();
      await importer.waitFor({state:'hidden',timeout:20000});
      await page.waitForFunction(()=>document.querySelector('[aria-label="Chirie birou Ian"]').value==='250,25');
      page.once('dialog',d=>d.accept());
      await page.getByRole('button',{name:'Reîncarcă',exact:true}).click();
      await page.getByText('Salvat / fără modificări',{exact:true}).waitFor({state:'visible'});
      const stale=await browser.newPage({viewport:{width:1440,height:1000}});
      await stale.goto(base+'/login');
      await stale.locator('input[name=email]').fill('demo@example.test');
      await stale.locator('input[name=password]').fill('Demo-Local-2026!');
      await stale.getByRole('button',{name:'Conectare',exact:true}).click();
      await stale.waitForURL('**/panou-general');
      await stale.goto(base+'/buget');
      await stale.getByRole('textbox',{name:'Chirie birou Mar',exact:true}).fill('3333,33');
      page.once('dialog',d=>d.accept());
      await page.getByRole('button',{name:'Închide Mar',exact:true}).click();
      await page.getByRole('button',{name:'Redeschide Mar',exact:true}).waitFor({timeout:15000});
      if(!await page.getByRole('textbox',{name:'Chirie birou Mar',exact:true}).isDisabled()) throw new Error('Closed month is editable');
      await stale.getByRole('button',{name:'Salvează',exact:true}).click();
      await stale.getByText('Bugetul a fost modificat între timp.',{exact:false}).waitFor();
      await stale.close();
      page.once('dialog',d=>d.accept());
      await page.getByRole('button',{name:'Redeschide Mar',exact:true}).click();
      await page.getByRole('button',{name:'Închide Mar',exact:true}).waitFor({timeout:15000});
    }

    await page.getByRole('button',{name:'Plan vs Realizat',exact:true}).click();
    await page.getByRole('heading',{name:'Plan vs Realizat',exact:true}).waitFor();
    await page.screenshot({path:'artifacts/screenshots/'+label+'-budget-comparison.png',fullPage:false});
    await page.getByRole('button',{name:'Chirie birou',exact:true}).click();
    const detail=page.getByRole('dialog',{name:'Chirie birou'});
    await detail.waitFor();
    await detail.getByText('Facturi și cheltuieli incluse în realizat',{exact:false}).waitFor();
    if(await detail.locator('.budget-document').count()===0) throw new Error('Missing invoice allocation detail');
    await page.screenshot({path:'artifacts/screenshots/'+label+'-budget-details.png'});
    await detail.getByRole('button',{name:'Închide',exact:true}).click();
    await detail.waitFor({state:'hidden'});
    await page.getByRole('button',{name:'Venituri',exact:true}).click();
    await page.getByText('Venituri recunoscute',{exact:true}).waitFor();
    if(await page.getByRole('button',{name:'Vânzări servicii',exact:true}).count()===0) throw new Error('Missing income comparison data');
    if(await page.evaluate(()=>document.documentElement.scrollWidth>window.innerWidth+1)) throw new Error('Overflow comparison: '+label);
    if(errors.length) throw new Error(errors.join('\n'));
    // Close the selected March budget before posting to verify warnings, not blocking.
    await page.goto(base+'/buget');
    await page.getByRole('button',{name:'Închide Mar',exact:true}).waitFor();
    page.once('dialog',d=>d.accept());
    await page.getByRole('button',{name:'Închide Mar',exact:true}).click();
    await page.getByRole('button',{name:'Redeschide Mar',exact:true}).waitFor();
    // Stage 4: actual invoice wizard, manual expense, payment and private PDF.
    await page.goto(base+'/cheltuieli');
    await page.getByRole('heading',{name:'Registru cheltuieli',exact:true}).waitFor();
    await page.evaluate(()=>document.fonts.ready);
    await page.screenshot({path:'artifacts/screenshots/'+label+'-invoice-list.png',fullPage:false});
    if(await page.evaluate(()=>document.documentElement.scrollWidth>window.innerWidth+1)) throw new Error('Overflow invoice ledger: '+label);
    await page.getByRole('button',{name:'Adaugă factură',exact:true}).first().click();
    const wizard=page.getByRole('dialog',{name:'Adaugă factură'});
    await wizard.waitFor();
    await wizard.getByLabel('Furnizor factură',{exact:true}).selectOption({label:'Imobiliare (DEMO)'});
    const number='E2E-'+label;
    await wizard.getByLabel('Număr factură',{exact:true}).fill(number);
    await wizard.getByRole('button',{name:'Continuă la linii',exact:true}).click();
    await wizard.getByLabel('Departament linie',{exact:true}).waitFor();
    await wizard.getByLabel('Descriere',{exact:true}).fill('Servicii test browser');
    await wizard.getByLabel('Departament linie',{exact:true}).selectOption({label:'Administrativ'});
    await wizard.getByLabel('Centru de cost linie',{exact:true}).locator('option').filter({hasText:'Sediu'}).waitFor({state:'attached'});
    await wizard.getByLabel('Centru de cost linie',{exact:true}).selectOption({label:'Sediu'});
    await wizard.getByLabel('Categorie linie',{exact:true}).selectOption({label:'Chirie birou'});
    await wizard.getByLabel('Preț unitar (RON)',{exact:true}).fill('1000,00');
    await wizard.getByLabel('TVA (%)',{exact:true}).fill('19');
    // Wait for the complete reactive calculation before submitting; department
    // changes replace the dependent cost-center select and trigger a server morph.
    await wizard.locator('.finance-line-total').getByText('1.190,00 RON',{exact:true}).waitFor({timeout:15000}).catch(async e=>{
      console.error('Line preview:',await wizard.innerText());
      await page.screenshot({path:'artifacts/screenshots/'+label+'-invoice-line-failure.png'});
      throw e;
    });
    await wizard.getByRole('button',{name:'Continuă la distribuție',exact:true}).click();
    await wizard.getByLabel('Sumă alocare 1-1',{exact:true}).waitFor({timeout:15000}).catch(async e=>{
      console.error('Wizard after nextStep:',await wizard.innerText());
      await page.screenshot({path:'artifacts/screenshots/'+label+'-invoice-distribution-failure.png'});
      throw e;
    });
    await wizard.getByLabel('Număr luni linia 1',{exact:true}).fill('2');
    await wizard.getByRole('button',{name:'Distribuie uniform',exact:true}).click();
    await wizard.getByLabel('Sumă alocare 1-2',{exact:true}).waitFor();
    await wizard.getByText('Lună bugetară închisă:',{exact:true}).waitFor();
    if(await wizard.getByLabel('Sumă alocare 1-1',{exact:true}).inputValue()!=='595,00') throw new Error('Bad allocation');
    await wizard.getByRole('heading',{name:'Impact bugetar',exact:true}).waitFor();
    await wizard.locator('.finance-impact-item').first().waitFor();
    const uploaded=page.waitForResponse(r=>r.url().includes('/livewire/upload-file')&&r.request().method()==='POST',{timeout:15000});
    await wizard.locator('input[type=file]').setInputFiles({name:'factura-test.pdf',mimeType:'application/pdf',buffer:Buffer.from('%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n')});
    if(!(await uploaded).ok()) throw new Error('Temporary PDF upload failed');
    await wizard.getByRole('button',{name:'Salvează factura',exact:true}).waitFor({state:'visible'});
    await page.screenshot({path:'artifacts/screenshots/'+label+'-invoice-wizard.png',fullPage:false});
    await wizard.getByRole('button',{name:'Salvează factura',exact:true}).click();
    const invoice=page.getByRole('dialog',{name:'Detaliu factură'});
    await invoice.waitFor({timeout:20000});
    await invoice.getByText(number,{exact:true}).waitFor();
    const docDownload=page.waitForEvent('download');
    await invoice.getByRole('link',{name:'factura-test.pdf',exact:true}).click();
    await docDownload;
    await invoice.getByLabel('Sumă (RON)',{exact:true}).fill('100');
    await invoice.getByLabel('Cont bancar / casă',{exact:true}).fill('Cont test');
    await invoice.getByRole('button',{name:'Înregistrează plata',exact:true}).click();
    await invoice.getByText('Plătită parțial',{exact:true}).waitFor();
    await invoice.getByLabel('Sumă (RON)',{exact:true}).fill('1090');
    await invoice.getByLabel('Cont bancar / casă',{exact:true}).fill('Cont test');
    await invoice.getByRole('button',{name:'Înregistrează plata',exact:true}).click();
    await invoice.getByText('Plătită integral',{exact:true}).waitFor();
    await page.screenshot({path:'artifacts/screenshots/'+label+'-invoice-payment.png',fullPage:false});
    await invoice.getByRole('button',{name:'Închide',exact:true}).click();
    await invoice.waitFor({state:'hidden'});
    await page.getByRole('button',{name:'Cheltuială manuală',exact:true}).click();
    const manual=page.getByRole('dialog',{name:'Cheltuială manuală'});
    await manual.waitFor();
    await manual.getByLabel('Descriere',{exact:true}).fill('Manual browser '+label);
    await manual.getByLabel('Departament linie',{exact:true}).selectOption({label:'Administrativ'});
    await manual.getByLabel('Centru de cost linie',{exact:true}).selectOption({label:'Sediu'});
    await manual.getByLabel('Categorie linie',{exact:true}).selectOption({label:'Consumabile birou'});
    await manual.getByLabel('Total brut RON',{exact:true}).fill('25,50');
    await manual.locator('.finance-impact-item').first().waitFor();
    await manual.getByText('Lună bugetară închisă:',{exact:true}).waitFor();
    await page.screenshot({path:'artifacts/screenshots/'+label+'-closed-month-warning.png',fullPage:false});
    await manual.getByRole('button',{name:'Salvează cheltuiala',exact:true}).click();
    const expense=page.getByRole('dialog',{name:'Detaliu cheltuială'});
    await expense.waitFor();
    await expense.locator('.finance-detail-heading').getByText('Manual browser '+label,{exact:true}).waitFor();
    await page.screenshot({path:'artifacts/screenshots/'+label+'-manual-expense.png',fullPage:false});
    await expense.getByRole('button',{name:'Închide',exact:true}).click();
    await expense.waitFor({state:'hidden'});
    await page.goto(base+'/buget');
    await page.getByRole('button',{name:'Redeschide Mar',exact:true}).waitFor();
    page.once('dialog',d=>d.accept());
    await page.getByRole('button',{name:'Redeschide Mar',exact:true}).click();
    await page.getByRole('button',{name:'Închide Mar',exact:true}).waitFor();
    // Stage 5 — manual and invoice revenues, receipts, recurring drafts and chart.
    await page.goto(base+'/venituri');
    await page.getByRole('heading',{name:'Registru venituri',exact:true}).waitFor();
    await page.locator('.income-chart .apexcharts-canvas').waitFor({state:'visible',timeout:15000});
    await page.evaluate(()=>document.fonts.ready);
    await page.screenshot({path:'artifacts/screenshots/'+label+'-income-register.png',fullPage:false});
    if(await page.evaluate(()=>document.documentElement.scrollWidth>window.innerWidth+1)) throw new Error('Overflow income ledger: '+label);

    await page.getByRole('button',{name:'Adaugă factură de vânzare',exact:true}).click();
    const revenue=page.getByRole('dialog',{name:'Factură de vânzare'});
    await revenue.waitFor();
    await revenue.getByLabel('Număr factură',{exact:false}).fill('V-E2E-'+label);
    const today=await revenue.getByLabel('Data încasării (opțional)',{exact:true}).getAttribute('max');
    const [currentYear,currentMonth]=today.split('-').map(Number);
    const sourceDate=new Date(Date.UTC(currentYear,currentMonth-1,0)).toISOString().slice(0,10);
    await revenue.getByLabel('Data documentului',{exact:true}).fill(sourceDate);
    await revenue.getByLabel('Descriere',{exact:true}).fill('Abonament browser '+label);
    await revenue.getByLabel('Client (opțional)',{exact:true}).selectOption({label:'Partener Comercial (DEMO)'});
    await revenue.getByLabel('Departament linie',{exact:true}).selectOption({label:'Administrativ'});
    await revenue.getByLabel('Centru de cost linie',{exact:true}).locator('option').filter({hasText:'Sediu'}).waitFor({state:'attached'});
    await revenue.getByLabel('Centru de cost linie',{exact:true}).selectOption({label:'Sediu'});
    await revenue.getByLabel('Categorie linie',{exact:true}).selectOption({label:'Contracte lunare / abonamente'});
    await revenue.getByLabel('Total brut RON',{exact:true}).fill('1190,00');
    await revenue.getByLabel('TVA inclus RON',{exact:true}).fill('190,00');
    await revenue.locator('input[type=checkbox]').first().check();
    await revenue.locator('.finance-summary').getByText('1.000,00 lei',{exact:true}).waitFor({timeout:15000});
    await revenue.locator('.finance-impact-total').getByText('1.190,00 lei',{exact:true}).waitFor({timeout:15000});
    const revenueUpload=page.waitForResponse(r=>r.url().includes('/livewire/upload-file')&&r.request().method()==='POST',{timeout:15000});
    await revenue.locator('input[type=file]').setInputFiles({name:'venit-test.pdf',mimeType:'application/pdf',buffer:Buffer.from('%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n')});
    if(!(await revenueUpload).ok())throw new Error('Income upload failed');
    await page.screenshot({path:'artifacts/screenshots/'+label+'-income-editor.png',fullPage:false});
    await revenue.getByRole('button',{name:'Salvează venitul',exact:true}).click();
    const incomeDetail=page.getByRole('dialog',{name:'Detaliu venit'});
    await incomeDetail.waitFor({timeout:20000}).catch(async e=>{console.error('Income editor errors:',await revenue.innerText());throw e;});
    await incomeDetail.locator('.finance-detail-heading').getByText('Abonament browser '+label,{exact:true}).waitFor();
    const incomeDownload=page.waitForEvent('download');
    await incomeDetail.getByRole('link',{name:'Descarcă document',exact:true}).click();await incomeDownload;
    const receipt=incomeDetail.getByLabel('Data încasării',{exact:true});
    if(await receipt.getAttribute('min')!==sourceDate||await receipt.getAttribute('max')!==today)throw new Error('Invalid receipt date bounds');
    await receipt.fill(today);
    await incomeDetail.getByRole('button',{name:'Salvează data încasării',exact:true}).click();
    await incomeDetail.locator('.finance-detail-heading').getByText('Încasat',{exact:true}).waitFor();
    await page.screenshot({path:'artifacts/screenshots/'+label+'-income-detail.png',fullPage:false});
    const occurrence=incomeDetail.getByLabel('Luna apariției',{exact:true});
    if(await occurrence.getAttribute('min')!==today.slice(0,7))throw new Error('Invalid recurrence minimum');
    await occurrence.fill(today.slice(0,7));
    await incomeDetail.getByRole('button',{name:'Generează draft lunar',exact:true}).click();
    await incomeDetail.locator('.finance-detail-heading').getByText('Draft',{exact:true}).waitFor();
    await incomeDetail.getByText('Generat pentru '+today.slice(5,7)+'.'+today.slice(0,4),{exact:false}).waitFor();
    await page.screenshot({path:'artifacts/screenshots/'+label+'-income-recurring.png',fullPage:false});
    await incomeDetail.getByRole('button',{name:'Editează / finalizează draftul',exact:true}).click();
    const recurring=page.getByRole('dialog',{name:'Editează venitul'});
    await recurring.waitFor();
    if(await recurring.getByLabel('Număr factură',{exact:false}).inputValue()!=='')throw new Error('Recurring draft copied invoice number');
    await recurring.getByLabel('Număr factură',{exact:false}).fill('V-REC-'+label);
    await recurring.getByLabel('Stare la salvare',{exact:true}).selectOption('finalized');
    await recurring.getByRole('button',{name:'Salvează venitul',exact:true}).click();
    await incomeDetail.locator('.finance-detail-heading').getByText('Finalizat',{exact:true}).waitFor();
    await incomeDetail.getByRole('button',{name:'Închide',exact:true}).click();
    await incomeDetail.waitFor({state:'hidden'});

    await page.getByRole('button',{name:'Venit manual',exact:true}).click();
    const manualIncome=page.getByRole('dialog',{name:'Venit manual'});
    await manualIncome.waitFor();
    await manualIncome.getByLabel('Descriere',{exact:true}).fill('Venit manual '+label);
    await manualIncome.getByLabel('Departament linie',{exact:true}).selectOption({label:'Administrativ'});
    await manualIncome.getByLabel('Centru de cost linie',{exact:true}).locator('option').filter({hasText:'Sediu'}).waitFor({state:'attached'});
    await manualIncome.getByLabel('Centru de cost linie',{exact:true}).selectOption({label:'Sediu'});
    await manualIncome.getByLabel('Categorie linie',{exact:true}).selectOption({label:'Vânzări servicii'});
    await manualIncome.getByLabel('Total brut RON',{exact:true}).fill('50,00');
    await manualIncome.locator('.finance-impact-total').getByText('50,00 lei',{exact:true}).waitFor({timeout:15000});
    await manualIncome.getByRole('button',{name:'Salvează venitul',exact:true}).click();
    await incomeDetail.locator('.finance-detail-heading').getByText('Venit manual '+label,{exact:true}).waitFor();
    await incomeDetail.getByRole('button',{name:'Închide',exact:true}).click();
    await incomeDetail.waitFor({state:'hidden'});
    await page.getByRole('searchbox',{name:'Caută venituri',exact:true}).fill('Venit manual '+label);
    await page.waitForFunction(()=>document.querySelectorAll('.income-table tbody tr').length===1);
    await page.getByRole('button',{name:'Venit manual '+label,exact:true}).waitFor();
    await page.getByRole('button',{name:'Resetează',exact:true}).click();

    if(label==='desktop'){
      await page.goto(base+'/setari');
      if(await page.getByLabel('Baza statistică TVA',{exact:true}).isEnabled())throw new Error('VAT basis is not locked');
      await page.getByText('Baza TVA este blocată:',{exact:false}).waitFor();
      await page.screenshot({path:'artifacts/screenshots/desktop-vat-basis-locked.png',fullPage:false});
      await page.getByLabel('Recunoașterea veniturilor',{exact:false}).selectOption('received_date');
      await page.getByRole('button',{name:'Salvează',exact:true}).first().click();
      await page.getByText('Setările companiei au fost salvate.',{exact:true}).waitFor();
      await page.goto(base+'/venituri');
      await page.getByText('Cele neîncasate apar după data documentului, dar nu intră în realizat.',{exact:false}).waitFor();
      await page.getByRole('searchbox',{name:'Caută venituri',exact:true}).fill('Venit manual desktop');
      await page.getByRole('button',{name:'Venit manual desktop',exact:true}).waitFor();
      await page.screenshot({path:'artifacts/screenshots/desktop-income-receipt-rule.png',fullPage:false});
      await page.goto(base+'/setari');
      await page.getByLabel('Recunoașterea veniturilor',{exact:false}).selectOption('invoice_date');
      await page.getByRole('button',{name:'Salvează',exact:true}).first().click();
      await page.getByText('Setările companiei au fost salvate.',{exact:true}).waitFor();
    }
    if(await page.evaluate(()=>document.documentElement.scrollWidth>window.innerWidth+1))throw new Error('Overflow after income flow: '+label);

    // Stage 6 — all six reports, reactive filters, reconciliation and actual downloads.
    await page.goto(base+'/rapoarte');
    await page.getByRole('heading',{name:'Rapoarte financiare',exact:true}).waitFor();
    if(await page.locator('.report-card').count()!==6)throw new Error('Exactly six reports required');
    await page.screenshot({path:'artifacts/screenshots/'+label+'-reports.png',fullPage:true});
    const reportMonth=page.getByRole('combobox',{name:'Lună',exact:true});
    if(await reportMonth.inputValue()!=='all'){
      const periodResponse=page.waitForResponse(r=>r.url().includes('/livewire/update')&&r.request().method()==='POST');
      await reportMonth.selectOption('all');await periodResponse;
    }
    const reportNames=[['monthly','Buget vs Realizat lunar'],['profit','Venituri vs Cheltuieli'],['categories','Cheltuieli pe categorii'],['suppliers','Cheltuieli pe furnizori'],['departments','Departamente și centre de cost'],['variance','Explicația abaterii']];
    for(const [key,name] of reportNames){
      await page.locator('.report-card').filter({has:page.getByRole('heading',{name,exact:true})}).click();
      await page.getByRole('heading',{name:'Detaliu raport',exact:true}).waitFor();
      await page.locator('.report-chart-card .apexcharts-canvas').waitFor({state:'visible',timeout:15000});
      if(!await page.locator('.report-table tfoot').first().isVisible())throw new Error('Missing total: '+key);
      if(await page.evaluate(()=>document.documentElement.scrollWidth>window.innerWidth+1))throw new Error('Report overflow: '+label+'/'+key);
      await page.screenshot({path:'artifacts/screenshots/'+label+'-report-'+key+'.png',fullPage:false});
      if(key==='monthly'){
        await page.getByLabel('Tip buget',{exact:true}).selectOption('income');
        await page.locator('.report-chart-card .chart-heading p').filter({hasText:'Venituri'}).waitFor();
        await page.locator('.report-chart-card .chart-legend').getByText('Realizat',{exact:true}).waitFor();
      }
      if(key==='departments'){
        await page.getByLabel('Grupare raport',{exact:true}).selectOption('center');
        await page.locator('.report-table th').filter({hasText:'Centru de cost'}).first().waitFor({state:'attached'});
      }
      if(key==='variance'){
        await page.getByLabel('Tip buget',{exact:true}).selectOption('income');
        await page.locator('.report-chart-card .chart-heading p').filter({hasText:'Venituri'}).waitFor();
        await page.locator('.report-chart-card .apexcharts-canvas').waitFor({state:'visible'});
        await page.screenshot({path:'artifacts/screenshots/'+label+'-report-income-variance.png',fullPage:false});
      }
      if(key==='suppliers'){
        await page.getByLabel('Furnizor raport',{exact:true}).selectOption({label:'Servicii Sediu (DEMO)'});
        await page.waitForFunction(()=>document.querySelector('.report-table-card tbody')?.querySelectorAll('tr').length===1);
        await page.locator('.report-table-card').first().getByText('Servicii Sediu (DEMO)',{exact:true}).waitFor();
        await page.getByRole('heading',{name:'Documente și alocări',exact:true}).waitFor();
        if(label==='desktop'){
          for(const [format,button,magic] of [['xlsx','Export Excel','PK'],['pdf','Export PDF','%PDF-'],['csv','Export CSV','\uFEFF']]){
            const pending=page.waitForEvent('download');
            await page.getByRole('link',{name:button,exact:true}).click();
            const file=await pending;
            const output='artifacts/screenshots/report-suppliers.'+format;
            await file.saveAs(output);
            const bytes=await readFile(output);
            if(!bytes.toString('utf8',0,Buffer.byteLength(magic,'utf8')).startsWith(magic))throw new Error('Invalid '+format+' export');
          }
        }
      }
      await page.getByRole('button',{name:'Toate rapoartele',exact:true}).click();
      await page.getByRole('heading',{name:'Rapoarte financiare',exact:true}).waitFor();
    }

    if(errors.length) throw new Error(errors.join('\n'));
    await page.close();
  }
  // Independent browser sessions: register a second company through the real UI,
  // verify data isolation and forge a Livewire edit request using a foreign record ID.
  const owner=await browser.newPage({viewport:{width:1440,height:1000}});
  const other=await browser.newPage({viewport:{width:1440,height:1000}});
  const login=async page=>{
    await page.goto(base+'/login');
    await page.locator('input[name=email]').fill('demo@example.test');
    await page.locator('input[name=password]').fill('Demo-Local-2026!');
    await page.getByRole('button',{name:'Conectare',exact:true}).click();
    await page.waitForURL('**/panou-general');
  };
  await login(owner);
  await owner.goto(base+'/nomenclatoare');
  await owner.getByRole('button',{name:'Furnizori',exact:true}).click();
  const foreignEdit=owner.getByRole('button',{name:'Editează Furnizor verificare desktop',exact:true});
  await foreignEdit.waitFor({timeout:15000});
  const action=await foreignEdit.getAttribute('wire:click');
  const foreignId=Number(action.match(/edit\(([0-9]+)\)/)[1]);
  await other.goto(base+'/register');
  await other.locator('input[name=company_name]').fill('Compania B — verificare izolare');
  await other.locator('select[name=statistical_basis]').selectOption('gross');
  await other.locator('input[name=name]').fill('Admin B');
  await other.locator('input[name=email]').fill('isolation-b@example.test');
  await other.locator('input[name=password]').fill('Demo-Local-2026!');
  await other.locator('input[name=password_confirmation]').fill('Demo-Local-2026!');
  await other.getByRole('button',{name:'Creează contul',exact:true}).click();
  await other.waitForURL('**/panou-general');
  await other.getByText('Nu ai buget setat.',{exact:true}).waitFor();
  await other.goto(base+'/nomenclatoare');
  await other.getByRole('button',{name:'Furnizori',exact:true}).click();
  await other.getByRole('heading',{name:'Furnizori',exact:true}).waitFor();
  await other.getByText('Nu există înregistrări.',{exact:true}).waitFor();
  if(await other.getByText('Furnizor verificare desktop',{exact:true}).count()) throw new Error('Leak: company A supplier visible to B.');
  await other.screenshot({path:'artifacts/screenshots/desktop-company-b-isolation.png'});
  const responsePromise=other.waitForResponse(r=>r.url().includes('/livewire/update')&&r.request().method()==='POST',{timeout:15000});
  await other.evaluate(id=>{
    const component=document.querySelector('.admin-page');
    const wire=window.Livewire.find(component.getAttribute('wire:id'));
    Promise.resolve(wire.call('edit',id)).catch(()=>{});
  },foreignId);
  const response=await responsePromise;
  if(response.status()!==404) throw new Error('Foreign Livewire edit must return 404, got '+response.status());
  console.log('Tenant browser isolation: separate registration, private supplier list, forged edit HTTP 404.');
  await owner.close();
  await other.close();
} finally { await browser.close(); }
console.log('Capturi desktop și mobil create; verificări de navigare, grafic și overflow trecute.');

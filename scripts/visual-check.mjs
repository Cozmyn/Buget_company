import { chromium } from 'playwright';
import { mkdir } from 'node:fs/promises';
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
    await page.locator('.apexcharts-canvas').waitFor({state:'visible',timeout:15000});
    await page.evaluate(()=>document.fonts.ready);
    await page.screenshot({path:'artifacts/screenshots/'+label+'-dashboard.png',fullPage:true});
    const selector=page.getByRole('combobox',{name:'Lună',exact:true});
    await selector.selectOption('3');
    await page.locator('.apexcharts-canvas').waitFor({state:'visible'});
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
    await page.screenshot({path:'artifacts/screenshots/'+label+'-catalogs.png',fullPage:true});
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
    if(errors.length) throw new Error(errors.join('\n'));
    await page.close();
  }
} finally { await browser.close(); }
console.log('Capturi desktop și mobil create; verificări de navigare, grafic și overflow trecute.');

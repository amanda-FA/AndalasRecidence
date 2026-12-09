const { test, expect } = require('@playwright/test');
const fs = require('node:fs'); const path = require('node:path');
const root = path.resolve(__dirname, '../../..');
const output = path.join(root, 'docs/testing/non-functional-security-performance/KNF07_BrowserCompatibility');
const fixture = JSON.parse(fs.readFileSync(path.join(__dirname, '../.local/browser-fixtures.json'), 'utf8'));
const password = 'KnfTest2026!'; // Synthetic testing accounts only.
const names = ['Landing page', 'Registrasi Client', 'Login benar dan salah', 'Dashboard Pimpinan', 'Form tambah akun',
  'Dropdown role', 'Pencarian akun', 'Modal detail kamar', 'Filter riwayat hunian', 'Unggah berkas pendaftaran', 'Unduh laporan CSV', 'Logout'];

function caseId(info) { return `KNF07-${info.project.name.toUpperCase()}-${info.title.match(/KNF07-(\d{3})/)[1]}`; }
function data(info) { return fixture.browsers[info.project.name]; }
async function screenshot(page, info, suffix = '') {
  const file = path.join(output, 'evidence', `${caseId(info)}${suffix}.png`);
  await page.screenshot({path:file, fullPage:true, timeout:10000});
  await info.attach(`screenshot${suffix}`, {path:file, contentType:'image/png'});
}
async function login(page, account, wrong = false) {
  await page.goto('/login');
  if (await page.getByRole('button', {name:'Gunakan Email & Kata Sandi'}).isVisible())
    await page.getByRole('button', {name:'Gunakan Email & Kata Sandi'}).click();
  await page.locator('#email').fill(account.email); await page.locator('#password').fill(wrong ? 'WrongKnf2026!' : password);
  await page.locator('#panel-cred button[type=submit]').click();
  if (!wrong) await expect(page).not.toHaveURL(/\/login(?:\?|$)/);
  else await expect(page).toHaveURL(/\/login/);
  await page.waitForLoadState('load');
}

test.beforeEach(async ({page, request}, info) => {
  const response = await request.get('/__knf/health'); expect(response.ok()).toBeTruthy();
  const health = await response.json(); expect(health.environment).toBe('testing');
  expect(health.database.db).toBe('andalas_residence_knf_testing'); expect(Number(health.database.port)).toBe(33081);
  info._knfLog = {id:caseId(info), browser:info.project.name, time_wib:new Date().toLocaleString('sv-SE', {timeZone:'Asia/Jakarta'}),
    database:health.database, console_errors:[], page_errors:[], http_errors:[]};
  page.on('console', msg => { if(msg.type()==='error') info._knfLog.console_errors.push(msg.text()); });
  page.on('pageerror', err => info._knfLog.page_errors.push(err.message));
  page.on('response', response => { if(response.status()>=400) info._knfLog.http_errors.push({url:response.url(), status:response.status()}); });
});
test.afterEach(async ({page, browser}, info) => {
  const log = info._knfLog || {id:caseId(info)};
  log.browser_version = browser.version(); log.actual_url = page.url(); log.runner_status = info.status;
  try { await screenshot(page, info); } catch (error) { log.screenshot_error = error.message; }
  fs.writeFileSync(path.join(output,'evidence',`${caseId(info)}.json`), JSON.stringify(log,null,2));
});

for (let scenario=1; scenario<=12; scenario++) {
  test(`KNF07-${String(scenario).padStart(3,'0')} ${names[scenario-1]}`, async ({page}, info) => {
    const d = data(info); const suffix = `${info.project.name}_${fixture.run}`;
    if (scenario===1) {
      const response = await page.goto('/'); expect(response.status()).toBe(200);
      await expect(page).toHaveTitle(/Andalas/i); await expect(page.locator('a[href$="/login"]:visible').first()).toBeVisible();
      await screenshot(page,info,'-landing');
      await page.locator('a[href$="/register"]:visible').first().click(); await expect(page.locator('#btn-register')).toBeVisible();
    } else if (scenario===2) {
      await page.goto('/register'); await page.locator('input[name=applicant_category][value=reguler]').check();
      await page.locator('[name=name]').fill(`Client Browser ${suffix}`);
      await page.locator('[name=identity_number]').fill('0012345678901234');
      await page.locator('[name=email]').fill(`knf_new_${suffix}@example.test`); await page.locator('[name=phone]').fill('081234567890');
      await page.locator('[name=password]').fill(password); await page.locator('[name=password_confirmation]').fill(password);
      await page.locator('#btn-register').click(); await expect(page).toHaveURL(/\/login/);
      await expect(page.locator('body')).toContainText(/berhasil/i);
    } else if (scenario===3) {
      await login(page,d.accounts.client,true); await expect(page.locator('body')).toContainText(/tidak|salah|cocok/i);
      await screenshot(page,info,'-password-salah'); await login(page,d.accounts.client);
      await expect(page).toHaveURL(/\/pendaftaran-hunian/);
    } else if (scenario===4) {
      await login(page,d.accounts.leader); await page.goto('/dashboard/okupansi');
      await expect(page.locator('main')).toContainText(/okupansi|hunian/i);
      await expect(page.locator('aside a[href$="/dashboard/okupansi"]').first()).toBeVisible();
    } else if (scenario===5) {
      await login(page,d.accounts.admin); await page.goto('/manajemen-akun'); await page.locator('[data-add-record]').click();
      const form = page.locator('[data-editor-form]'); await expect(page.locator('dialog[data-editor]')).toBeVisible();
      await form.locator('[name=nama_lengkap]').fill(`Petugas Browser ${suffix}`);
      await form.locator('[name=username]').fill(`knf_added_${suffix}`);
      await form.locator('[name=email]').fill(`knf_added_${suffix}@example.test`);
      await form.locator('[name=no_hp]').fill('081234567890'); await form.locator('[name=id_role]').selectOption({label:'GO'});
      await form.locator('[name=password]').fill(password); await form.locator('[name=password_confirmation]').fill(password);
      await screenshot(page, info, '-form'); await form.getByRole('button', {name:'Simpan Akun'}).click();
      await expect(page.locator('dialog[data-editor]')).not.toBeVisible();
      await expect(page.locator('[data-save-feedback]')).toContainText(/berhasil/i);
    } else if (scenario===6) {
      await login(page,d.accounts.admin); await page.goto('/manajemen-akun');
      await page.locator('#account-role').selectOption({label:'GO'});
      await Promise.all([page.waitForResponse(r => r.url().includes('role=GO') && r.request().method()==='GET'),
        page.locator('[data-table-filter] button[type=submit]').click()]);
      await expect.poll(async () => {
        const roles = await page.locator('[data-table-results] tbody tr td:nth-child(5)').allTextContents();
        return roles.length>0 && roles.every(role => role.trim()==='GO');
      }).toBeTruthy();
    } else if (scenario===7) {
      await login(page,d.accounts.admin); await page.goto('/manajemen-akun');
      await page.locator('#account-search').fill(d.accounts.go.username); await page.locator('[data-table-filter] button[type=submit]').click();
      await expect(page.locator('[data-table-results] tbody tr')).toHaveCount(1);
      await expect(page.locator('[data-table-results]')).toContainText(d.accounts.go.username);
    } else if (scenario===8) {
      await login(page,d.accounts.facilitator); await page.goto(`/kamar?gedung_id=${d.building_id}`);
      await page.getByRole('link',{name:`Detail kamar ${d.room_name}`,exact:true}).click();
      const dialog = page.locator('[data-room-detail-dialog]'); await expect(dialog).toBeVisible();
      await expect(dialog.locator('[data-room-detail-content]')).toContainText(d.room_name);
      await screenshot(page,info,'-modal'); await dialog.locator('[data-close-room-detail]').last().click(); await expect(dialog).not.toBeVisible();
    } else if (scenario===9) {
      await login(page,d.accounts.client); await page.goto('/penempatan-kamar');
      await expect(page.locator('[data-placement-row]')).toHaveCount(2);
      await page.locator('#placement-status-filter').selectOption('selesai');
      await expect(page.locator('[data-placement-row]:visible')).toHaveCount(1);
      await expect(page.locator('[data-placement-row]:visible')).toHaveAttribute('data-status','selesai');
    } else if (scenario===10) {
      await login(page,d.accounts.applicant); await page.goto('/pendaftaran-hunian');
      await page.locator('[name=jenis_kelamin][value=perempuan]').check(); await page.locator('[name=alamat_asal]').fill('Alamat Browser Testing KNF');
      await page.locator('#id_periode').selectOption(String(d.period_id)); await page.locator('#id_gedung').selectOption(String(d.building_id));
      await page.locator('#id_tipeKamar').selectOption(String(d.type_id));
      const inputs = page.locator('[data-registration-document]'); expect(await inputs.count()).toBe(3);
      for (const input of await inputs.all()) await input.setInputFiles(path.join(root,'public/images/logo_unand.png'));
      await page.locator('[name=persetujuan]').check(); await screenshot(page,info,'-upload');
      await page.locator('form[enctype="multipart/form-data"] button[type=submit]').click(); await expect(page).toHaveURL(/\/pembayaran/);
      await expect(page.locator('body')).toContainText(/pembayaran|tagihan/i);
    } else if (scenario===11) {
      await login(page,d.accounts.leader);
      await page.locator('#btn-export-exec').click();
      const pending = page.waitForEvent('download'); await page.getByRole('link', {name:/CSV/i}).click(); const download = await pending;
      expect(download.suggestedFilename()).toMatch(/\.csv$/i);
      const file = path.join(output,'evidence',`${caseId(info)}.csv`); await download.saveAs(file);
      const content = fs.readFileSync(file,'utf8'); expect(content.length).toBeGreaterThan(30); expect(content).toMatch(/gedung|kamar|hunian/i);
      info._knfLog.download_bytes = Buffer.byteLength(content); info._knfLog.download_file = path.basename(file);
    } else if (scenario===12) {
      await login(page,d.accounts.client); await page.locator('#profile-menu-toggle').click(); await page.locator('#profile-menu [data-logout]').click();
      await page.getByRole('button', {name:'Ya, Keluar',exact:true}).click(); await expect(page).toHaveURL(/\/login/);
      await page.goto('/penempatan-kamar'); await expect(page).toHaveURL(/\/login/);
    }
    info._knfLog.observation = names[scenario-1]+' memenuhi seluruh assertion skenario.';
  });
}

/* Test der Demo im Browser: node tests/demo.js
 * Baut _site/ neu und braucht dafür PHP, dazu Playwright mit Chromium. Port 8103 muss frei sein. */
const { execFileSync } = require('node:child_process');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const http = require('node:http');
const path = require('node:path');
const { chromium } = require('playwright');

const WURZEL = path.join(__dirname, '..');
const SITE = path.join(WURZEL, '_site');
const HOST = 'http://127.0.0.1:8103';
const BASIS = `${HOST}/Campus-a-Academy/`;
const TYPEN = { html: 'text/html', js: 'text/javascript', css: 'text/css', svg: 'image/svg+xml', png: 'image/png', jpg: 'image/jpeg', webp: 'image/webp', ttf: 'font/ttf', txt: 'text/plain' };

/** Verhält sich wie GitHub Pages: alles unter /Campus-a-Academy/, sonst 404.html. */
const server = http.createServer((anfrage, antwort) => {
  const pfad = decodeURIComponent(new URL(anfrage.url, HOST).pathname);
  let datei = pfad.startsWith('/Campus-a-Academy/') ? path.join(SITE, pfad.slice('/Campus-a-Academy/'.length) || 'index.html') : '';
  const da = datei.startsWith(SITE + path.sep) && fs.existsSync(datei) && fs.statSync(datei).isFile();
  if (!da) datei = path.join(SITE, '404.html');
  antwort.writeHead(da ? 200 : 404, { 'Content-Type': `${TYPEN[path.extname(datei).slice(1)] || 'application/octet-stream'}; charset=utf-8` });
  antwort.end(fs.readFileSync(datei));
});

const pannen = [];
let zahl = 0;
async function pruefe(name, was) {
  const vorher = pannen.length;
  try {
    await was();
  } catch (f) {
    pannen.push(`${name}: ${f.message}`);
  }
  zahl++;
  console.log(`${pannen.length === vorher ? 'ok    ' : 'FEHLER'} ${name}`);
}

/** Sammelt alles, was im Browser schiefgeht oder das eigene Gebiet verlässt. */
function beobachte(seite) {
  const melde = (text) => pannen.push(`${seite.url().split('/').pop()} ${text}`);
  seite.on('console', (m) => m.type() === 'error' && melde(`Konsole: ${m.text()}`));
  seite.on('pageerror', (f) => melde(`Skript: ${f.message}`));
  seite.on('request', (r) => {
    if (!r.url().startsWith(BASIS) && !/^(data|blob):/.test(r.url())) melde(`Fremde Anfrage: ${r.url()}`);
  });
  seite.on('response', (r) => r.status() >= 400 && melde(`${r.status()} für ${r.url()}`));
}

const breite = (seite) => seite.evaluate(() => {
  const zuviel = document.documentElement.scrollWidth - innerWidth;
  // body kann Überstand verstecken, deshalb zählt auch jedes Element außerhalb eines rollbaren Kastens.
  const rollt = (el) => { for (let p = el; p && p !== document.body; p = p.parentElement) if (getComputedStyle(p).overflowX !== 'visible') return true; return false; };
  const raus = [...document.querySelectorAll('body *')].find((el) => { const k = el.getBoundingClientRect(); return k.width && k.right > innerWidth + 1 && !rollt(el); });
  return zuviel > 0 || raus ? `${Math.max(0, zuviel)} px zu breit${raus ? `, <${raus.localName} class="${raus.className}">` : ''}` : '';
});

const oeffne = async (seite, hash) => {
  await seite.evaluate((h) => { location.hash = h; }, hash);
  await seite.waitForTimeout(60);
};

(async () => {
  execFileSync('php', [path.join(WURZEL, 'demo/bauen.php')], { stdio: 'inherit' });
  const rollen = JSON.parse(execFileSync('php', ['-r', 'define("ACADEMY","test"); echo json_encode(require $argv[1]);', path.join(WURZEL, 'website/daten/rollen.php')]));

  await pruefe('Keine privaten Dateien und keine Mailadressen', () => {
    const dateien = fs.readdirSync(SITE, { recursive: true }).map(String);
    assert.deepEqual(dateien.filter((d) => /(^|\/)(privat|dienst-server\.js|config)|\.php$/.test(d)), []);
    for (const d of dateien.filter((x) => /\.(html|js|css|svg|txt)$/.test(x))) {
      const text = fs.readFileSync(path.join(SITE, d), 'utf8');
      assert.doesNotMatch(text, /[\w.+-]+@[\w-]+\.[a-z]{2,}/i, d);
      assert.doesNotMatch(text, /fonts\.googleapis|fonts\.gstatic|googletagmanager/, d);
    }
    for (const d of ['index.html', '404.html']) assert.match(fs.readFileSync(path.join(SITE, d), 'utf8'), /name="robots" content="noindex/);
  });

  await new Promise((fertig, panne) => server.once('error', panne).listen(8103, '127.0.0.1', fertig));
  const browser = await chromium.launch();
  const kontext = await browser.newContext({ viewport: { width: 1280, height: 900 }, reducedMotion: 'reduce' });
  const seite = await kontext.newPage();
  seite.setDefaultTimeout(8000);
  beobachte(seite);
  await seite.goto(BASIS);

  await pruefe('Startseite mit Hinweis', async () => {
    assert.match(await seite.locator('.demo-hinweis').innerText(), /privater Entwurf.*kein offizielles Angebot.*ohne KI.*in diesem Browser/s);
    assert.ok(await seite.locator('main h1, main h2').count());
  });

  await pruefe('window.ACADEMY ohne Geheimnisse', async () => {
    const a = await seite.evaluate(() => window.ACADEMY);
    assert.deepEqual([a.modus, a.bilder, a.ki, a.nutzer], ['demo', false, false, null]);
    const text = JSON.stringify(a);
    for (const r of rollen) {
      for (const geheim of [r.geheim, r.wesen, ...Object.values(r.off).flat(2)].filter((x) => x.length > 25)) {
        assert.ok(!text.includes(JSON.stringify(geheim).slice(1, -1)), `${r.id}: ${geheim}`);
      }
    }
    for (const r of a.rollen) assert.deepEqual(Object.keys(r).sort(), ['akte', 'amt', 'art', 'id', 'ini', 'lage', 'name', 'start', 'stufe', 'ziel']);
  });

  const wege = ['#start'];
  await pruefe('Jede Adresse der App öffnet sich', async () => {
    const leer = [];
    for (let i = 0; i < wege.length; i++) {
      await oeffne(seite, wege[i]);
      const da = await seite.evaluate(() => ({ text: document.querySelector('main')?.innerText.trim().length, kopf: !!document.querySelector('main :is(h1,h2)'), links: [...document.querySelectorAll('a[href^="#"]')].map((x) => x.getAttribute('href')) }));
      if (!da.text || !da.kopf) leer.push(wege[i]);
      for (const l of da.links) if (l.length > 1 && !wege.includes(l) && !(await seite.evaluate((x) => !!document.getElementById(x.slice(1)), l))) wege.push(l);
    }
    assert.deepEqual(leer, []);
    assert.ok(wege.length > 20, `Nur ${wege.length} Adressen gefunden`);
    console.log(`       ${wege.length} Adressen`);
  });

  const r = rollen[0];
  await pruefe('Interview bis zur Auswertung', async () => {
    await oeffne(seite, '#trainer');
    await seite.locator(`[data-r="${r.id}"]`).click();
    await seite.locator('main textarea').first().fill('Wann ist die Entscheidung gefallen?');
    await seite.getByRole('button', { name: 'Gespräch beginnen' }).click();
    await seite.getByText(r.start).waitFor();
    const fragen = [
      ['Wann ist die Entscheidung gefallen?', r.off.nach[0][1]],
      ['Wohin fließt das Geld genau?', r.off.nach[1][1]],
      ['Finden Sie das gut?', null],
    ];
    for (const [i, [frage, antwort]] of fragen.entries()) {
      await seite.getByLabel('Deine Frage').fill(frage);
      await seite.getByRole('button', { name: 'Fragen', exact: true }).click();
      await seite.getByText(`${i + 1} von 8 Fragen`).waitFor();
      if (antwort) await seite.getByText(antwort).waitFor();
      await seite.waitForFunction((n) => JSON.parse(localStorage.getItem('academy-demo')).tr.chat.length === n, 3 + 2 * i);
    }
    await seite.getByRole('button', { name: 'Beenden und auswerten' }).click();
    await seite.getByText('3 Fragen gestellt').waitFor();
    assert.match(await seite.locator('main').innerText(), /Treffer/);
    assert.ok((await seite.locator('main').textContent()).includes(r.geheim));
  });

  const text = 'Die Gemeinde hat das Jugendzentrum am Montag leider sehr schnell geschlossen! Es ist eine Tatsache, dass viele Jugendliche jetzt eigentlich keinen Ort mehr haben, an dem sie sich am Nachmittag treffen können.';
  await pruefe('Schreibtrainer', async () => {
    await oeffne(seite, '#schreiben');
    await seite.getByLabel('Dein Text').fill(text);
    await seite.getByRole('button', { name: 'Text prüfen' }).click();
    await seite.locator('main mark').first().waitFor();
  });

  await pruefe('Stand übersteht das Neuladen', async () => {
    await seite.waitForFunction((t) => JSON.stringify(JSON.parse(localStorage.getItem('academy-demo')).sch).includes(JSON.stringify(t).slice(1, -1)), text);
    await seite.reload();
    assert.equal(await seite.getByLabel('Dein Text').inputValue(), text);
    await oeffne(seite, '#trainer');
    await seite.getByText('3 Fragen gestellt').waitFor();
  });

  await pruefe('Kein Überstand bei 360 px', async () => {
    await seite.setViewportSize({ width: 360, height: 740 });
    const zu = [];
    for (const w of wege) {
      await oeffne(seite, w);
      const b = await breite(seite);
      if (b) zu.push(`${w} ${b}`);
    }
    assert.deepEqual(zu, []);
  });

  await pruefe('Läuft auch mit gesperrtem Speicher', async () => {
    const k = await browser.newContext();
    await k.addInitScript(() => Object.defineProperty(window, 'localStorage', { get() { throw new DOMException('gesperrt', 'SecurityError'); } }));
    const s = await k.newPage();
    beobachte(s);
    await s.goto(`${BASIS}#trainer`);
    await s.locator(`[data-r="${r.id}"]`).click({ timeout: 8000 });
    await s.getByRole('button', { name: 'Gespräch beginnen' }).waitFor({ timeout: 8000 });
    await k.close();
  });

  await pruefe('Fehlerseite in jeder Tiefe', async () => {
    const s = await browser.newPage();
    const fremd = [];
    s.on('response', (x) => x.url().includes('/app/') && x.status() !== 200 && fremd.push(x.url()));
    assert.equal((await s.goto(`${BASIS}gibt/es/nicht`)).status(), 404);
    assert.deepEqual(fremd, []);
    await s.getByRole('link', { name: 'Zur Startseite' }).click();
    await s.waitForURL((u) => u.href.startsWith(BASIS) && !u.href.includes('gibt'));
    await s.close();
  });

  await browser.close();
  server.close();
  if (pannen.length) console.error(`\n${pannen.map((p) => `- ${p}`).join('\n')}`);
  console.log(`\n${zahl} Prüfungen, ${pannen.length ? `${pannen.length} Fehler` : 'alles in Ordnung'}`);
  process.exitCode = pannen.length ? 1 : 0;
})().catch((f) => {
  console.error(f);
  process.exit(1);
});

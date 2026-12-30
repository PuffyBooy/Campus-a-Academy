/* Ein ganzer Durchlauf im Browser: node tests/durchlauf.js [Ordner für Bilder]
 * Installation, Einladung per Mail, Anmeldung, Lektion, Interview, Schreibtrainer, Abmelden.
 * Braucht PHP, Playwright und die Datenbank aus tests/README.md. Port 8104 muss frei sein. */
const { execFileSync, spawn } = require('node:child_process');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { chromium } = require('playwright');

const WURZEL = path.join(__dirname, '..');
const BASIS = 'http://127.0.0.1:8104/';
const BILDER = process.argv[2];
const env = (name, vorgabe) => process.env[`ACADEMY_TEST_DB_${name}`] || vorgabe;
const DB = { host: env('HOST', '127.0.0.1'), name: env('NAME', 'academy_test'), user: env('USER', 'academy_test'), pass: env('PASS', 'academy_test') };
const PRAEFIX = `d${process.pid}_`;
const ordner = fs.mkdtempSync(path.join(os.tmpdir(), 'academy-durchlauf-'));
const site = path.join(ordner, 'site');
const post = path.join(ordner, 'post');
const PASSWORT = 'Kupferne-Regenrinne-42';
const pannen = [];
let zahl = 0;

/** Jeder Schritt baut auf den vorigen auf. Nach einem Fehler bricht der Lauf deshalb ab. */
let kaputt = false;
async function schritt(name, was) {
  if (kaputt) return;
  const vorher = pannen.length;
  try {
    await was();
  } catch (f) {
    kaputt = true;
    pannen.push(`${name}: ${f.message}`);
  }
  zahl++;
  console.log(`${pannen.length === vorher ? 'ok    ' : 'FEHLER'} ${name}`);
}

const breite = (seite) => seite.evaluate(() => {
  const rollt = (el) => { for (let p = el; p && p !== document.body; p = p.parentElement) if (getComputedStyle(p).overflowX !== 'visible') return true; return false; };
  const raus = [...document.querySelectorAll('body *')].find((el) => { const k = el.getBoundingClientRect(); return k.width && k.right > innerWidth + 1 && !rollt(el); });
  return document.documentElement.scrollWidth > innerWidth || raus ? `zu breit: <${raus?.localName} class="${raus?.className}">` : '';
});

/** Prüft die Seite schmal und breit und legt auf Wunsch Bilder ab. */
async function ansehen(seite, name) {
  for (const b of [360, 1280]) {
    await seite.setViewportSize({ width: b, height: b === 360 ? 740 : 900 });
    const zu = await breite(seite);
    if (zu) pannen.push(`${name} bei ${b}: ${zu}`);
    if (BILDER) await seite.screenshot({ path: path.join(BILDER, `${name}-${b}.png`), fullPage: true });
  }
}

function beobachte(seite) {
  seite.setDefaultTimeout(8000);
  seite.on('pageerror', (f) => pannen.push(`Skript: ${f.message}`));
  seite.on('console', (m) => m.type() === 'error' && pannen.push(`Konsole auf ${seite.url()}: ${m.text()}`));
  seite.on('request', (r) => !r.url().startsWith(BASIS) && !/^(data|blob):/.test(r.url()) && !r.url().startsWith('https://www.youtube-nocookie.com/') && pannen.push(`Fremde Anfrage: ${r.url()}`));
}

async function anmelden(seite) {
  await seite.goto(`${BASIS}anmelden`);
  await seite.locator('[name=email]').fill('mia@example.org');
  await seite.locator('[name=passwort]').fill(PASSWORT);
  await knopf(seite, 'Anmelden').click();
  await seite.waitForURL(BASIS);
}

const knopf = (seite, name) => seite.getByRole('button', { name, exact: true });

(async () => {
  fs.cpSync(path.join(WURZEL, 'website'), site, { recursive: true, filter: (p) => !/config\.php$|installation\.php$/.test(path.basename(p)) || path.basename(p) === 'installieren.php' });
  if (BILDER) fs.mkdirSync(BILDER, { recursive: true });
  // Ersatz für sendmail: Mails landen in einer Datei.
  const sendmail = path.join(ordner, 'sendmail');
  fs.writeFileSync(sendmail, `#!/bin/sh\ncat >> ${post}\n`, { mode: 0o755 });
  const server = spawn('php', ['-d', `sendmail_path=${sendmail}`, '-S', '127.0.0.1:8104', '-t', site, path.join(__dirname, 'server/router.php')], { env: { ...process.env, PHP_CLI_SERVER_WORKERS: '4' }, stdio: ['ignore', 'ignore', fs.openSync(path.join(ordner, 'log'), 'w')], detached: true });
  const browser = await chromium.launch();
  try {
    for (let i = 0; i < 50 && !(await fetch(BASIS).catch(() => null)); i++) await new Promise((f) => setTimeout(f, 100));
    const leitung = await (await browser.newContext()).newPage();
    beobachte(leitung);

    await schritt('Installation im Browser', async () => {
      await leitung.goto(BASIS);
      await ansehen(leitung, '01-code');
      const datei = fs.readdirSync(path.join(site, 'kern')).map((d) => path.join(site, 'kern', d)).find((d) => fs.statSync(d).isFile() && /^Code:/m.test(fs.readFileSync(d, 'utf8')));
      await leitung.getByLabel('Code aus der Datei').fill(fs.readFileSync(datei, 'utf8').match(/^Code:\s*(.+)$/m)[1]);
      await knopf(leitung, 'Weiter').click();
      await leitung.locator('[name=db_host]').waitFor();
      await ansehen(leitung, '02-installieren');
      const felder = { db_host: DB.host, db_name: DB.name, db_user: DB.user, db_pass: DB.pass, db_praefix: PRAEFIX, name: 'Lea Leitung', email: 'leitung@example.org', passwort: PASSWORT, passwort2: PASSWORT, mail_von: 'academy@example.org' };
      for (const [n, w] of Object.entries(felder)) await leitung.locator(`[name=${n}]`).fill(w);
      await leitung.locator('form:has([name=db_host]) button').last().click();
      await leitung.getByRole('button', { name: 'Abmelden' }).waitFor();
      await ansehen(leitung, '03-nach-installation');
    });

    await schritt('Gesperrt für Fremde', async () => {
      const fremd = await (await browser.newContext()).newPage();
      beobachte(fremd);
      await fremd.goto(BASIS);
      assert.match(fremd.url(), /anmelden/);
      assert.equal(await fremd.locator('header nav').count(), 0);
      await ansehen(fremd, '04-anmelden');
      await fremd.goto(`${BASIS}impressum`);
      await ansehen(fremd, '05-impressum');
      await fremd.close();
    });

    await schritt('Verwaltung', async () => {
      for (const s of ['verwaltung', 'verwaltung/menschen', 'verwaltung/einstellungen', 'verwaltung/rechtstexte', 'konto']) {
        const r = await leitung.goto(BASIS + s);
        assert.equal(r.status(), 200, s);
        assert.equal(await leitung.locator('h1').count(), 1, `${s}: eine Hauptüberschrift`);
        await ansehen(leitung, `06-${s.replace('/', '-')}`);
      }
    });

    let link = '';
    await schritt('Einladen per Mail', async () => {
      await leitung.goto(`${BASIS}verwaltung/menschen`);
      await leitung.locator('summary').first().click();
      await leitung.locator('form [name=name]').fill('Mia <b>Muster</b>');
      await leitung.locator('form [name=email]').fill('mia@example.org');
      await knopf(leitung, 'Einladen').click();
      await leitung.getByRole('heading', { name: 'Ergebnis' }).waitFor();
      assert.match(await leitung.locator('[role=status]').last().innerText(), /Die Einladung ist verschickt/);
      await ansehen(leitung, '07-eingeladen');
      const mail = fs.readFileSync(post, 'utf8').replace(/=\r?\n/g, '').replace(/=3D/g, '=');
      link = mail.match(/http:\/\/127\.0\.0\.1:8104\/passwort-setzen\?k=[0-9A-Za-z_-]+/)[0];
    });

    const mia = await (await browser.newContext({ reducedMotion: 'reduce' })).newPage();
    beobachte(mia);
    await schritt('Passwort setzen und anmelden', async () => {
      await mia.goto(link);
      await ansehen(mia, '08-passwort');
      for (const f of await mia.locator('input[type=password]').all()) await f.fill(PASSWORT);
      await mia.locator('main form button').click();
      if (await mia.locator('[name=email]').count()) {
        await mia.locator('[name=email]').fill('mia@example.org');
        await mia.locator('[name=passwort]').fill(PASSWORT);
        await knopf(mia, 'Anmelden').click();
      }
      await mia.goto(BASIS);
      await mia.locator('main h1').waitFor();
      assert.equal(await mia.getByRole('link', { name: 'Verwaltung' }).count(), 0);
      assert.equal((await mia.request.get(`${BASIS}verwaltung`)).status(), 403);
      await ansehen(mia, '09-start');
    });

    await schritt('Seiten der App', async () => {
      for (const h of ['kurse', 'schicht', 'kurs-redigieren', 'redigieren-r4', 'fall-f5', 'kurs-recherche', 'kurs-fakten', 'lektion-0', 'lektion-13', 'fall-f1', 'interview', 'trainer', 'schreiben']) {
        await mia.evaluate((x) => { location.hash = x; }, h);
        await mia.waitForTimeout(150);
        await ansehen(mia, `10-${h}`);
      }
    });

    await schritt('Video lädt erst nach dem Klick', async () => {
      await mia.route('https://www.youtube-nocookie.com/**', (r) => r.fulfill({ contentType: 'text/html', body: 'Video' }));
      await mia.goto(`${BASIS}#lektion-0`);
      assert.equal(await mia.locator('iframe').count(), 0);
      await mia.locator('[data-film]').first().click();
      assert.match(await mia.locator('iframe').getAttribute('src'), /^https:\/\/www\.youtube-nocookie\.com\/embed\//);
      await mia.frameLocator('iframe').getByText('Video').waitFor();
    });

    await schritt('Interview bis zur Auswertung', async () => {
      await mia.goto(`${BASIS}#trainer`);
      await mia.locator('[data-r]').first().click();
      await mia.locator('main textarea').first().fill('Wann ist die Entscheidung gefallen?');
      await knopf(mia, 'Gespräch beginnen').click();
      for (const [i, f] of ['Wann ist die Entscheidung gefallen?', '</script><script>alert(1)</script> Wohin fließt das Geld?', 'Finden Sie das gut?'].entries()) {
        await mia.getByLabel('Deine Frage').fill(f);
        await knopf(mia, 'Fragen').click();
        await mia.getByText(`${i + 1} von 8 Fragen`).waitFor();
        await mia.waitForFunction((n) => document.querySelectorAll('#ch .m:not(.ich):not(#tmp)').length === n, i + 2);
      }
      await ansehen(mia, '11-gespraech');
      await mia.getByRole('button', { name: 'Beenden und auswerten' }).click();
      await mia.getByRole('heading', { name: 'So lief dein Gespräch' }).waitFor();
      await ansehen(mia, '12-auswertung');
    });

    await schritt('Schreibtrainer', async () => {
      await mia.goto(`${BASIS}#schreiben`);
      await mia.getByLabel('Dein Text').fill('Die Gemeinde hat das Jugendzentrum leider sehr schnell geschlossen! Es ist eine Tatsache, dass viele Jugendliche jetzt eigentlich keinen Ort mehr haben, an dem sie sich treffen.');
      await knopf(mia, 'Text prüfen').click();
      await mia.locator('main mark').first().waitFor();
      await ansehen(mia, '13-schreiben');
      await mia.waitForResponse((r) => r.url().endsWith('/api/stand') && r.ok());
    });

    const MELDUNG = `Das Jugendzentrum in Oberwaldbach schließt mit Jahresende. Den Beschluss fasste der Gemeinderat am 9. Dezember, sagt Bürgermeisterin Helga Brandner im Interview. Auf Instagram hieß es, das Haus sei schon zu. Das stimmt nicht. Laut Leiterin hat es bis 31. Dezember offen. Auch die Kosten waren falsch angegeben. Im Budget der Gemeinde stehen 62.000 Euro im Jahr. Jede Woche kommen rund 80 Jugendliche ins Haus. In einer Umfrage waren 80 Prozent für den Erhalt. Die Gemeinde begründet das Aus mit Sparzwang. Gleichzeitig baut sie 40 neue Parkplätze um 180.000 Euro. Wohin die Jugendlichen im neuen Jahr gehen sollen, ist offen.`;
    await schritt('Redaktionsschicht: fragen, einreichen, redigieren, freigeben, besprechen', async () => {
      await mia.goto(`${BASIS}#schicht`);
      await mia.getByRole('link', { name: 'Schicht beginnen' }).click();
      await mia.waitForFunction(() => location.hash.startsWith('#fall-'));
      await mia.evaluate(() => { location.hash = 'schicht-interview'; });
      await knopf(mia, 'Gespräch beginnen').click();
      await mia.getByLabel('Deine Frage').fill('Wann ist die Entscheidung zur Schließung gefallen?');
      await knopf(mia, 'Fragen').click();
      await mia.getByText('Besprochen haben wir das im Oktober').waitFor();
      await knopf(mia, 'Hier noch einmal nachfragen').click();
      await mia.getByLabel('Deine Frage').fill('An welchem Tag wurde der verbindliche Beschluss gefasst?');
      await knopf(mia, 'Fragen').click();
      await mia.getByText('am 9. Dezember gefasst').waitFor();
      await ansehen(mia, '14-nachfragen');
      await knopf(mia, 'Antworten vergleichen').click();
      await mia.getByLabel('Was weißt du jetzt').fill('Beschlossen wurde erst im Dezember.');
      await mia.getByLabel('Ändere oder bestätige ihn').fill('Aus für das Jugendzentrum erst am 9. Dezember beschlossen');
      await ansehen(mia, '15-vergleich');
      const [gesichert] = await Promise.all([mia.waitForResponse((r) => r.url().endsWith('/api/stand')), knopf(mia, 'Titel bestätigen und schreiben').click()]);
      assert.equal(gesichert.status(), 200);
      await mia.reload();
      await mia.getByLabel('Dein Text').fill(MELDUNG);
      await mia.getByLabel('Wann fiel der Beschluss?').fill('Oktober');
      await mia.getByLabel('Fundstelle zum Zeitpunkt').selectOption('interview');
      await ansehen(mia, '16-schicht-schreiben');
      await knopf(mia, 'An die Redaktion schicken').click();
      await mia.locator('.status').getByText('Eingereicht').waitFor();

      await leitung.goto(`${BASIS}verwaltung/abgaben`);
      await ansehen(leitung, '17-abgaben');
      await leitung.getByRole('link', { name: 'Mia <b>Muster</b>' }).click();
      // Markieren wie mit der Maus füllt das Feld.
      await leitung.evaluate(() => {
        const n = document.querySelector('.wortlaut').firstChild, i = n.data.indexOf('80 Prozent'), r = document.createRange();
        r.setStart(n, i);
        r.setEnd(n, i + 10);
        getSelection().removeAllRanges();
        getSelection().addRange(r);
      });
      await leitung.locator('.wortlaut').dispatchEvent('mouseup');
      await leitung.waitForFunction(() => document.querySelector('#f-zitat').value === '80 Prozent');
      await leitung.getByLabel('Deine Frage oder dein Hinweis').fill('Wer hat tatsächlich abgestimmt?');
      await knopf(leitung, 'Kommentar speichern').click();
      await knopf(leitung, 'Zur Überarbeitung geben').click();
      await leitung.locator('.status').getByText('Zur Überarbeitung').waitFor();

      await knopf(mia, 'Nach Rückmeldung sehen').click();
      await mia.getByText('Wer hat tatsächlich abgestimmt?').waitFor();
      assert.equal(await mia.locator('.wortlaut mark').innerText(), '80 Prozent1');
      await mia.getByRole('link', { name: 'Meldung überarbeiten' }).click();
      await mia.getByLabel('Dein Text').fill(MELDUNG.replace('In einer Umfrage waren 80 Prozent', 'In einer Story-Umfrage waren acht von zehn Teilnehmenden'));
      await knopf(mia, 'Version 2 an die Redaktion schicken').click();
      await mia.locator('.status').getByText('Eingereicht').waitFor();
      await ansehen(mia, '18-versionen');

      await leitung.reload();
      await ansehen(leitung, '19-redigieren');
      assert.equal(await leitung.locator('[data-fassung]').count(), 2);
      await leitung.locator('#f-zitat').fill('Sparzwang');
      await leitung.getByLabel('Deine Frage oder dein Hinweis').fill('Wer sagt das?');
      await knopf(leitung, 'Kommentar speichern').click();
      await knopf(leitung, 'Zur Überarbeitung geben').click();
      await leitung.locator('.status').getByText('Zur Überarbeitung').waitFor();
      await mia.goto(`${BASIS}?neu#schicht-schreiben`);
      await mia.getByLabel('Dein Text').fill(MELDUNG.replace('mit Sparzwang', 'laut Aussendung mit Sparen'));
      await knopf(mia, 'Version 3 an die Redaktion schicken').click();
      await mia.getByText('Ältere Versionen').waitFor();
      await leitung.reload();
      // Bei drei Versionen steht die älteste zuletzt auf der Seite. Markieren zählt trotzdem nur in der neuesten.
      const markiere = (nr) => leitung.evaluate((n) => {
        const k = [...document.querySelectorAll('[data-fassung]')].find((x) => x.querySelector('.kick').textContent.startsWith(`Version ${n} `));
        k.closest('details')?.setAttribute('open', '');
        getSelection().selectAllChildren(k.querySelector('h2'));
      }, nr);
      await markiere(1);
      await leitung.waitForTimeout(100);
      assert.equal(await leitung.locator('#f-zitat').inputValue(), '');
      await markiere(3);
      await leitung.waitForFunction(() => document.querySelector('#f-zitat').value.startsWith('Aus für das'));
      await knopf(leitung, 'Freigeben').click();
      await leitung.locator('.status').getByText('Freigegeben').first().waitFor();
      await leitung.goto(`${BASIS}verwaltung/sitzung`);
      await leitung.getByLabel('Aus für das Jugendzentrum').check();
      await knopf(leitung, 'Auswahl zeigen').click();
      await leitung.getByText('Überschrift A').waitFor();
      await ansehen(leitung, '20-sitzung');
      assert.ok(!(await leitung.locator('main').innerText()).includes('Mia'));
      await mia.goto(`${BASIS}#schreiben`);
      await mia.reload();
    });

    await schritt('Lernstand am Server, auch auf einem anderen Gerät', async () => {
      const zweites = await (await browser.newContext()).newPage();
      beobachte(zweites);
      await anmelden(zweites);
      await zweites.goto(`${BASIS}#schreiben`);
      assert.match(await zweites.getByLabel('Dein Text').inputValue(), /Jugendzentrum/);
      await zweites.goto(`${BASIS}#trainer`);
      await zweites.getByRole('heading', { name: 'So lief dein Gespräch' }).waitFor();
      await knopf(zweites, 'Abmelden').click();
      await zweites.waitForURL(/anmelden/);
      await zweites.close();
    });

    await schritt('Rückmeldung der KI in der App', async () => {
      await mia.route('**/api/schreiben/rueckmeldung', (r) => r.fulfill({ json: { lob: 'Klarer Einstieg.', hinweise: [{ stelle: '<b>x</b>', hinweis: 'Kürzer.' }], frage: 'Wer sagt das?' } }));
      await mia.evaluate(() => { document.querySelector('#sk').hidden = false; });
      await knopf(mia, 'Rückmeldung der KI').click();
      await mia.getByText('Klarer Einstieg.').waitFor();
      await mia.getByText('„<b>x</b>“').waitFor();
    });

    await schritt('Abgelaufene Sitzung wird gemeldet', async () => {
      await mia.context().clearCookies();
      const i = pannen.length;
      await mia.getByLabel('Dein Text').fill('Neuer Text nach dem Ablauf der Sitzung.');
      await mia.locator('#hinweis').waitFor();
      pannen.splice(i, pannen.length, ...pannen.slice(i).filter((p) => !/status of 40[13]/.test(p)));
      await anmelden(mia);
      await mia.goto(`${BASIS}#schreiben`);
      assert.equal(await mia.getByLabel('Dein Text').inputValue(), 'Neuer Text nach dem Ablauf der Sitzung.');
    });

    await schritt('Altes Fenster überschreibt keinen neueren Text', async () => {
      const alt = await mia.context().newPage();
      beobachte(alt);
      await alt.goto(`${BASIS}#lektion-0`);
      const gespeichert = (s) => s.waitForResponse((r) => r.url().endsWith('/api/stand') && r.ok());
      await Promise.all([gespeichert(mia), mia.getByLabel('Dein Text').fill('Am Handy geschrieben.')]);
      await alt.evaluate(() => { location.hash = 'schreiben'; });
      await alt.locator('[data-a=vorspann]').click();
      await Promise.all([gespeichert(alt), alt.getByLabel('Dein Text').fill('Im alten Fenster geschrieben.')]);
      await mia.reload();
      await mia.locator('[data-a=meldung]').click();
      assert.equal(await mia.getByLabel('Dein Text').inputValue(), 'Am Handy geschrieben.');
      await mia.locator('[data-a=vorspann]').click();
      assert.equal(await mia.getByLabel('Dein Text').inputValue(), 'Im alten Fenster geschrieben.');
      await alt.close();
    });

    await schritt('Neu laden, während die Antwort noch kommt', async () => {
      await mia.goto(`${BASIS}#trainer`);
      await knopf(mia, 'Andere Person').click();
      await mia.locator('[data-r]').first().click();
      await knopf(mia, 'Gespräch beginnen').click();
      let halten = true;
      await mia.route('**/api/interview/frage', async (r) => { if (halten) await new Promise((f) => setTimeout(f, 1500)); await r.continue().catch(() => {}); });
      await mia.getByLabel('Deine Frage').fill('Wohin fließt das Geld?');
      await knopf(mia, 'Fragen').click();
      await mia.waitForResponse((r) => r.url().endsWith('/api/stand') && r.ok());
      await mia.reload();
      assert.equal(await mia.getByLabel('Deine Frage').inputValue(), 'Wohin fließt das Geld?');
      await knopf(mia, 'Fragen').click();
      await mia.evaluate(() => { location.hash = 'kurse'; });
      await mia.waitForResponse((r) => r.url().endsWith('/api/interview/frage') && r.ok());
      halten = false;
      await mia.evaluate(() => { location.hash = 'trainer'; });
      await mia.getByText('1 von 8 Fragen').waitFor();
      await mia.getByLabel('Deine Frage').fill('Wer hat das entschieden?');
      await knopf(mia, 'Fragen').click();
      await mia.getByText('2 von 8 Fragen').waitFor();
      await mia.waitForFunction(() => document.querySelectorAll('#ch .m').length === 5 && !document.querySelector('#tmp'));
    });
  } finally {
    await browser.close();
    try { process.kill(-server.pid); } catch { /* schon beendet */ }
    execFileSync('php', ['-r', '$d=new PDO("mysql:host=$argv[1];dbname=$argv[2]",$argv[3],$argv[4]);$d->exec("SET FOREIGN_KEY_CHECKS=0");foreach($d->query("SHOW TABLES LIKE \'$argv[5]%\'")->fetchAll(PDO::FETCH_COLUMN) as $t){$d->exec("DROP TABLE `$t`");}', '--', DB.host, DB.name, DB.user, DB.pass, PRAEFIX.replace('_', '\\_')]);
    const log = fs.readFileSync(path.join(ordner, 'log'), 'utf8').split('\n').filter((z) => /Warning|Notice|Fatal|Deprecated|Academy:/.test(z));
    if (log.length) pannen.push(`PHP-Protokoll:\n${log.slice(0, 8).join('\n')}`);
    fs.rmSync(ordner, { recursive: true, force: true });
  }
  if (pannen.length) console.error(`\n${pannen.map((p) => `- ${p}`).join('\n')}`);
  console.log(`\n${zahl} Schritte, ${pannen.length ? `${pannen.length} Fehler` : 'alles in Ordnung'}`);
  process.exitCode = pannen.length ? 1 : 0;
})().catch((f) => {
  console.error(f);
  process.exit(1);
});

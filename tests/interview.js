/* Test des Interviews mit der 3D-Figur im Browser: node tests/interview.js [Ordner für Bilder] [Teil eines Namens]
 * Baut _site/ neu und braucht dafür PHP, dazu Playwright mit Chromium. Port 8104 muss frei sein.
 * Mikrofon, Stimme, Azure und KI sind nachgestellt. Echter Ton und echte Schlüssel werden hier nicht geprüft. */
const { execFileSync } = require('node:child_process');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const http = require('node:http');
const path = require('node:path');
const { chromium } = require('playwright');

const WURZEL = path.join(__dirname, '..');
const SITE = path.join(WURZEL, '_site');
const HOST = 'http://127.0.0.1:8104';
const BASIS = `${HOST}/Campus-a-Academy/interview/`;
const BILDER = process.argv[2];
const NUR = process.argv[3]; // Teil eines Namens, um nur diesen Ablauf zu prüfen
const TYPEN = { html: 'text/html', js: 'text/javascript', mjs: 'text/javascript', css: 'text/css', webp: 'image/webp', ttf: 'font/ttf' };
const server = http.createServer((anfrage, antwort) => {
  const pfad = decodeURIComponent(new URL(anfrage.url, HOST).pathname).replace(/\/$/, '/index.html');
  const datei = path.join(SITE, pfad.replace('/Campus-a-Academy/', '/'));
  const da = datei.startsWith(SITE + path.sep) && fs.existsSync(datei);
  antwort.writeHead(da ? 200 : 404, { 'Content-Type': TYPEN[path.extname(datei).slice(1)] || 'application/octet-stream' });
  antwort.end(da ? fs.readFileSync(datei) : '');
});

/** Stellt Mikrofon, Erkennung und Stimme des Browsers nach. sag() spricht einen Satz ins Mikrofon. */
function nachbau({ erkennung, mikro, taub, tonspur }) {
  window.gesagt = [];
  // Merkt sich alle Zustände, denn ohne Grafikkarte ist der Test langsamer als das Gespräch.
  window.war = [];
  document.addEventListener('DOMContentLoaded', () => new MutationObserver(() => window.war.push(document.body.dataset.zustand)).observe(document.body, { attributeFilter: ['data-zustand'] }));
  // Vier Bilder pro Sekunde reichen dem Test und halten den Rechner frei.
  window.requestAnimationFrame = (f) => setTimeout(() => f(performance.now()), 250);
  window.cancelAnimationFrame = clearTimeout;
  let rec = null;
  window.sag = (t) => { window.war = []; const r = [{ transcript: t }]; r.isFinal = true; rec.onresult({ results: [r] }); };
  window.offen = () => !!rec;
  // taub: Nach ihrer Stimme bleibt das Mikrofon beim ersten Versuch stumm, wie es Browser manchmal tun.
  let starts = 0;
  class SR { start() { starts++; if (taub && starts % 2) return; rec = this; setTimeout(() => this.onaudiostart?.()); } abort() { rec = null; } stop() { if (rec === this) { rec = null; setTimeout(() => this.onend()); } } }
  window.SpeechRecognition = window.webkitSpeechRecognition = erkennung ? SR : undefined;
  navigator.mediaDevices.getUserMedia = async () => { if (!mikro) throw new DOMException('', 'NotAllowedError'); 
    if (!tonspur) return { getTracks: () => [] };
    const c = new AudioContext(), o = new OscillatorNode(c, { frequency: 220 }), z = c.createMediaStreamDestination();
    o.connect(z); o.start(); return z.stream; };
  speechSynthesis.getVoices = () => [{ lang: 'de-AT', name: 'Test' }];
  window.SpeechSynthesisUtterance = class { constructor(t) { this.text = t; } };
  let uhr;
  speechSynthesis.speak = (u) => { window.gesagt.push(u.text); u.onstart(); if (!window.redetWeiter) uhr = setTimeout(() => u.onend(), 1500); };
  speechSynthesis.cancel = () => { clearTimeout(uhr); };
}
const SDK = `window.gesagt=[];{let rec=null;window.offen=()=>!!rec;window.sag=t=>{window.war=[];rec.recognizing(null,{result:{text:t.slice(0,9)}});rec.recognized(null,{result:{text:t}})};
const ton=()=>{const n=12000,b=new ArrayBuffer(44+n*2),v=new DataView(b),w=(o,s)=>[...s].forEach((c,i)=>v.setUint8(o+i,c.charCodeAt(0)));w(0,'RIFF');v.setUint32(4,36+n*2,true);w(8,'WAVEfmt ');v.setUint32(16,16,true);v.setUint16(20,1,true);v.setUint16(22,1,true);v.setUint32(24,24000,true);v.setUint32(28,48000,true);v.setUint16(32,2,true);v.setUint16(34,16,true);w(36,'data');v.setUint32(40,n*2,true);return b};
window.SpeechSDK={SpeechSynthesisOutputFormat:{},SpeechConfig:{fromAuthorizationToken:(t,r)=>({t,r,setProperty(){}})},PropertyId:{},AudioStreamFormat:{getWaveFormatPCM:(...a)=>window.format=a},AudioInputStream:{createPushStream:()=>({write(b){window.bytes=(window.bytes||0)+b.byteLength},close(){}})},AudioConfig:{fromStreamInput:s=>s},PhraseListGrammar:{fromRecognizer:()=>({addPhrases(){}})},
SpeechRecognizer:class{startContinuousRecognitionAsync(ok){rec=this;ok()}stopContinuousRecognitionAsync(ok){rec=null;ok()}close(){}},
SpeechSynthesizer:class{speakSsmlAsync(x,ok){(window.ssml??=[]).push(x);const t=new DOMParser().parseFromString(x,'text/xml').documentElement.textContent;gesagt.push(t);[2,19,6].forEach((id,i)=>this.visemeReceived(null,{visemeId:id,audioOffset:i*1e6}));ok({audioData:ton()})}close(){}}}}`;

const pannen = [];
let browser;
async function pruefe(name, optionen, was) {
  if (NUR && !name.includes(NUR)) return;
  const kontext = await browser.newContext({ viewport: optionen.fenster || { width: 1280, height: 760 } });
  const seite = await kontext.newPage(), fehler = [];
  seite.setDefaultTimeout(90000); // Manche Rechner auf GitHub sind zeitweise um ein Vielfaches langsamer.
  try {
    seite.on('pageerror', (f) => fehler.push(f.message));
    seite.on('console', (m) => m.type() === 'error' && !(optionen.netzfehler && /Failed to load/.test(m.text())) && fehler.push(m.text()));
    seite.on('request', (r) => { if (!r.url().startsWith(BASIS) && !/^(data|blob):/.test(r.url()) && !optionen.schluessel) fehler.push('Fremde Anfrage: ' + r.url()); });
    await seite.addInitScript(nachbau, { erkennung: true, mikro: true, ...optionen });
    if (optionen.schluessel) await optionen.schluessel(seite);
    await seite.goto(BASIS);
    await seite.waitForFunction(() => document.getElementById('los').textContent === 'Interview beginnen', null, { timeout: 90000 });
    await was(seite, async (n) => { if (BILDER) { await seite.waitForTimeout(900); await seite.screenshot({ path: path.join(BILDER, n + '.png') }); } });
    assert.equal(await seite.evaluate(() => document.documentElement.scrollWidth - innerWidth), 0, 'zu breit');
    assert.deepEqual(fehler, []);
    console.log('ok     ' + name);
  } catch (f) {
    pannen.push(name);
    // Was lag zuletzt auf der Seite? Hilft, wenn ein Klick nur auf GitHub hängen bleibt.
    const stand = await Promise.race([seite.evaluate(() => [document.body.dataset.zustand, document.body.dataset.phase, ...[...document.querySelectorAll('main,form')].map((m) => m.id + (m.hidden ? ' zu' : ' offen')), document.visibilityState].join(', ')), new Promise((r) => setTimeout(r, 5000, 'Seite antwortet nicht'))]).catch((e) => e.message);
    console.log('       Stand: ' + stand);
    console.log(`FEHLER ${name}: ${f.stack.split('\n').filter((z) => /^(\w|- )|interview.js/.test(z.trim())).join(' ')} ${fehler.join(' | ')}`);
  }
  await kontext.close();
}
const lage = (seite, z) => seite.waitForFunction((x) => window.war.includes(x), z, { timeout: 90000 });
const hoert = (seite) => seite.waitForFunction(() => document.body.dataset.zustand === 'hoert' && offen(), null, { timeout: 90000 });

(async () => {
  execFileSync('php', [path.join(WURZEL, 'demo/bauen.php')]);
  await new Promise((r) => server.listen(8104, '127.0.0.1', r));
  browser = await chromium.launch({ args: ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist', '--autoplay-policy=no-user-gesture-required'] });

  const ablauf = (vorsatz) => async (s, bild) => {
    await bild(vorsatz + '1-start');
    assert.equal(await s.locator('#gespraech input, #gespraech textarea:not(#notiz)').count(), 0, 'Es gibt noch ein Feld zum Tippen');
    await s.fill('#meine li:first-child input', 'Warum sperren Sie zu?');
    assert.match(await s.innerText('#meine'), /Offene Frage/);
    await s.click('#los');
    await hoert(s); // Nach der Begrüßung geht das Mikrofon von selbst auf.
    await s.evaluate(() => sag('wann genau wurde der verbindliche beschluss gefasst'));
    assert.equal(await s.textContent('#fragen'), 'Warum sperren Sie zu?');
    await bild(vorsatz + '2-hoert');
    await lage(s, 'spricht'); // Nach der Pause geht die Frage von selbst ab.
    await bild(vorsatz + '3-spricht');
    await hoert(s);
    assert.equal(await s.textContent('#zahl'), '1 von 8 Fragen');
    await s.evaluate(() => { sag('verhört'); document.getElementById('weg').click(); }); // Ohne Grafikkarte wäre ein echter Klick langsamer als die Sprechpause.
    await s.waitForFunction(() => document.getElementById('ich').hidden && offen());
    await hoert(s);
    assert.equal(await s.textContent('#zahl'), '1 von 8 Fragen');
    // Sie redet weiter, bis sie unterbrochen wird. So hängt der Test nicht am Tempo des Rechners.
    await s.evaluate(() => { window.redetWeiter = true; sag('Wohin geht das Geld?'); document.getElementById('mikro').click(); });
    await lage(s, 'spricht');
    await s.click('#mikro'); // unterbrechen
    await hoert(s);
    await s.click('#ende');
    await s.waitForSelector('#liste');
    const text = await s.innerText('#auswertung');
    assert.match(text, /Wann genau wurde der verbindliche beschluss gefasst\?/);
    assert.match(text, /9\. Dezember/);
    assert.match(text, /Parkplätze/);
    assert.doesNotMatch(text, /verhört/i);
    assert.equal(await s.evaluate(() => offen()), false, 'Das Mikrofon ist noch offen');
    await bild(vorsatz + '4-auswertung');
    await s.click('#auswertung button');
    await s.waitForSelector('#los:visible');
  };

  await Promise.all([
    pruefe('Ganzes Gespräch ohne Schlüssel am Computer', {}, ablauf('pc-')),
    pruefe('Ganzes Gespräch ohne Schlüssel in Handygröße', { fenster: { width: 390, height: 844 } }, async (s, bild) => {
      await ablauf('handy-')(s, bild);
      await s.click('#los');
      await lage(s, 'spricht');
      await s.click('#blockauf');
      await s.waitForTimeout(400);
      await bild('handy-5-block');
      await s.click('#blockzu');
    }),
  ]);
  await Promise.all([
    pruefe('Mit Schlüsseln: Azure und KI', { tonspur: true,
      schluessel: async (s) => {
        await s.addInitScript(() => sessionStorage.setItem('interview-schluessel', JSON.stringify({ azure: 'abc', region: 'westeurope', ki: 'sk-ant-test' })));
        await s.route(/speech-sdk\.js/, (r) => r.fulfill({ contentType: 'text/javascript', body: SDK }));
        await s.route(/api\.cognitive\.microsoft\.com/, (r) => r.fulfill({ body: 'token', headers: { 'Access-Control-Allow-Origin': '*' } }));
        await s.route(/api\.anthropic\.com/, (r) => {
          const kopf = { 'Access-Control-Allow-Origin': '*' };
          if (r.request().method() === 'GET') return r.fulfill({ json: {}, headers: kopf });
          const e = r.request().postDataJSON();
          const frage = e.messages[0].content.split('Neue Frage:\n')[1];
          const text = /Redakteur/.test(e.system) ? '{"gut":"Der Einstieg sitzt.","punkte":[{"stelle":"","rat":"Wer ist betroffen?"}]}' : /Interviewlehrer/.test(e.system) ? 'Hier: {"fazit":"Du hast gezielt gefragt.","kriterien":[{"name":"Offene Fragen","punkte":2,"warum":"Nur eine Frage war offen."},{"name":"Nachhaken","punkte":4,"warum":"Du bist drangeblieben."}],"schwach":{"frage":"Stimmt das?","besser":"Wie kam es dazu?","warum":"So muss sie erzählen."}}' : JSON.stringify({ frage, stimmung: 'genervt', geduld: 6, antwort: 'Das war im Dezember. Mehr sage ich nicht.' });
          return r.fulfill({ json: { stop_reason: 'end_turn', content: [{ type: 'text', text }] }, headers: kopf });
        });
      },
    }, async (s, bild) => {
      await s.waitForFunction(() => /Azure.*KI/.test(document.getElementById('womit').textContent));
      await s.click('#los');
      for (let i = 1; i <= 8; i++) {
        await hoert(s);
        // Bei den ersten zwei Fragen muss wirklich neuer Ton ankommen, also auch nachdem sie gesprochen hat.
        if (i < 3) { await s.evaluate(() => { window.bytes = 0; }); await s.waitForFunction(() => window.bytes > 8000 && document.body.dataset.offen === 'true'); }
        await s.evaluate(() => { sag('Wie kam es dazu?'); document.getElementById('mikro').click(); }); if (i < 8) await s.waitForFunction((n) => document.getElementById('zahl').textContent.startsWith(n + ' von'), i); }
      await lage(s, 'schluss'); // Nach acht Fragen verabschiedet sie sich.
      assert.ok((await s.evaluate(() => gesagt)).some((t) => /Musikverein\.$/.test(t)));
      assert.deepEqual(await s.evaluate(() => format), [16000, 16, 1]);
      assert.ok((await s.evaluate(() => ssml)).some((x) => /rate="-5%"/.test(x)), 'Die Stimme ist nicht genervt');
      await s.click('#mikro');
      await s.waitForSelector('.noten');
      assert.match(await s.innerText('#auswertung'), /Du hast gezielt gefragt/);
      assert.equal(await s.locator('#liste li').count(), 8);
      assert.match(await s.innerText('#liste'), /genervt/);
      await bild('ki-auswertung');
      await s.click('#artikel > button');
      await s.fill('#a-titel', 'Jugendzentrum sperrt zu');
      await s.fill('#a-text', 'Rund 80 Jugendliche verlieren ihren Treffpunkt. Bürgermeisterin Brandner sagt: „Das habe ich nie gesagt.“ Es kostet 99.000 Euro.');
      await s.click('.zitat >> nth=0');
      await s.click('.schreiben .reihe button >> nth=0');
      await s.waitForFunction(() => /Der Einstieg sitzt/.test(document.querySelector('.hinweise').textContent));
      const h = await s.innerText('.hinweise');
      assert.match(h, /nicht in der Mitschrift: „Das habe ich nie gesagt\.“/);
      assert.match(h, /99\.000/);
      assert.match(h, /Bisher ist es eines/);
      assert.doesNotMatch(h, /Zahl 80/);
      await bild('artikel');
    }),
    pruefe('Schlüssel eintragen, merken und löschen', { netzfehler: true, schluessel: async (s) => { await s.route(/microsoft\.com|anthropic\.com/, (r) => r.abort()); } }, async (s, bild) => {
      await s.click('#technik');
      await bild('schluessel');
      await s.fill('#azure', 'abc123');
      await s.click('#form button[value=ok]');
      await s.waitForFunction(() => /Azure ist nicht erreichbar/.test(document.getElementById('womit')?.textContent));
      assert.equal(await s.evaluate(() => localStorage.length + ' ' + sessionStorage.length), '0 1');
      await s.click('#technik');
      await s.click('#loeschen');
      await s.waitForFunction(() => /Ersatz/.test(document.getElementById('womit')?.textContent));
      assert.equal(await s.evaluate(() => sessionStorage.length), 0);
    }),
    pruefe('Mikrofon öffnet sich trotz stummem Start, und sie bricht nach Beleidigungen ab', { taub: true }, async (s, bild) => {
      await s.click('#los');
      for (const [q, z] of [['Haben Sie die Jugendlichen belogen?', 'empoert'], ['Sie sind ja unfähig', 'wuetend']]) {
        await hoert(s);
        await s.waitForFunction(() => document.body.dataset.offen === 'true');
        await s.evaluate((x) => { window.redetWeiter = true; sag(x); document.getElementById('mikro').click(); }, q);
        await lage(s, 'spricht');
        await bild('stimmung-' + z);
        await s.evaluate(() => { window.redetWeiter = false; });
        if (z === 'empoert') await s.click('#mikro');
      }
      await s.click('#mikro');
      await s.waitForFunction(() => /abgebrochen/.test(document.getElementById('lage').textContent));
      await s.click('#mikro');
      await s.waitForSelector('#liste');
      assert.match(await s.innerText('#auswertung'), /empört[\s\S]*wütend[\s\S]*abgebrochen/);
    }),
    pruefe('Mikrofon gesperrt', { mikro: false }, async (s) => {
      await s.click('#los');
      await s.waitForFunction(() => /gesperrt/.test(document.getElementById('vorlage').textContent));
    }),
    pruefe('Browser ohne Spracherkennung', { erkennung: false }, async (s) => {
      assert.ok(await s.isDisabled('#los'));
      assert.match(await s.textContent('#vorlage'), /Chrome/);
    }),
  ]);
  await browser.close();
  server.close();
  console.log(pannen.length ? `\n${pannen.length} fehlgeschlagen` : '\nAlles in Ordnung');
  process.exitCode = pannen.length ? 1 : 0;
})();

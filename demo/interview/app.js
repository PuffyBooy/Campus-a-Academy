import{R,VORBEREITUNG,MAX,GEDULD,STIMMUNGEN,ABBRUCH,SCHLUSS,alsFrage,frageart,wirkung,festeAntwort,rollentext,auswertungstext}from'./rolle.js';
import{stimmungen,zeigeStimmung}from'./mimik.js';
import{artikel}from'./artikel.js';
import{baue}from'./stimme.js';
import{baueOhr}from'./ohr.js';
import{azureFehler,mitAzure}from'./azure.js';
import{S,gemerkt,speichere,ki,kiGeht}from'./schluessel.js';
const $=i=>document.getElementById(i),B=document.body.dataset;
// Pause nach dem letzten Wort, bis die Frage abgeschickt wird. Kürzer, wenn die Erkennung schon ein Fragezeichen setzt.
const STILLE=3000,STILLE_FRAGE=1700,LEER=60000; // LEER: so lange wartet das Mikrofon auf das erste Wort.
let kopf,stimme,ohr,chat=[],nr=0,beginn=0,takt,gehoert='',stilleUhr,offen=false,geduld=GEDULD;
const fragen=()=>chat.filter(c=>c.v==='ich').length;
const zeige=(i,t)=>{$(i).textContent=t;$(i).hidden=!t};

const LAGE={
  bereit:()=>fragen()?'Tipp auf das Mikrofon und frag weiter.':'Tipp auf das Mikrofon und stell deine erste Frage.',
  hoert:()=>gehoert?'Mach eine kurze Pause oder tipp auf Fertig.':offen?'Du bist dran. Sprich einfach los.':'Das Mikrofon geht auf.',
  denkt:()=>'Helga Brandner überlegt.',
  spricht:()=>'Du darfst sie unterbrechen.',
  schluss:()=>geduld>0?'Das Gespräch ist vorbei.':'Sie hat das Gespräch abgebrochen.'};
const KNOPF={bereit:'Frage stellen',hoert:'Fertig',denkt:'Moment',spricht:'Unterbrechen',schluss:'Zur Auswertung'};
function zustand(z,meldung){
  B.zustand=z;B.offen=z==='hoert'&&offen;$('mikrotext').textContent=KNOPF[z];$('mikro').disabled=z==='denkt';$('lage').textContent=meldung||LAGE[z]();
  $('weg').hidden=z!=='hoert'||!gehoert;$('blockauf').hidden=!$('weg').hidden;
  $('zahl').textContent=`${fragen()} von ${MAX} Fragen`;
}

async function figur(){
  // Ohne createImageBitmap lädt three.js die Bilder als <img>. Das erlauben auch strenge Sicherheitsregeln.
  try{window.createImageBitmap=undefined}catch{}
  const[{TalkingHead},{LipsyncDe}]=await Promise.all([import('talkinghead'),import('lipsync-de')]);
  kopf=new TalkingHead($('figur'),{ttsEndpoint:'-',lipsyncModules:[],cameraView:'head',cameraDistance:innerWidth<=860?.8:.5,cameraY:innerWidth<=860?.42:.36,cameraX:-.17,cameraRotateEnable:false,modelPixelRatio:Math.min(devicePixelRatio,2),
    lightAmbientColor:0xffeedd,lightAmbientIntensity:.55,lightDirectColor:0xf4f6ff,lightDirectIntensity:3.4,lightDirectPhi:1.1,lightDirectTheta:-.75,avatarIdleEyeContact:.95,avatarSpeakingEyeContact:.95,avatarIdleHeadMove:.2,avatarSpeakingHeadMove:.35});
  kopf.lipsync.de=new LipsyncDe();
  ruhig(kopf);stimmungen(kopf);
  // Manche Umgebungen liefern .glb nicht aus. Dann kommt dieselbe Figur aus figur-daten.js.
  const holen=window.fetch.bind(window);
  window.fetch=async(...a)=>{
    if(!String(a[0]?.url||a[0]).endsWith('brandner.glb'))return holen(...a);
    try{const r=await holen(...a);if(r.ok)return r}catch{}
    const{default:d}=await import('./figur-daten.js');
    return new Response(Uint8Array.from(atob(d),c=>c.charCodeAt(0)),{headers:{'Content-Type':'model/gltf-binary'}});
  };
  await kopf.showAvatar({url:'brandner.glb',body:'F',avatarMood:'neutral',lipsyncLang:'de'},e=>{if(e.lengthComputable)$('los').textContent=`Die Figur wird geladen, ${Math.min(100,Math.round(e.loaded/e.total*100))} %`});
  // Der eingebaute Ausgleich für die Füße rutscht je nach Start um sieben Zentimeter und schob sie aus dem Bild.
  kopf.opt.update=()=>{kopf.objectHips.position.y=1};
  // Zähne sind im Schatten des Mundes nie reinweiß.
  kopf.scene.traverse(o=>{if(/teeth/i.test(o.name)&&o.material)o.material.color.setRGB(.74,.68,.6)});
  stimme=await baue(kopf);
}
// Kopf und Augen kurz in eine Richtung drehen. 0,0 ist geradeaus zur Person.
function blick(k,x,y,t){
  const i=k.animQueue.findIndex(a=>a.template.name==='lookat');if(i>=0)k.animQueue.splice(i,1);
  k.animQueue.push(k.animFactory({name:'lookat',dt:[750,t],vs:{bodyRotateX:[x],bodyRotateY:[y],eyesRotateX:[-3*x],eyesRotateY:[-5*y],eyeContact:[0],headMove:[0]}}));
}
// Eine Bürgermeisterin im Interview hält still, schaut her und wirkt freundlich.
function ruhig(k){
  const p=k.poseTemplates.straight.props;
  for(const b of['Hips','Spine','Spine1','Spine2','Neck','Head'])Object.assign(p[b+'.rotation'],{y:0,z:0});
  p['Head.rotation'].x=-.12;p['Neck.rotation'].x=-.04;k.poseTemplates.side=k.poseTemplates.straight;
  // Der eingebaute Blick richtet sich nach der Lage im Fenster und ging nach unten.
  k.lookAtCamera=k.lookAhead=t=>{if(t)blick(k,(Math.random()-.5)*.05,(Math.random()-.5)*.05,t)};
  const n=k.animMoods.neutral;
  n.baseline={eyesLookDown:0,browInnerUp:.25,browOuterUpLeft:.12,browOuterUpRight:.12,mouthSmile:.14};
  for(const a of n.anims){
    if(a.name==='pose'){delete a.alt;a.delay=[60000,90000];a.vs={pose:['straight']}}
    if(a.name==='head')for(const z of[a.idle,a.speaking])for(const s in z.vs)z.vs[s]=[z.vs[s][0].slice(0,2).map(x=>x*.35)];
    if(a.name==='mouth')a.vs={mouthPucker:[[0,.08]],mouthRollLower:[[0,.08]]};
    if(a.name==='misc')a.vs={browInnerUp:[[.15,.35]],eyeSquintLeft:[[0,.1]],eyeSquintRight:[[0,.1]]};
  }
}

const verlauf=(ich,sie)=>chat.map(c=>(c.v==='ich'?ich:sie)+c.x.replace(/\s+/g,' ')+(c.s&&c.s!=='ruhig'?` (${STIMMUNGEN[c.s]})`:'')).join('\n');
let claudeKI;
const claude=()=>claudeKI??=window.claude?.use?.('sample').catch(()=>null)??Promise.resolve(null);
let fest=false;
const alsJson=t=>JSON.parse(t.slice(t.indexOf('{'),t.lastIndexOf('}')+1));
/** Fragt die KI nach JSON. Gibt null zurück, wenn keine da ist oder die Antwort nicht passt. */
async function kiJson(system,text,effort){
  try{
    const k=await claude();
    if(k)return await k.json(system+'\n\n'+text,{cache:false});
    if(S.ki)return alsJson(await ki(system,text,effort));
  }catch(e){console.warn('KI:',e.code||e.message)}
  return null;
}
// Ihre Antwort samt Stimmung. Wie viel Geduld sie verliert, begrenzt die Seite, damit ein Ausreißer nicht alles beendet.
async function antwort(q){
  const text=`Bisheriges Gespräch:\n${verlauf('INTERVIEW: ','BRANDNER: ')}\n\nDeine Geduld: ${geduld} von 10.\nNeue Frage:\n${q}`;
  const a=await kiJson(rollentext,text,'low');
  if(typeof a?.antwort==='string'&&a.antwort.trim()){
    const s=Object.hasOwn(STIMMUNGEN,a.stimmung)?a.stimmung:wirkung(q,chat).stimmung,g=Number.isFinite(+a.geduld)?Math.round(+a.geduld):geduld;
    // Die verbesserte Mitschrift gilt nur, wenn sie noch dieselbe Frage ist.
    const f=typeof a.frage==='string'&&Math.abs(a.frage.length-q.length)<=Math.max(12,q.length*.35)?a.frage.trim():'';
    return{frage:f||q,text:a.antwort.trim().slice(0,900),stimmung:s,geduld:Math.max(geduld-4,Math.min(geduld+1,g,10))};
  }
  fest=true;const f=festeAntwort(q,chat);
  return{frage:q,text:f.text,stimmung:f.stimmung,geduld:Math.min(10,geduld-f.minus)};
}
const werte=()=>kiJson(auswertungstext,'Gespräch:\n'+verlauf('FRAGE: ','ANTWORT: '),'medium');

// Ihre Antwort. Jeder neue Schritt erhöht nr, damit alte Schritte nichts mehr ändern.
async function reden(t,s='ruhig'){
  const mein=++nr;zeigeStimmung(kopf,s,true);zustand('spricht');zeige('ich','');
  const womit=await stimme.sprich(t,x=>{if(mein===nr)zeige('sie',x)},s);
  if(mein!==nr)return;
  return danach(womit);
}
function danach(womit){
  if(B.phase==='schluss')return zustand('schluss');
  if(geduld<=0){B.phase='schluss';if(chat.at(-1).x!==ABBRUCH&&!/wiedersehen/i.test(chat.at(-1).x)){chat.push({v:'sie',x:ABBRUCH,ende:true});return reden(ABBRUCH,'wuetend')}return zustand('schluss')}
  if(fragen()>=MAX){B.phase='schluss';chat.push({v:'sie',x:SCHLUSS,ende:true});return reden(SCHLUSS)}
  if(ohr.auto)return hoere();
  zustand('bereit',womit==='stumm'?'Hier gibt es keine deutsche Stimme. Du liest ihre Antworten mit.':'');
}
const FEHLER={verboten:'Das Mikrofon ist gesperrt. Erlaub es im Browser neben der Adresse und tipp nochmal.',netz:'Die Spracherkennung ist nicht erreichbar. Prüf dein Internet und tipp nochmal.',fehler:'Das Mikrofon hat nicht funktioniert. Tipp nochmal.'};
const pegel=x=>$('mikro').style.setProperty('--pegel',x.toFixed(2));
function hoere(){
  const mein=++nr;stimme.stopp();gehoert='';offen=false;pegel(0);zeige('ich','');zustand('hoert');blick(kopf,0,0,900);
  const warte=ms=>{clearTimeout(stilleUhr);stilleUhr=setTimeout(()=>mein===nr&&fertig(),ms)};
  warte(LEER);
  ohr.start({
    offen(){if(mein===nr&&!offen){offen=true;zustand('hoert')}},
    pegel(x){if(mein===nr)pegel(x)},
    text(t,satzEnde){if(mein!==nr||!t)return;offen=true;warte(satzEnde&&/\?$/.test(t)?STILLE_FRAGE:STILLE);if(t===gehoert)return;gehoert=t;zeige('sie','');zeige('ich',t);zustand('hoert')},
    aus(grund){if(mein!==nr||schliesst)return;clearTimeout(stilleUhr);gehoert&&!grund?frage():(nr++,zustand('bereit',FEHLER[grund]))}});
}
let schliesst=false;
async function fertig(){
  if(schliesst)return;
  const mein=nr;clearTimeout(stilleUhr);schliesst=true;$('mikro').disabled=true;
  await ohr.stopp();schliesst=false;
  if(mein!==nr)return;
  gehoert?frage():(nr++,zustand('bereit','Ich habe nichts gehört. Tipp auf das Mikrofon, wenn du so weit bist.'));
}
async function frage(){
  const mein=++nr,q=alsFrage(gehoert).slice(0,600);gehoert='';zeige('sie','');zeige('ich',q);zustand('denkt');
  // Auf einen Angriff reagiert ihr Gesicht sofort, die Worte kommen danach.
  const w=wirkung(q,chat);if(w.minus>1)zeigeStimmung(kopf,w.stimmung,true);else blick(kopf,.03,.07,600);
  const a=await antwort(q);if(mein!==nr)return;
  geduld=a.geduld;chat.push({v:'ich',x:a.frage},{v:'sie',x:a.text,s:a.stimmung});await reden(a.text,a.stimmung);
}
$('mikro').onclick=()=>{const z=B.zustand;if(z==='hoert')fertig();else if(z==='schluss')auswerten();else if(z==='spricht'&&B.phase==='schluss'){nr++;stimme.stopp();zustand('schluss')}else if(z==='spricht'&&(geduld<=0||fragen()>=MAX)){nr++;stimme.stopp();danach()}else if(z==='bereit'||z==='spricht')hoere()};
$('weg').onclick=async()=>{nr++;clearTimeout(stilleUhr);await ohr.stopp();hoere()};
$('ende').onclick=()=>{nr++;clearTimeout(stilleUhr);schluss();stimme.stopp();fragen()?auswerten():neu()};
addEventListener('keydown',e=>{if(e.code==='Space'&&!e.repeat&&B.phase!=='vor'&&!$('gespraech').hidden&&!/TEXTAREA|BUTTON/.test(document.activeElement.tagName)){e.preventDefault();$('mikro').click()}
  if(e.key==='Escape')block(false)});
const schluss=async()=>{await ohr.stopp();ohr.zu?.()};
function block(auf){document.body.classList.toggle('blockoffen',auf);$('blockauf').setAttribute('aria-expanded',auf);if(auf)$('blockzu').focus()}
$('blockauf').onclick=()=>block(true);$('blockzu').onclick=()=>{block(false);$('blockauf').focus()};

$('los').onclick=async()=>{
  $('los').disabled=true;kopf.audioCtx.resume?.();
  // Außerhalb von Claude fragt der Browser schon hier nach dem Mikrofon und nicht mitten im Gespräch.
  if(!window.claude?.use){
    try{ohr.auf?await ohr.auf():(await navigator.mediaDevices.getUserMedia({audio:true})).getTracks().forEach(t=>t.stop())}
    catch(e){$('los').disabled=false;$('vorlage').textContent=e.name==='NotFoundError'?'Es ist kein Mikrofon angeschlossen.':FEHLER.verboten;return}
  }
  $('los').disabled=false;$('vorbereitung').hidden=true;$('gespraech').inert=false;scrollTo(0,0);B.phase='an';fest=false;geduld=GEDULD;fragenliste();
  beginn=Date.now();takt=setInterval(()=>{const s=Math.floor((Date.now()-beginn)/1000);$('uhr').textContent=String(Math.floor(s/60)).padStart(2,'0')+':'+String(s%60).padStart(2,'0')},500);
  chat=[{v:'sie',x:R.start}];await reden(R.start);
};
function neu(){
  nr++;clearInterval(takt);chat=[];gehoert='';B.phase='vor';$('uhr').textContent='00:00';$('auswertung').hidden=true;$('gespraech').hidden=false;$('gespraech').inert=true;$('vorbereitung').hidden=false;$('lage').textContent='';$('vorlage').textContent='';zeige('sie','');zeige('ich','');zeigeStimmung(kopf,'ruhig');kopf.start();scrollTo(0,0);$('vorbereitung').focus();
}

const el=(t,x,p,k)=>{const n=document.createElement(t);if(x)n.textContent=x;if(k)n.className=k;p.append(n);return n};
async function kopiere(b,t){const alt=b.dataset.text??=b.textContent;try{await navigator.clipboard.writeText(t);b.textContent='Kopiert'}catch{b.textContent='Kopieren ging nicht'}setTimeout(()=>b.textContent=alt,2500)}
const ART={offen:'Offene Frage',genau:'Genaue Frage',geschlossen:'Ja-Nein-Frage',doppelt:'Zwei Fragen auf einmal',suggestiv:'Suggestivfrage',aussage:'Aussage statt Frage'};
async function auswerten(){
  const mein=++nr;clearInterval(takt);block(false);schluss();kopf.stop();
  const box=$('auswertung');box.replaceChildren();$('gespraech').hidden=true;box.hidden=false;scrollTo(0,0);
  const k=el('header','',box,'kopf');el('h1','Deine Auswertung',k);const f=el('p','Dein Gespräch wird gerade gelesen.',k);f.setAttribute('role','status');box.focus();
  const w=await werte();if(mein!==nr)return;
  if(w?.fazit&&Array.isArray(w.kriterien)){
    f.textContent=String(w.fazit);
    const t=el('section','',box,'teil');el('h2','So hast du gefragt',t);const u=el('ul','',t,'noten');
    for(const x of w.kriterien){const n=Math.max(1,Math.min(5,Math.round(+x.punkte)||1)),li=el('li','',u);el('b',String(x.name),li);const b=el('div','',li,'balken');b.setAttribute('role','img');b.setAttribute('aria-label',n+' von 5');for(let i=0;i<5;i++)el('i','',b,i<n?'an':'');el('span',String(x.warum||''),li)}
    if(w.schwach?.besser&&w.schwach.frage){const s=el('section','',box,'teil');el('h2','Eine Frage, die stärker geht',s);const g=el('div','',s,'besser');
      const a=el('div','',g,'alt');el('span','Du hast gefragt',a);el('q',String(w.schwach.frage),a);const b=el('div','',g);el('span','Stärker wäre',b);el('q',String(w.schwach.besser),b);if(w.schwach.warum)el('p',String(w.schwach.warum),s)}
  }else f.textContent=`Du hast ${fragen()===1?'eine Frage':fragen()+' Fragen'} gestellt. Die KI ist gerade nicht verfügbar, darum siehst du nur die Mitschrift und welche Art von Fragen es waren.`;
  if(fest&&w)el('p','Einige Antworten kamen aus festen Texten, weil die KI nicht erreichbar war.',k);
  const g=el('section','',box,'teil');el('h2','Was sie zurückgehalten hat',g);el('p',R.geheim,g).style.maxWidth='44em';
  const m=el('section','',box,'teil');el('h2','Mitschrift',m);const l=el('ol','',m);l.id='liste';
  for(let i=1;i<chat.length;i+=2)if(chat[i].v==='ich'){
    const li=el('li','',l),x=chat[i+1];el('small',ART[frageart(chat[i].x)],li);el('p',chat[i].x,li,'f');
    const p=el('p','',li,'a');if(x.s&&x.s!=='ruhig')el('b',STIMMUNGEN[x.s],p,'st '+x.s);p.append(x.x);li.append(p);
  }
  if(geduld<=0)el('p','Danach hat sie das Gespräch abgebrochen.',m,'abbruch');
  const r=el('div','',m,'reihe'),kopie=el('button','Mitschrift kopieren',r,'leise');
  kopie.onclick=()=>kopiere(kopie,'Interview mit Helga Brandner (Übung, erfundener Fall)\n\n'+chat.map(c=>(c.v==='ich'?'Frage: ':'Brandner: ')+c.x).join('\n'));
  artikel({box,el,chat,kopiere,kiJson,mitKI:!!w});
  el('button','Neues Interview',k).onclick=neu;
}

// Schlüssel eintragen. In der Testseite von Claude braucht es keine.
async function technik(){
  if(window.claude?.use)return;
  $('technik').hidden=false;
  const[a,k]=await Promise.all([mitAzure(),S.ki?kiGeht():'']);
  $('womit').textContent=[azureFehler||(a?'Stimme: Azure, österreichisch.':'Stimme: Ersatz aus deinem Browser.'),k||(S.ki?'Antworten: KI.':'Antworten: feste Texte.')].join(' ');
}
$('technik').onclick=()=>{const f=$('form');f.azure.value=S.azure;f.region.value=S.region;f.ki.value=S.ki;f.merken.checked=gemerkt();$('fenster').showModal()};
$('form').onsubmit=e=>{
  if(e.submitter?.value!=='ok')return;
  const f=$('form');speichere({azure:f.azure.value.trim(),region:f.region.value.trim().toLowerCase(),ki:f.ki.value.trim()},f.merken.checked);location.reload();
};
$('loeschen').onclick=()=>{speichere({},false);location.reload()};
technik();

// Vorbereitung und Block
$('ziel').textContent=R.ziel;$('vorziel').textContent=R.ziel;$('vortitel').textContent=VORBEREITUNG.titel;$('vorperson').textContent=VORBEREITUNG.person;
for(const x of R.akte){el('li',x,$('akte'));el('li',x,$('vorakte'))}
for(const[i,n]of[['auftrag','auftrag'],['zeit','zeit']])for(const[a,b]of VORBEREITUNG[i]){el('dt',a,$(n));el('dd',b,$(n))}
for(const[w,t]of VORBEREITUNG.stimmen){const f=el('figure','',$('stimmen'));el('blockquote','„'+t+'“',f);el('figcaption',w,f)}
for(const t of VORBEREITUNG.tipps)el('li',t,$('tipps'));
const meineFragen=()=>[...$('meine').querySelectorAll('input')].map(i=>i.value.trim()).filter(Boolean);
function feld(){
  const li=el('li','',$('meine')),i=el('input','',li),s=el('span','',li,'klein');i.maxLength=200;i.setAttribute('aria-label','Deine Frage '+$('meine').children.length);
  i.oninput=()=>{const t=i.value.trim();s.textContent=t.length>7?({offen:'Offene Frage',genau:'Genaue Frage',geschlossen:'Ja-Nein-Frage',doppelt:'Das sind zwei Fragen',suggestiv:'Suggestivfrage, das mag sie nicht',aussage:''})[frageart(alsFrage(t))]:'';
    if(t&&li===$('meine').lastElementChild&&$('meine').children.length<8)feld()};
  return i;
}
for(let i=0;i<3;i++)feld();
function fragenliste(){
  const f=meineFragen();$('fragen').replaceChildren();$('fragenteil').hidden=!f.length;
  for(const t of f){const b=el('button',t,el('li','',$('fragen')));b.type='button';b.setAttribute('aria-pressed',false);b.onclick=()=>b.setAttribute('aria-pressed',b.getAttribute('aria-pressed')!=='true')}
}
$('vorbereitung').onsubmit=e=>e.preventDefault();
claude();
Promise.all([figur(),baueOhr().then(o=>ohr=o)]).then(()=>{
  $('los').textContent='Interview beginnen';
  if(ohr)$('los').disabled=false;else $('vorlage').textContent='Dieser Browser kann nicht zuhören. Öffne die Seite am Computer in Chrome oder Edge.';
}).catch(e=>{console.error(e);$('los').textContent='Figur nicht geladen';$('vorlage').textContent='Dein Browser braucht 3D-Grafik (WebGL). Lade die Seite neu oder nimm einen anderen Browser.'});

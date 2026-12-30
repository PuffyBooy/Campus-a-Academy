// Freiwillig nach dem Interview: aus der Mitschrift einen eigenen Artikel schreiben. Die Seite prüft und fragt nach, schreibt aber nichts vor.
import{R,VORBEREITUNG,artikeltext}from'./rolle.js';
const NAME='interview-artikel',norm=t=>t.toLowerCase().replace(/[^\p{L}\p{N}]+/gu,' ').trim();
const zahlen=t=>(t.match(/\d+(?:[.,]\d+)*/g)||[]).map(z=>z.replace(/[.,]$/,''));
/** Prüft Zitate und Zahlen gegen Mitschrift und Mappe. */
export function pruefe({titel,vorspann,text},chat){
  const alles=[titel,vorspann,text].join('\n'),h=[],sie=norm(chat.filter(c=>c.v==='sie').map(c=>c.x).join(' ')),mappe=[...R.akte,...VORBEREITUNG.zeit.flat(),...VORBEREITUNG.stimmen.flat(),...VORBEREITUNG.auftrag.flat()].join(' ');
  const zitate=[...alles.matchAll(/[„“"«»]([^„“”"«»]{4,})[“”"«»]/g)].map(m=>m[1]),gut=zitate.filter(z=>sie.includes(norm(z)));
  for(const z of zitate)if(!sie.includes(norm(z))&&!norm(mappe).includes(norm(z)))h.push(`Dieses Zitat steht so nicht in der Mitschrift: „${z}“`);
  if(gut.length<2)h.push(gut.length?'Der Auftrag verlangt zwei Zitate der Bürgermeisterin. Bisher ist es eines.':'Es fehlen noch Zitate der Bürgermeisterin.');
  const da=new Set(zahlen(mappe+' '+chat.filter(c=>c.v==='sie').map(c=>c.x).join(' ')));
  for(const z of new Set(zahlen(alles)))if(!da.has(z))h.push(`Woher kommt die Zahl ${z}? Sie steht weder in der Mappe noch in der Mitschrift.`);
  if(!/brandner/i.test(alles))h.push('Der Name der Bürgermeisterin fehlt.');
  if(!/jugendlich/i.test(alles))h.push('Die Jugendlichen kommen noch nicht vor.');
  if(titel.length>80)h.push('Der Titel ist lang. Unter 80 Zeichen liest er sich leichter.');
  return h;
}
export function artikel({box,el,chat,kopiere,kiJson,mitKI}){
  const s=el('section','',box,'teil');s.id='artikel';el('h2','Einen Artikel daraus machen',s);
  el('p','Das ist freiwillig. Du schreibst selbst, die Seite prüft Zitate und Zahlen.',s);
  const auf=el('button','Artikel schreiben',s);
  auf.onclick=()=>{
    auf.remove();
    let alt={};try{alt=JSON.parse(localStorage.getItem(NAME))||{}}catch{}
    const g=el('div','',s,'schreiben'),l=el('div','',g),r=el('aside','',g);
    const feld=(id,name,art,hilfe)=>{const b=el('label',name,l);b.htmlFor='a-'+id;const f=el(art,'',l);f.id='a-'+id;f.value=alt[id]||'';f.placeholder=hilfe;f.oninput=merke;return f};
    const f={titel:feld('titel','Titel','input','Was ist die Nachricht?'),vorspann:feld('vorspann','Vorspann','textarea','Zwei Sätze: Was passiert, wen trifft es?'),text:feld('text','Text','textarea','Fang mit dem Wichtigsten an.')};
    const inhalt=()=>({titel:f.titel.value,vorspann:f.vorspann.value,text:f.text.value});
    const zahl=el('p','',l,'klein');
    function merke(){const n=f.titel.value.length+f.vorspann.value.length+f.text.value.length;zahl.textContent=`${n.toLocaleString('de-AT')} von etwa 2.500 Zeichen. Der Entwurf bleibt in diesem Browser.`;try{localStorage.setItem(NAME,JSON.stringify(inhalt()))}catch{}}
    merke();
    el('h3','Ihre Sätze',r);el('p','Tipp auf einen Satz, dann steht er als Zitat in deinem Text.',r,'klein');
    const da=new Set();
    for(const c of chat)if(c.v==='sie'&&c.x!==R.start&&!c.ende)for(const z of c.x.split(/(?<=[.!?])(?<!\d\.)\s+/))if(z.length>15&&!da.has(z)){da.add(z);
      el('button',z,r,'zitat').onclick=()=>{const t=f.text,i=t.selectionEnd,q=`„${z}“`,vor=t.value.slice(0,i);t.value=vor+(vor&&!/\s$/.test(vor)?' ':'')+q+' '+t.value.slice(i);t.focus();t.selectionStart=t.selectionEnd=i+q.length+(vor&&!/\s$/.test(vor)?2:1);merke()}}
    const k=el('div','',l,'reihe'),p=el('button','Artikel prüfen',k),ko=el('button','Artikel kopieren',k,'leise');
    const e=el('div','',l,'hinweise');e.setAttribute('role','status');
    ko.onclick=()=>kopiere(ko,Object.values(inhalt()).filter(Boolean).join('\n\n'));
    p.onclick=async()=>{
      const a=inhalt();e.replaceChildren();
      if(a.text.trim().length<80)return void el('p','Schreib zuerst ein paar Sätze, dann gibt es etwas zu prüfen.',e);
      const h=pruefe(a,chat);if(h.length){el('h3','Das fällt auf',e);const u=el('ul','',e);h.forEach(x=>el('li',x,u))}else el('p','Zitate und Zahlen passen zur Mitschrift.',e);
      if(!mitKI)return;
      p.disabled=true;const w=el('p','Dein Entwurf wird gelesen.',e);
      const x=await kiJson(artikeltext,`Mitschrift:\n${chat.map(c=>(c.v==='ich'?'FRAGE: ':'BRANDNER: ')+c.x).join('\n')}\n\nEntwurf:\nTitel: ${a.titel}\nVorspann: ${a.vorspann}\nText: ${a.text}`,'medium');
      p.disabled=false;w.remove();if(!x?.gut)return void el('p','Die KI ist gerade nicht erreichbar.',e);
      el('h3','Rückmeldung',e);el('p',String(x.gut),e);const u=el('ul','',e);
      for(const y of Array.isArray(x.punkte)?x.punkte.slice(0,4):[]){const li=el('li','',u);if(y.stelle)el('q',String(y.stelle),li);el('span',String(y.rat||''),li)}
    };
    f.titel.focus();
  };
}

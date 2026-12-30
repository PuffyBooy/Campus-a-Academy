import{zugang,sdk,mitAzure}from'./azure.js';
// Stimme und Lippen. Reihenfolge: Azure (nur mit Schlüssel), Claude, Browser, nur Untertitel.
const PAUSE=60,JE_ZEICHEN=66;
// Trennt nach Satzende, aber nicht nach Datum oder Ordnungszahl wie in „9. Dezember“.
export const saetze=t=>t.split(/(?<=[.!?…]["“]?)(?<!\d\.)\s+/).map(s=>s.trim()).filter(Boolean)
  .reduce((a,s)=>{if(a.length&&a.at(-1).length<12)a[a.length-1]+=' '+s;else a.push(s);return a},[]);
// Geschätzte Dauer für Stimmen, die keine Zeitmarken liefern. tempo gleicht an die echte Stimme an.
let tempo=1;
const lang=w=>70+w.replace(/\d/g,'xxxxx').length*JE_ZEICHEN;
export const dauer=s=>s.split(/\s+/).reduce((t,w)=>t+lang(w)+(/[,;:]$/.test(w)?180:PAUSE),0)*tempo;
const lerne=(satz,ms)=>{if(satz.length>25){const x=ms/(dauer(satz)/tempo);if(x>.5&&x<2)tempo+=(x-tempo)*.5}};
// Die 22 Mundformen von Azure auf die 15 Formen der Figur.
export const AZURE=['sil','E','aa','O','E','RR','I','U','O','aa','O','aa','kk','RR','nn','SS','CH','TH','FF','DD','kk','PP'];
// Vokale öffnen den Mund weit, Laute im Mundinneren kaum. PP und FF müssen sichtbar schließen.
const STARK={aa:.72,E:.55,I:.5,O:.58,U:.6,PP:.95,FF:.8,CH:.6,SS:.45,TH:.45,DD:.4,nn:.35,RR:.35,kk:.32};
/** Macht aus Mundformen mit Startzeit weiche Bewegungen, die ineinander übergehen. ev: [{v,t}], Zeiten in ms. */
export function lippen(ev,ende,versatz=0){
  const l=[];
  for(const e of ev){const a=l.at(-1);if(a?.v===e.v)continue;if(a)a.bis=e.t;l.push({v:e.v,t:e.t,bis:ende})}
  return l.filter(x=>x.v&&x.v!=='sil').map(({v,t,bis})=>{
    const d=Math.min(320,Math.max(30,bis-t)),s=STARK[v]*(d<55&&v!=='PP'&&v!=='FF'?.75:1),fest=v==='PP'||v==='FF';
    // Der Mund ist kurz vor dem Laut in Stellung.
    return{template:{name:'viseme'},ts:[t-(fest?70:60),t+Math.min(20,d*.3),t+d*(fest?.6:.7),t+d+(fest?45:75)].map(x=>x+versatz),vs:{['viseme_'+v]:[null,s,s*.9,0]}};
  });
}
// So klingt sie je nach Stimmung.
const TON={ruhig:{rate:1,pitch:1},freundlich:{rate:1.02,pitch:1.04},genervt:{rate:.95,pitch:.94,laut:4},getroffen:{rate:.88,pitch:.95,laut:-8},empoert:{rate:1.1,pitch:1.09,laut:18},wuetend:{rate:1.07,pitch:.98,laut:32}};
const pz=x=>(x>=0?'+':'')+Math.round(x)+'%';
export const ssml=(t,stimme,a)=>`<speak version="1.0" xmlns="http://www.w3.org/2001/10/synthesis" xml:lang="de-AT"><voice name="${stimme}"><prosody rate="${pz(a.rate*100-100)}" pitch="${pz(a.pitch*100-100)}" volume="${pz(a.laut||0)}">${t.replace(/[<&>]/g,c=>`&#${c.charCodeAt(0)};`)}</prosody></voice></speak>`;
export async function baue(kopf){
  let halt=()=>{};
  const spiele=(anim,audio)=>{kopf.speechQueue.push({anim,audio});kopf.startSpeaking()};
  // Kopfhörer mit Funk geben den Ton später aus. Die Lippen warten darauf.
  const versatz=()=>Math.min(400,(kopf.audioCtx.outputLatency||0)*1000);
  function stumm(s){
    const ev=[],ctx=kopf.audioCtx;let t=0;
    for(const w of s.split(/\s+/)){
      const d=lang(w)*tempo,x=kopf.lipsyncWordsToVisemes(kopf.lipsyncPreProcessText(w,'de'),'de'),n=x?.visemes.length;
      if(n){const g=x.times[n-1]+x.durations[n-1]||1;x.visemes.forEach((v,i)=>ev.push({v,t:t+x.times[i]/g*d}))}
      t+=d;if(/[.,;:!?]$/.test(w)){ev.push({v:'sil',t})}t+=(/[,;:]$/.test(w)?180:PAUSE)*tempo;
    }
    kopf.stopSpeaking();spiele(lippen(ev,t),ctx.createBuffer(1,Math.ceil((t+200)*ctx.sampleRate/1000),ctx.sampleRate));return t;
  }
  const warte=ms=>new Promise(r=>{const i=setTimeout(r,ms);halt=()=>{clearTimeout(i);r()}});
  async function azure(satz,start,art){
    const z=await zugang(),S=await sdk(),c=S.SpeechConfig.fromAuthorizationToken(z.token,z.region);
    c.speechSynthesisVoiceName=z.stimme;c.speechSynthesisOutputFormat=S.SpeechSynthesisOutputFormat.Riff24Khz16BitMonoPcm;
    const syn=new S.SpeechSynthesizer(c,null),ev=[];
    syn.visemeReceived=(_,e)=>ev.push({v:AZURE[e.visemeId],t:e.audioOffset/1e4});
    const roh=await new Promise((ok,nein)=>syn.speakSsmlAsync(ssml(satz,z.stimme,art),r=>{syn.close();r.audioData?.byteLength?ok(r.audioData):nein(Error(r.errorDetails||'kein Ton'))},e=>{syn.close();nein(Error(e))}));
    const audio=await kopf.audioCtx.decodeAudioData(roh),ms=audio.duration*1000;
    return()=>{start(satz);spiele(lippen(ev,ms,versatz()),audio);return warte(ms+120)};
  }
  let claude=null;
  const claudeDa=window.claude?.use?.('tts').then(t=>claude=t).catch(()=>{});
  const browser=()=>{const s=window.speechSynthesis;if(!s)return null;const v=s.getVoices().filter(v=>/^de/i.test(v.lang));return v.find(v=>/AT$/i.test(v.lang))||v.find(v=>/premium|enhanced|natural|siri|google|anna/i.test(v.name))||v[0]||null};
  const azureDa=mitAzure();
  let nr=0;
  async function sprich(text,start,stimmung){
    const mein=++nr,teile=saetze(text),art=TON[stimmung]||TON.ruhig;
    if(await azureDa){
      try{let next=azure(teile[0],start,art);
        for(let i=0;i<teile.length;i++){const los=await next;if(mein!==nr)return'azure';if(i+1<teile.length){next=azure(teile[i+1],start,art);next.catch(()=>{})}await los();if(mein!==nr)return'azure'}
        return'azure'}catch(e){console.warn('Azure:',e.message)}
    }
    await Promise.race([claudeDa,warte(1500)]);if(mein!==nr)return;
    let aus=false;
    if(claude){
      let von=0,vor=null;const weg=claude.onLine(({id})=>{if(mein===nr){const j=performance.now();if(vor!==null)lerne(teile[vor],j-von);von=j;vor=+id;start(teile[+id]);stumm(teile[+id])}});
      halt=()=>claude.stop().catch(()=>{});
      try{await claude.speak(teile.map((text,i)=>({text,id:String(i),voice:'airy',language:'de',rate:Math.max(.7,art.rate)})));return'claude'}
      catch(e){if(mein!==nr||e.code==='stopped')return'claude';aus=e.code==='not_granted';if(aus)claude=null}
      finally{weg();if(mein===nr)kopf.stopSpeaking()}
    }
    const v=!aus&&browser();
    for(const s of teile){
      if(mein!==nr)return;
      if(v)await new Promise(ok=>{const u=new SpeechSynthesisUtterance(s);u.voice=v;u.lang=v.lang;u.rate=art.rate;u.pitch=art.pitch;let ging=0;
        const geht=()=>{if(!ging&&mein===nr){ging=performance.now();start(s);stumm(s)}},fertig=()=>{clearTimeout(n);ok()};
        const n=setTimeout(fertig,dauer(s)*2.5+4000);
        u.onstart=geht;u.onend=()=>{if(ging&&mein===nr)lerne(s,performance.now()-ging);fertig()};u.onerror=fertig;halt=()=>{speechSynthesis.cancel();fertig()};speechSynthesis.speak(u)});
      else{start(s);await warte(stumm(s)+250)}
      if(mein===nr)kopf.stopSpeaking();
    }
    return v?'browser':'stumm';
  }
  return{sprich,stopp(){nr++;halt();kopf.stopSpeaking()}};
}

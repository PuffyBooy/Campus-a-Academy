import{zugang,sdk,mitAzure}from'./azure.js';
// Stimme und Lippen. Reihenfolge: Azure (nur mit Schlüssel), Claude, Browser, nur Untertitel.
const PAUSE=60,JE_ZEICHEN=66;
// Trennt nach Satzende, aber nicht nach Datum oder Ordnungszahl wie in „9. Dezember“.
export const saetze=t=>t.split(/(?<=[.!?…]["“]?)(?<!\d\.)\s+/).map(s=>s.trim()).filter(Boolean)
  .reduce((a,s)=>{if(a.length&&a.at(-1).length<12)a[a.length-1]+=' '+s;else a.push(s);return a},[]);
// Geschätzte Wortzeiten für Stimmen, die keine Zeitmarken liefern.
export function zeiten(satz){
  const words=satz.split(/\s+/),wtimes=[],wdurations=[];let t=0;
  for(const w of words){const n=w.replace(/\d/g,'xxxxx').length,d=70+n*JE_ZEICHEN;wtimes.push(t);wdurations.push(d);t+=d+(/[,;:]$/.test(w)?180:PAUSE)}
  return{words,wtimes,wdurations,dauer:t};
}
// Die 22 Mundformen von Azure auf die 15 Formen der Figur.
export const AZURE=['sil','aa','aa','O','E','RR','I','U','O','O','O','I','kk','RR','nn','SS','CH','TH','FF','DD','kk','PP'];
export function mundformen(ev,dauer){
  const visemes=[],vtimes=[],vdurations=[];
  ev.forEach((e,i)=>{const v=AZURE[e.id];if(!v||v==='sil')return;visemes.push(v);vtimes.push(e.t);vdurations.push(Math.max(40,Math.min(200,(ev[i+1]?.t??dauer)-e.t)))});
  return{visemes,vtimes,vdurations};
}
export async function baue(kopf){
  let halt=()=>{};
  const stumm=s=>{const z=zeiten(s),ctx=kopf.audioCtx;kopf.stopSpeaking();
    kopf.speakAudio({audio:ctx.createBuffer(1,Math.ceil((z.dauer+200)*ctx.sampleRate/1000),ctx.sampleRate),...z},{lipsyncLang:'de'});return z.dauer};
  const warte=ms=>new Promise(r=>{const i=setTimeout(r,ms);halt=()=>{clearTimeout(i);r()}});
  async function azure(satz,start){
    const z=await zugang(),S=await sdk(),c=S.SpeechConfig.fromAuthorizationToken(z.token,z.region);
    c.speechSynthesisVoiceName=z.stimme;c.speechSynthesisOutputFormat=S.SpeechSynthesisOutputFormat.Audio24Khz96KBitRateMonoMp3;
    const syn=new S.SpeechSynthesizer(c,null),ev=[];
    syn.visemeReceived=(_,e)=>ev.push({id:e.visemeId,t:e.audioOffset/1e4});
    const roh=await new Promise((ok,nein)=>syn.speakTextAsync(satz,r=>{syn.close();r.audioData?.byteLength?ok(r.audioData):nein(Error(r.errorDetails||'kein Ton'))},e=>{syn.close();nein(Error(e))}));
    const audio=await kopf.audioCtx.decodeAudioData(roh),ms=audio.duration*1000;
    return()=>{start(satz);kopf.speakAudio({audio,words:[satz],wtimes:[0],wdurations:[ms],...mundformen(ev,ms)},{lipsyncLang:'de'});return warte(ms+120)};
  }
  let claude=null;
  const claudeDa=window.claude?.use?.('tts').then(t=>claude=t).catch(()=>{});
  const browser=()=>{const s=window.speechSynthesis;if(!s)return null;const v=s.getVoices().filter(v=>/^de/i.test(v.lang));return v.find(v=>/AT$/i.test(v.lang))||v.find(v=>/premium|enhanced|natural|siri|google|anna/i.test(v.name))||v[0]||null};
  const azureDa=mitAzure();
  let nr=0;
  async function sprich(text,start){
    const mein=++nr,teile=saetze(text);
    if(await azureDa){
      try{let next=azure(teile[0],start);
        for(let i=0;i<teile.length;i++){const los=await next;if(mein!==nr)return'azure';if(i+1<teile.length){next=azure(teile[i+1],start);next.catch(()=>{})}await los();if(mein!==nr)return'azure'}
        return'azure'}catch(e){console.warn('Azure:',e.message)}
    }
    await Promise.race([claudeDa,warte(1500)]);if(mein!==nr)return;
    let aus=false;
    if(claude){
      const weg=claude.onLine(({id})=>{if(mein===nr){start(teile[+id]);stumm(teile[+id])}});
      halt=()=>claude.stop().catch(()=>{});
      try{await claude.speak(teile.map((text,i)=>({text,id:String(i),voice:'airy',language:'de'})));return'claude'}
      catch(e){if(mein!==nr||e.code==='stopped')return'claude';aus=e.code==='not_granted';if(aus)claude=null}
      finally{weg();if(mein===nr)kopf.stopSpeaking()}
    }
    const v=!aus&&browser();
    for(const s of teile){
      if(mein!==nr)return;
      if(v)await new Promise(ok=>{const u=new SpeechSynthesisUtterance(s);u.voice=v;u.lang=v.lang;let ging=false;
        const geht=()=>{if(!ging&&mein===nr){ging=true;start(s);stumm(s)}},fertig=()=>{clearTimeout(n);ok()};
        const n=setTimeout(fertig,zeiten(s).dauer*2.5+4000);
        u.onstart=geht;u.onend=fertig;u.onerror=fertig;halt=()=>{speechSynthesis.cancel();fertig()};speechSynthesis.speak(u)});
      else{start(s);await warte(stumm(s)+250)}
      if(mein===nr)kopf.stopSpeaking();
    }
    return v?'browser':'stumm';
  }
  return{sprich,stopp(){nr++;halt();kopf.stopSpeaking()}};
}

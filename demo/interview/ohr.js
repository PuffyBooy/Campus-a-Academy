// Mikrofon und Spracherkennung. Reihenfolge: Claude (nur in der Testseite), Azure, Browser.
// Jedes Ohr hat start({text,aus}) und stopp(). text bekommt immer den ganzen bisherigen Satz, aus einen Grund oder nichts.
// auto: Das Mikrofon darf nach der Antwort von selbst aufgehen.
import{zugang,sdk,mitAzure}from'./azure.js';
const WOERTER=['Oberwaldbach','Brandner','Jugendzentrum','Gemeinderat','Gemeinderatssitzung','Musikverein','Parkplätze','Bürgermeisterin'];
const plus=(a,b)=>(a+' '+b).trim();

function claude(d){
  let cb=null,fest='';
  d.onPartial(({text})=>cb?.text(plus(fest,text)));
  d.onFinal(({text})=>{fest=plus(fest,text);cb?.text(fest)});
  d.onState(({state})=>{if(state==='idle'){const c=cb;cb=null;c?.aus()}});
  return{name:'claude',auto:false,
    start(c){cb=c;fest='';d.start().catch(e=>{if(cb===c)cb=null;c.aus(e.code==='not_granted'?'verboten':'fehler')})},
    stopp:()=>d.stop().catch(()=>{})};
}
function azure(){
  let rec=null;
  const weg=r=>new Promise(ok=>{const n=setTimeout(ok,2500),f=()=>{clearTimeout(n);ok()};try{r.stopContinuousRecognitionAsync(f,f)}catch{f()}}).then(()=>{try{r.close()}catch{}});
  return{name:'azure',auto:true,
    async start(c){
      let r;
      try{
        const z=await zugang(),S=await sdk(),k=S.SpeechConfig.fromAuthorizationToken(z.token,z.region);
        k.speechRecognitionLanguage='de-AT';
        r=rec=new S.SpeechRecognizer(k,S.AudioConfig.fromDefaultMicrophoneInput());
        S.PhraseListGrammar.fromRecognizer(r).addPhrases(WOERTER);
        let fest='';
        r.recognizing=(_,e)=>c.text(plus(fest,e.result.text));
        r.recognized=(_,e)=>{if(e.result.text){fest=plus(fest,e.result.text);c.text(fest)}};
        r.canceled=(_,e)=>{if(rec===r){rec=null;weg(r);c.aus(/permission|NotAllowed/i.test(e.errorDetails)?'verboten':'fehler')}};
        await new Promise((ok,nein)=>r.startContinuousRecognitionAsync(ok,nein));
      }catch(e){if(r)weg(r);if(rec===r)rec=null;c.aus(/permission|NotAllowed/i.test(String(e?.message||e))?'verboten':'fehler')}
    },
    async stopp(){const r=rec;rec=null;if(r)await weg(r)}};
}
function browser(){
  const SR=window.SpeechRecognition||window.webkitSpeechRecognition;if(!SR)return null;
  let rec=null,ende=null;
  return{name:'browser',auto:!window.claude?.use,
    start(c){
      const r=rec=new SR();let grund;r.lang='de-AT';r.interimResults=true;
      r.continuous=!/Android/i.test(navigator.userAgent); // Android wiederholt sonst Satzteile.
      r.onresult=e=>c.text([...e.results].map(x=>x[0].transcript.trim()).join(' ').trim());
      r.onerror=e=>{grund=e.error==='no-speech'||e.error==='aborted'?undefined:/not-allowed|service/.test(e.error)?'verboten':e.error==='network'?'netz':'fehler'};
      r.onend=()=>{if(rec===r)rec=null;ende?.();ende=null;c.aus(grund)};
      try{r.start()}catch{rec=null;c.aus('fehler')}
    },
    stopp:()=>new Promise(ok=>{if(!rec)return ok();const n=setTimeout(ok,2000);ende=()=>{clearTimeout(n);ok()};rec.stop()})};
}
export async function baueOhr(){
  if(window.claude?.use){
    const d=await Promise.race([window.claude.use('dictation').catch(()=>null),new Promise(r=>setTimeout(r,8000,null))]);
    return d?claude(d):browser();
  }
  if(!navigator.mediaDevices?.getUserMedia)return null;
  return await mitAzure()?azure():browser();
}

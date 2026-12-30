// Spracherkennung. Reihenfolge: Claude (nur in der Testseite), Azure, Browser.
// Jedes Ohr hat start({text,aus,pegel,offen}) und stopp(). text(satz,fertig) bekommt immer den ganzen bisherigen Satz,
// offen meldet, dass das Mikrofon wirklich zuhört, pegel die Lautstärke von 0 bis 1, aus einen Grund oder nichts.
// auto: Das Mikrofon darf nach der Antwort von selbst aufgehen. auf() und zu() gelten für das ganze Gespräch.
import{zugang,sdk,mitAzure}from'./azure.js';
import{mikro}from'./mikro.js';
const WOERTER=['Oberwaldbach','Helga Brandner','Frau Brandner','Frau Bürgermeisterin','Bürgermeisterin','Jugendzentrum','Gemeinderat','Gemeinderatssitzung','nicht öffentliche Sitzung','Beschluss','beschlossen','Schließung','zusperren','Musikverein','Parkplätze','Budget','62.000 Euro','180.000 Euro','Jugendliche','Lena','Jakob Reiter','Sommerfest','Sportplatz','Kindergarten'];
const plus=(a,b)=>(a+' '+b).trim();
// Häufige Hörfehler bei Namen und Begriffen aus diesem Interview.
const HOERFEHLER=[[/\bober[\s-]*wald?[\s-]*ba(ch|d)\b/gi,'Oberwaldbach'],[/\b(frau|helga) (brandtner|brantner|brander|brandler|brandnerin|brenner|branntner)\b/gi,'$1 Brandner'],[/\bjugend[\s-]+zentrum(s?)\b/gi,'Jugendzentrum$1'],[/\bgemeinde[\s-]+rat(s?)\b/gi,'Gemeinderat$1'],[/\bpark[\s-]+plätze(n?)\b/gi,'Parkplätze$1'],[/\bmusik[\s-]+verein\b/gi,'Musikverein'],[/\bbürger[\s-]+meisterin\b/gi,'Bürgermeisterin']];
export const richtig=t=>HOERFEHLER.reduce((s,[m,w])=>s.replace(m,w),t);
// Von mehreren Vorschlägen gewinnt der erste, außer ein anderer kennt mehr Begriffe aus dem Interview.
const THEMA=/oberwaldbach|brandner|jugendzentrum|gemeinderat|parkpl|musikverein|bürgermeister|beschl|schlie(ß|ss)|euro|jugendlich|sitzung|sommer/gi;
export const beste=v=>v.map(richtig).reduce((a,b)=>(b.match(THEMA)?.length||0)>(a.match(THEMA)?.length||0)?b:a);

function claude(d){
  let cb=null,fest='';
  d.onPartial(({text})=>cb?.text(richtig(plus(fest,text))));
  d.onFinal(({text})=>{fest=plus(fest,text);cb?.text(richtig(fest))});
  d.onState(({state})=>{if(state==='idle'){const c=cb;cb=null;c?.aus()}});
  return{name:'claude',auto:false,
    start(c){cb=c;fest='';d.start().then(()=>c.offen?.()).catch(e=>{if(cb===c)cb=null;c.aus(e.code==='not_granted'?'verboten':'fehler')})},
    stopp:()=>d.stop().catch(()=>{})};
}
const grundVon=e=>/permission|NotAllowed|denied/i.test(e?.name+' '+(e?.message||e))?'verboten':'fehler';
function azure(){
  let jetzt=null;
  const weg=({r,ton})=>new Promise(ok=>{const n=setTimeout(ok,2500),f=()=>{clearTimeout(n);ok()};try{ton.close();r.stopContinuousRecognitionAsync(f,f)}catch{f()}}).then(()=>{try{r.close()}catch{}});
  return{name:'azure',auto:true,auf:mikro.auf,zu:mikro.zu,
    async start(c){
      const lauf=jetzt={r:null,ton:null},gilt=()=>jetzt===lauf;
      let fest='',warte=[],laut=0,text=false,versuche=0;
      const teile=t=>{text=true;laut=0;return richtig(t)};
      async function verbinde(){
        const z=await zugang(),S=await sdk();if(!gilt())return;
        const k=S.SpeechConfig.fromAuthorizationToken(z.token,z.region);
        k.speechRecognitionLanguage='de-AT';
        // Wer kurz nachdenkt, soll nicht mitten im Satz abgeschnitten werden.
        k.setProperty(S.PropertyId.Speech_SegmentationSilenceTimeoutMs,'1100');
        const ton=S.AudioInputStream.createPushStream(S.AudioStreamFormat.getWaveFormatPCM(16000,16,1)),r=new S.SpeechRecognizer(k,S.AudioConfig.fromStreamInput(ton));
        S.PhraseListGrammar.fromRecognizer(r).addPhrases(WOERTER);
        r.recognizing=(_,e)=>{if(lauf.r===r)c.text(teile(plus(fest,e.result.text)))};
        r.recognized=(_,e)=>{if(lauf.r===r&&e.result.text){fest=plus(fest,e.result.text);c.text(teile(fest),true)}};
        r.canceled=(_,e)=>{if(lauf.r===r&&gilt()){if(versuche++<2)neu();else{jetzt=null;mikro.still();weg(lauf);c.aus('netz')}}};
        lauf.r=r;lauf.ton=ton;for(const t of warte)ton.write(t);warte=[];
        await new Promise((ok,nein)=>r.startContinuousRecognitionAsync(ok,nein));
      }
      function neu(){const alt={...lauf};lauf.r=lauf.ton=null;if(alt.r)weg(alt);laut=0;verbinde().catch(e=>{if(gilt()){jetzt=null;mikro.still();c.aus(grundVon(e))}})}
      try{
        await Promise.all([mikro.start(({ton,pegel})=>{
          if(!gilt())return;
          c.pegel?.(Math.min(1,pegel*9));
          if(lauf.ton)lauf.ton.write(ton);else if(warte.push(ton)>200)warte.shift();
          // Jemand spricht seit Sekunden, aber es kommt kein Text: Verbindung neu aufbauen.
          if(pegel>.03&&!text)laut++;if(laut>70&&lauf.r&&versuche++<2)neu();
        }).then(()=>gilt()&&c.offen?.()),verbinde()]);
      }catch(e){if(gilt()){jetzt=null;mikro.still();if(lauf.r)weg(lauf);c.aus(grundVon(e))}}
    },
    async stopp(){const l=jetzt;jetzt=null;mikro.still();if(l?.r)await weg(l)}};
}
function browser(){
  const SR=window.SpeechRecognition||window.webkitSpeechRecognition;if(!SR)return null;
  let jetzt=null;
  return{name:'browser',auto:!window.claude?.use,
    start(c){
      const lauf=jetzt={rec:null,ende:null,zu:false};let fest='',taub=0,leer=0;
      const schluss=g=>{if(jetzt===lauf)jetzt=null;lauf.ende?.();c.aus(g)};
      function los(){
        if(lauf.zu)return schluss();
        const r=lauf.rec=new SR();let grund,stueck='',offen=false;
        r.lang='de-AT';r.interimResults=true;r.maxAlternatives=3;
        r.continuous=!/Android/i.test(navigator.userAgent); // Android wiederholt sonst Satzteile.
        // Nach ihrer Stimme gibt der Browser das Mikrofon manchmal nicht gleich frei. Dann still neu versuchen.
        const u=setTimeout(()=>{if(!offen&&lauf.rec===r&&!lauf.zu&&taub++<3){r.onend=r.onerror=r.onresult=null;try{r.abort()}catch{}setTimeout(los,250)}},1800);
        const da=()=>{if(!offen){offen=true;clearTimeout(u);c.offen?.()}};
        r.onaudiostart=da;
        r.onresult=e=>{da();stueck=[...e.results].map(x=>beste([...x].map(y=>y.transcript.trim()))).join(' ').trim();c.text(plus(fest,stueck))};
        r.onerror=e=>{grund=e.error==='no-speech'||e.error==='aborted'?undefined:/not-allowed|service/.test(e.error)?'verboten':e.error==='network'?'netz':'fehler'};
        r.onend=()=>{clearTimeout(u);if(lauf.rec!==r)return;fest=plus(fest,stueck);
          // Der Browser hört nach ein paar Sekunden Stille von selbst auf. Das Gespräch geht aber weiter.
          !grund&&!lauf.zu&&!fest&&leer++<8?setTimeout(los,150):schluss(grund)};
        try{r.start()}catch{clearTimeout(u);taub++<3?setTimeout(los,300):schluss('fehler')}
      }
      los();
    },
    stopp:()=>new Promise(ok=>{const l=jetzt;if(!l||l.zu)return ok();l.zu=true;const n=setTimeout(ok,2000);l.ende=()=>{clearTimeout(n);ok()};try{l.rec?.stop()}catch{l.ende()}})};
}
export async function baueOhr(){
  if(window.claude?.use){
    const d=await Promise.race([window.claude.use('dictation').catch(()=>null),new Promise(r=>setTimeout(r,8000,null))]);
    return d?claude(d):browser();
  }
  if(!navigator.mediaDevices?.getUserMedia)return null;
  return await mitAzure()?azure():browser();
}

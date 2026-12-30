// Zugang zu Azure für Stimme und Spracherkennung. Aus dem Schlüssel wird ein Zugang für zehn Minuten.
import{S}from'./schluessel.js';
let z=null,s=null,da=null;
export let azureFehler='';
export async function zugang(){
  if(!z||z.bis<Date.now()){
    const r=await fetch(`https://${S.region}.api.cognitive.microsoft.com/sts/v1.0/issueToken`,{method:'POST',headers:{'Ocp-Apim-Subscription-Key':S.azure}});
    if(!r.ok)throw Error(r.status===401||r.status===403?'Azure lehnt den Schlüssel ab. Prüf auch die Region.':'Azure meldet Status '+r.status+'.');
    z={token:await r.text(),region:S.region,stimme:'de-AT-IngridNeural',bis:Date.now()+8*60e3};
  }
  return z;
}
export const sdk=()=>s??=new Promise((ok,nein)=>{const e=document.createElement('script');e.src='lib/speech-sdk.js';e.onload=()=>ok(window.SpeechSDK);e.onerror=()=>nein(Error('Die Azure-Bibliothek fehlt.'));document.head.append(e)});
export const mitAzure=()=>da??=window.claude?.use||!S.azure?Promise.resolve(false):zugang().then(sdk).then(x=>!!x).catch(e=>{azureFehler=e.name==='TypeError'?'Azure ist nicht erreichbar. Prüf die Region.':e.message;return false});

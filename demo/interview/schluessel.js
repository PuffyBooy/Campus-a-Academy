// Die Schlüssel gibt jeder auf der Seite selbst ein. Sie bleiben in diesem Browser und gehen nur direkt an Azure und Anthropic.
const NAME='interview-schluessel';
const lies=s=>{try{return JSON.parse(s.getItem(NAME))}catch{return null}};
let da=null;try{da=lies(sessionStorage)||lies(localStorage)}catch{}
export const S={azure:'',region:'westeurope',ki:'',...da};
export const gemerkt=()=>{try{return!!localStorage.getItem(NAME)}catch{return false}};
export function speichere(neu,merken){
  sessionStorage.removeItem(NAME);localStorage.removeItem(NAME);
  if(neu.azure||neu.ki)(merken?localStorage:sessionStorage).setItem(NAME,JSON.stringify(neu));
}
const KI={model:'claude-sonnet-5-6',max_tokens:4000};
const kopf=()=>({'content-type':'application/json','x-api-key':S.ki,'anthropic-version':'2023-06-01','anthropic-dangerous-direct-browser-access':'true'});
export async function kiGeht(){
  try{const r=await fetch('https://api.anthropic.com/v1/models?limit=1',{headers:kopf()});return r.ok?'':r.status===401?'Der KI-Schlüssel wird abgelehnt.':'Die KI meldet Status '+r.status+'.'}
  catch{return'Die KI ist nicht erreichbar.'}
}
export async function ki(system,text,effort){
  const r=await fetch('https://api.anthropic.com/v1/messages',{method:'POST',headers:kopf(),body:JSON.stringify({...KI,system,output_config:{effort},messages:[{role:'user',content:text}]})});
  if(!r.ok)throw Error('Status '+r.status);
  const d=await r.json(),t=d.content.filter(b=>b.type==='text').map(b=>b.text).join('').trim();
  if(d.stop_reason!=='end_turn'||!t)throw Error('Antwort unvollständig');
  return t;
}

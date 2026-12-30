// Ein Mikrofon für das ganze Gespräch. Es wird beim Start einmal geöffnet und zwischen den Fragen nur stumm geschaltet.
// So braucht der Browser vor der nächsten Frage keinen neuen Klick, und der erste Satzteil geht nicht verloren.
let strom,ctx,hoerer=null,gerade=null;
function zu(){strom?.getTracks().forEach(t=>t.stop());ctx?.close().catch(()=>{});strom=ctx=null}
async function oeffne(){
  zu();
  strom=await navigator.mediaDevices.getUserMedia({audio:{echoCancellation:true,noiseSuppression:true,autoGainControl:true,channelCount:1}});
  const c=ctx=new AudioContext();
  await c.audioWorklet.addModule('mikro-worklet.js');
  const tief=new BiquadFilterNode(c,{type:'lowpass',frequency:7000}),n=new AudioWorkletNode(c,'mikro'),stumm=new GainNode(c,{gain:0});
  n.port.onmessage=e=>hoerer?.(e.data);
  c.createMediaStreamSource(strom).connect(tief).connect(n).connect(stumm).connect(c.destination);
  await Promise.race([c.resume(),new Promise(r=>setTimeout(r,800))]);
}
const auf=()=>gerade??=oeffne().catch(e=>{zu();throw e}).finally(()=>gerade=null);
const lebt=()=>strom?.getAudioTracks()[0]?.readyState==='live'&&ctx?.state!=='closed';
const schalte=an=>strom?.getAudioTracks().forEach(t=>t.enabled=an);
export const mikro={auf,
  // Meldet Tonstücke an cb. Kommt keines an, wird das Mikrofon neu geöffnet.
  async start(cb){
    for(let i=0;i<2;i++){
      if(i||!lebt())await auf();
      schalte(true);ctx.resume().catch(()=>{});
      const da=await new Promise(ok=>{const u=setTimeout(ok,1500,false);hoerer=d=>{clearTimeout(u);hoerer=cb;cb(d);ok(true)}});
      if(da)return;
    }
    hoerer=null;throw Error('Das Mikrofon liefert keinen Ton.');
  },
  still(){hoerer=null;schalte(false)},
  zu(){hoerer=null;zu()}};

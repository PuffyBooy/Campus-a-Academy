// Ihre Stimmungen als Gesichtsausdruck. Die Werte sind Grundstellungen, darüber laufen Lippen, Blinzeln und Kopfbewegung.
const LR=(n,x)=>({[n+'Left']:x,[n+'Right']:x});
const GESICHT={
  freundlich:{mouthSmile:.34,browInnerUp:.2,...LR('browOuterUp',.18),...LR('cheekSquint',.2)},
  genervt:{browInnerUp:0,...LR('browDown',.55),...LR('eyeSquint',.12),...LR('mouthPress',.5),...LR('mouthFrown',.5),mouthShrugLower:.2},
  getroffen:{browInnerUp:1,...LR('mouthFrown',.55),mouthRollLower:.15},
  empoert:{browInnerUp:.6,...LR('browOuterUp',.9),...LR('eyeWide',.65),...LR('mouthFrown',.6),...LR('noseSneer',.3)},
  wuetend:{browInnerUp:0,...LR('browDown',1),...LR('eyeWide',.5),...LR('noseSneer',.75),...LR('mouthFrown',.75),...LR('mouthPress',.3)}};
const KOPF={
  genervt:{dt:[350,900,500],vs:{headRotateZ:[.07,.07,0],headRotateX:[-.03,-.03,0]}},
  getroffen:{dt:[600,1300,800],vs:{headRotateX:[.11,.09,0],headRotateZ:[-.04,-.04,0]}},
  empoert:{dt:[200,260,230,230,230,300],vs:{headRotateX:[-.1,-.08,-.06,-.05,-.03,0],headRotateY:[0,-.13,.12,-.1,.07,0]}},
  wuetend:{dt:[260,300,240,240,900,500],vs:{headRotateX:[.1,.08,.1,.08,.09,0],headRotateY:[0,-.1,.1,-.06,0,0]}}};
export function stimmungen(k){
  const n=k.animMoods.neutral;
  for(const s in GESICHT){
    const hart=s!=='freundlich';
    k.animMoods[s]={...n,baseline:{eyesLookDown:0,...GESICHT[s]},anims:n.anims.map(a=>
      // Die Zufallsbewegung der Brauen würde den Ausdruck sonst wieder glätten.
      a.name==='misc'&&hart?{...a,vs:{eyeSquintLeft:[[0,.05]],eyeSquintRight:[[0,.05]]}}:a.name==='mouth'&&hart?{...a,vs:{mouthRollLower:[[0,.08]]}}:a)};
  }
}
export function zeigeStimmung(k,s,bewegt){
  const m=GESICHT[s]?s:'neutral';if(k.moodName===m)bewegt=bewegt&&m!=='neutral'&&k.stateName!=='speaking';
  else k.setMood(m);
  if(bewegt&&KOPF[s]&&!matchMedia('(prefers-reduced-motion:reduce)').matches)k.animQueue.push(k.animFactory({name:'geste',...KOPF[s]}));
}

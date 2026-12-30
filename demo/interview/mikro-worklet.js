// Läuft neben der Seite, damit die 3D-Figur die Aufnahme nicht stört. Liefert 16-kHz-Ton in Stücken zu 50 ms.
class Mikro extends AudioWorkletProcessor{
  constructor(){super();this.je=sampleRate/16000;this.sum=0;this.n=0;this.bis=this.je;this.aus=new Int16Array(800);this.i=0;this.laut=0}
  process(ein){
    const k=ein[0]?.[0];if(!k)return true;
    for(const x of k){
      this.sum+=x;this.n++;
      if(this.n>=this.bis){
        const y=Math.max(-1,Math.min(1,this.sum/this.n));this.bis+=this.je-this.n;this.sum=this.n=0;
        this.aus[this.i++]=y*32767;this.laut+=y*y;
        if(this.i===800){this.port.postMessage({ton:this.aus.buffer,pegel:Math.sqrt(this.laut/800)},[this.aus.buffer]);this.aus=new Int16Array(800);this.i=0;this.laut=0}
      }
    }
    return true;
  }
}
registerProcessor('mikro',Mikro);

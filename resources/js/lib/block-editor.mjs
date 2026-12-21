import {valid} from "./missions.mjs";
export const eventText={bendera:"bendera hijau diklik",kanan:"panah kanan ditekan",atas:"panah atas ditekan",spasi:"spasi ditekan"};
export const isContainer=b=>b.kind==="repeat"||b.kind==="if";
export const category=b=>b.kind==="event"?"Kejadian":b.kind==="condition"?"Operator":isContainer(b)?"Kontrol":b.value==="ukuran"?"Tampilan":["x","y"].includes(b.value)?"Gerakan":"Variabel";
export const palette={
 Gerakan:["x","y"].flatMap(value=>["change","set"].map(kind=>({kind,value,n:kind==="change"?10:0}))),
 Tampilan:[{kind:"change",value:"ukuran",n:10},{kind:"set",value:"ukuran",n:100}],
 Kejadian:["bendera","kanan","atas","spasi"].map(event=>({kind:"event",event})),
 Kontrol:[{kind:"repeat",n:3},{kind:"if",value:"x",op:">",n:0}],
 Operator:["<","=",">"].map(op=>({kind:"condition",value:"x",op,n:0})),
 Variabel:["skor","energi","waktu","level","kostum","latar"].flatMap(value=>["change","set"].map(kind=>({kind,value,n:1})))
};
export function label(b){
 if(b.kind==="event")return "ketika "+eventText[b.event];
 if(b.kind==="repeat")return "ulangi "+b.n+" kali";
 if(b.kind==="if")return "jika "+b.value+" "+b.op+" "+b.n+" maka";
 if(b.kind==="condition")return b.value+" "+b.op+" "+b.n;
 const set=(b.mode??b.kind)==="set";
 return (set?"atur ":"ubah ")+b.value+(set?" ke ":" sebesar ")+b.n;
}
export function endOf(blocks,i){
 if(!isContainer(blocks[i]))return i+1;
 let depth=1;
 for(let j=i+1;j<blocks.length;j++){
  if(isContainer(blocks[j]))depth++;
  if(blocks[j].kind==="end"&&--depth===0)return j+1;
 }
 return blocks.length;
}
export function place(program,source,target){
 const blocks=program.blocks.slice();
 let index=target.index;
 if(source.block?.kind==="event")return {...program,event:source.block.event};
 if(source.block?.kind==="condition"){
  if(target.type!=="condition"||blocks[index]?.kind!=="if")throw Error("Letakkan operator pada kondisi berwarna hijau di dalam balok jika.");
  blocks[index]={...source.block,kind:"if"};
 }else{
  let group;
  if(source.from!==undefined){
   const end=endOf(blocks,source.from);
   if(target.type!=="trash"&&index>=source.from&&index<=end)return program;
   group=blocks.splice(source.from,end-source.from);
   if(index>end)index-=group.length;
  }else{
   group=[{...source.block}];
   if(isContainer(source.block))group.push({kind:"end"});
  }
  if(target.type!=="trash")blocks.splice(index,0,...group);
 }
 const next={...program,blocks};
 if(!valid(null,next))throw Error("Skrip ini terlalu panjang atau terlalu dalam. Kurangi jumlah balok atau tingkat perulangan.");
 return next;
}

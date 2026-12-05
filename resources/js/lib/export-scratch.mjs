import {zipSync,strToU8} from "fflate";
import costumes from "./costumes.json";
const ids={skor:"arena-score",energi:"arena-energy"};
export function compile(p){
 const blocks={};let seq=0;
 function add(opcode,parent=null,inputs={},fields={},topLevel=false){
  const id="b"+(++seq);blocks[id]={opcode,next:null,parent,inputs,fields,shadow:false,topLevel,...(topLevel?{x:36,y:42}:{})};return id;
 }
 const val=n=>[1,[4,String(n)]];
 const key={kanan:"right arrow",atas:"up arrow",spasi:"space"};
 const root=add(p.event==="bendera"?"event_whenflagclicked":"event_whenkeypressed",null,{},p.event==="bendera"?{}:{KEY_OPTION:[key[p.event],null]},true);
 let previous=root,firstChild=false;const stack=[];
 for(const b of p.blocks){
  if(b.kind==="end"){previous=stack.pop();firstChild=false;continue;}
  let id;
  if(b.kind==="repeat")id=add("control_repeat",previous,{TIMES:val(b.n)});
  else if(b.kind==="if"){
   id=add("control_if",previous);
   const op=add({"<":"operator_lt",">":"operator_gt","=":"operator_equals"}[b.op],id);
   const atom=ids[b.value]?add("data_variable",op,{},{VARIABLE:[b.value,ids[b.value]]}):add({x:"motion_xposition",y:"motion_yposition",ukuran:"looks_size"}[b.value],op);
   blocks[op].inputs={OPERAND1:[3,atom,[10,""]],OPERAND2:[1,[10,String(b.n)]]};
   blocks[id].inputs.CONDITION=[2,op];
  }else{
   const set=(b.mode??b.kind)==="set";
   const ops=set?{x:["motion_setx","X"],y:["motion_sety","Y"],ukuran:["looks_setsizeto","SIZE"]}:{x:["motion_changexby","DX"],y:["motion_changeyby","DY"],ukuran:["looks_changesizeby","CHANGE"]};
   const [op,input]=ops[b.value]||[set?"data_setvariableto":"data_changevariableby","VALUE"];
   id=add(op,previous,{[input]:val(b.n)},ids[b.value]?{VARIABLE:[b.value,ids[b.value]]}:{});
  }
  if(firstChild)blocks[previous].inputs.SUBSTACK=[2,id];else blocks[previous].next=id;
  previous=id;firstChild=b.kind==="if"||b.kind==="repeat";if(firstChild)stack.push(id);
 }
 return blocks;
}
export async function buildProjectFile(m,p){
 const files={};async function costume(file,name,cx,cy){
 const response=await fetch("/art/"+file);if(!response.ok)throw Error("Aset proyek belum bisa dimuat.");
 const ext=file.split(".").pop(),assetId=costumes[file],md5ext=assetId+"."+ext;
 files[md5ext]=new Uint8Array(await response.arrayBuffer());return {assetId,name,md5ext,dataFormat:ext,bitmapResolution:1,rotationCenterX:cx,rotationCenterY:cy};
 }
 const [bg,actor]=await Promise.all([costume("backdrop.svg","Arena",240,180),costume(m.art+"-sprite.png",m.title,38,39)]);
 const base={variables:{},lists:{},broadcasts:{},blocks:{},comments:{},currentCostume:0,sounds:[],volume:100};
 const monitors=Object.keys(ids).filter(name=>m.blocks.some(block=>block.value===name)).map((name,index)=>({
  id:ids[name],mode:"default",opcode:"data_variable",params:{VARIABLE:name},spriteName:null,value:name==="energi"?3:0,
  width:0,height:0,x:8,y:8+index*28,visible:true,sliderMin:0,sliderMax:100,isDiscrete:true
 }));
 const project={targets:[{...base,isStage:true,name:"Stage",variables:{[ids.skor]:["skor",0],[ids.energi]:["energi",3]},costumes:[bg],layerOrder:0,tempo:60,videoTransparency:50,videoState:"on",textToSpeechLanguage:null},{...base,isStage:false,name:m.title,blocks:compile(p),costumes:[actor],layerOrder:1,visible:true,x:0,y:0,size:100,direction:90,draggable:false,rotationStyle:"all around"}],monitors,extensions:[],meta:{semver:"3.0.0",vm:"0.2.0",agent:"DIGIKIDZ Debug Arena"}};
 files["project.json"]=strToU8(JSON.stringify(project));return new Blob([zipSync(files)],{type:"application/x.scratch.sb3"});
}

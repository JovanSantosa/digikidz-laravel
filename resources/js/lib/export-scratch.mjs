import {zipSync,strToU8} from "fflate";
import costumes from "./costumes.json";
import {initial} from "./missions.mjs";
import {isScenario,scenarioKey,scenarioProject} from "./scenarios.mjs";
export const variableIds={skor:"arena-score",energi:"arena-energy",waktu:"arena-time",level:"arena-level",kostum:"arena-costume",latar:"arena-backdrop"};
const ids=variableIds;
const spriteNames={3:"Portal"};
export const broadcast={id:"arena-broadcast-level",name:"naik level"};
export const usesBroadcast=m=>m?.id===9;
export function compile(p,split=false){
 const blocks={};let seq=0;
 function add(opcode,parent=null,inputs={},fields={},topLevel=false){
  const id="b"+(++seq);blocks[id]={opcode,next:null,parent,inputs,fields,shadow:false,topLevel,...(topLevel?{x:36,y:42}:{})};return id;
 }
 const val=n=>[1,[4,String(n)]];
 const key={kanan:"right arrow",atas:"up arrow",spasi:"space"};
 let main=p.blocks,extra=null;
 if(split){
  const from=p.blocks.findIndex(b=>b.kind==="if");
  if(from>=0){
   let depth=0,to=-1;
   for(let k=from;k<p.blocks.length;k++){const kind=p.blocks[k].kind;if(kind==="if"||kind==="repeat")depth++;if(kind==="end"&&--depth===0){to=k;break;}}
   if(to>from){extra=p.blocks.slice(from+1,to);main=[...p.blocks.slice(0,from+1),{kind:"broadcast"},...p.blocks.slice(to)];}
  }
 }
 function script(root,list){
 let previous=root,firstChild=false;const stack=[];
 for(const b of list){
  if(b.kind==="end"){previous=stack.pop();firstChild=false;continue;}
  let id;
  if(b.kind==="broadcast")id=add("event_broadcast",previous,{BROADCAST_INPUT:[1,[11,broadcast.name,broadcast.id]]});
  else if(b.kind==="repeat")id=add("control_repeat",previous,{TIMES:val(b.n)});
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
 }
 const root=add(p.event==="bendera"?"event_whenflagclicked":"event_whenkeypressed",null,{},p.event==="bendera"?{}:{KEY_OPTION:[key[p.event],null]},true);
 script(root,main);
 if(extra){const receiver=add("event_whenbroadcastreceived",null,{},{BROADCAST_OPTION:[broadcast.name,broadcast.id]},true);blocks[receiver].x=420;script(receiver,extra);}
 return blocks;
}
export async function buildProjectFile(m,p,fixed=false){
 if(isScenario(m))return buildScenarioFile(m,fixed);
 const files={};async function costume(file,name,cx,cy){
 const response=await fetch("/art/"+file);if(!response.ok)throw Error("Aset proyek belum bisa dimuat.");
 const ext=file.split(".").pop(),assetId=costumes[file],md5ext=assetId+"."+ext;
 files[md5ext]=new Uint8Array(await response.arrayBuffer());return {assetId,name,md5ext,dataFormat:ext,bitmapResolution:1,rotationCenterX:cx,rotationCenterY:cy};
 }
 const [bg,actor]=await Promise.all([costume("backdrop.svg","Arena",240,180),costume(m.art+"-sprite.png",m.title,38,39)]);
 const base={variables:{},lists:{},broadcasts:{},blocks:{},comments:{},currentCostume:0,sounds:[],volume:100};
 const monitors=Object.keys(ids).filter(name=>m.blocks.some(block=>block.value===name)).map((name,index)=>({
  id:ids[name],mode:"default",opcode:"data_variable",params:{VARIABLE:name},spriteName:null,value:initial[name],
  width:0,height:0,x:8,y:8+index*28,visible:true,sliderMin:0,sliderMax:100,isDiscrete:true
 }));
 const project={targets:[{...base,isStage:true,name:"Stage",broadcasts:usesBroadcast(m)?{[broadcast.id]:broadcast.name}:{},variables:Object.fromEntries(Object.entries(ids).map(([name,id])=>[id,[name,initial[name]]])),costumes:[bg],layerOrder:0,tempo:60,videoTransparency:50,videoState:"on",textToSpeechLanguage:null},{...base,isStage:false,name:spriteNames[m.id]||m.title,blocks:compile(p,usesBroadcast(m)),costumes:[actor],layerOrder:1,visible:true,x:0,y:0,size:100,direction:90,draggable:false,rotationStyle:"all around"}],monitors,extensions:[],meta:{semver:"3.0.0",vm:"0.2.0",agent:"DIGIKIDZ Debug Arena"}};
 files["project.json"]=strToU8(JSON.stringify(project));return new Blob([zipSync(files)],{type:"application/x.scratch.sb3"});
}

async function buildScenarioFile(m,fixed){
 const files={},wanted=new Set();
 const probe=scenarioProject(scenarioKey(m),fixed,file=>{wanted.add(file);return {assetId:costumes[file],ext:file.split(".").pop()};});
 await Promise.all([...wanted].map(async file=>{
  const response=await fetch("/art/"+file);if(!response.ok)throw Error("Aset proyek belum bisa dimuat.");
  files[costumes[file]+"."+file.split(".").pop()]=new Uint8Array(await response.arrayBuffer());
 }));
 files["project.json"]=strToU8(JSON.stringify(probe));
 return new Blob([zipSync(files)],{type:"application/x.scratch.sb3"});
}

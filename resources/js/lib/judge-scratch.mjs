import {initial, simulate} from "./missions.mjs";
// The missions assess sprite motion, size and numeric variables. Execute the
// submitted Scratch block graph against several starting states and events.
const triggers={kanan:"right arrow",atas:"up arrow",spasi:"space"};
const numeric=value=>Number(value)||0;
const close=(a,b)=>Math.abs(a-b)<0.00001;
const keys=Object.keys(initial);
const variables=["skor","energi","waktu","level","kostum","latar"];
class Unsupported extends Error{}
function scratchEqual(a,b){
 const numbers=String(a).trim()!==""&&String(b).trim()!==""&&Number.isFinite(Number(a))&&Number.isFinite(Number(b));
 return numbers?close(Number(a),Number(b)):String(a).toLowerCase()===String(b).toLowerCase();
}
function environment(project,seed){
 const original=project.targets.find(t=>!t.isStage);
 const shared=Object.create(null);
 const targets=project.targets.map(t=>{
  const locals=t.isStage?shared:Object.create(null);
  for(const [id,[name,value]] of Object.entries(t.variables||{}))locals[id]=variables.includes(name)?seed[name]:value;
  return {blocks:t.blocks,locals,stage:t.isStage,primary:t===original,x:t===original?seed.x:t.x||0,y:t===original?seed.y:t.y||0,size:t===original?seed.ukuran:t.size||100,direction:t.direction??90,variables:t.variables||{}};
 });
 const actor=targets.find(t=>t.primary);
 function state(){
  const result={x:actor.x,y:actor.y,ukuran:actor.size};for(const n of variables)result[n]=seed[n];
  for(const t of targets)for(const [id,[name]] of Object.entries(t.variables))if(variables.includes(name))result[name]=numeric(t.locals[id]);
  return result;
 }
 return {targets,shared,state};
}
function broadcastName(b,blocks){
 const raw=b.inputs?.BROADCAST_INPUT?.[1];
 if(Array.isArray(raw))return String(raw[1]??"");
 const menu=typeof raw==="string"?blocks[raw]:null;
 if(menu?.opcode==="event_broadcast_menu")return String(menu.fields?.BROADCAST_OPTION?.[0]??"");
 throw new Unsupported("Nama pesan siaran harus berupa pilihan pesan, bukan balok lain.");
}
function execute(world,event){
 const history=[];let gas=1500;
 function step(){if(--gas<0)throw new Unsupported("Skrip melebihi batas langkah uji.");}
 const queue=[event];let rounds=0;
 while(queue.length){
 const key=queue.shift();
 if(++rounds>40)throw new Unsupported("Pesan siaran terlalu banyak untuk diuji.");
 for(const t of world.targets){
  const blocks=t.blocks;
  function read(id){return Object.hasOwn(t.locals,id)?t.locals[id]:world.shared[id]??0;}
  function input(b,key,depth){
   step();if(depth>48)throw new Unsupported("Susunan balok terlalu dalam.");
   const raw=b.inputs?.[key]?.[1];
   if(Array.isArray(raw))return raw[0]===12?read(raw[2]):raw[1];
   const r=typeof raw==="string"?blocks[raw]:null;
   if(!r)return 0;
   const get=k=>input(r,k,depth+1),n=k=>numeric(get(k));
   switch(r.opcode){
    case "motion_xposition":return t.x; case "motion_yposition":return t.y; case "motion_direction":return t.direction;
    case "looks_size":return t.size;case "data_variable":return read(r.fields.VARIABLE[1]);
    case "operator_add":return n("NUM1")+n("NUM2");case "operator_subtract":return n("NUM1")-n("NUM2");
    case "operator_multiply":return n("NUM1")*n("NUM2");case "operator_divide":return n("NUM1")/n("NUM2");
    case "operator_mod":{const m=n("NUM2");return ((n("NUM1")%m)+m)%m}
    case "operator_round":return Math.round(n("NUM"));
    case "operator_gt":return n("OPERAND1")>n("OPERAND2");case "operator_lt":return n("OPERAND1")<n("OPERAND2");
    case "operator_equals":return scratchEqual(get("OPERAND1"),get("OPERAND2"));
    case "operator_and":return Boolean(get("OPERAND1")&&get("OPERAND2"));case "operator_or":return Boolean(get("OPERAND1")||get("OPERAND2"));case "operator_not":return !get("OPERAND");
    case "sensing_keypressed":return triggers[event]===get("KEY_OPTION");
    case "sensing_keyoptions":return r.fields?.KEY_OPTION?.[0];
    default:throw new Unsupported("Penilaian otomatis belum mendukung balok "+r.opcode+".");
   }
  }
  function walk(id,depth=0){
   if(depth>36)throw new Unsupported("Susunan balok terlalu dalam.");
   while(id){
    step();const b=blocks[id];if(!b)throw Error("Susunan blok tidak lengkap.");
    const v=k=>numeric(input(b,k,0)),sub=k=>b.inputs?.[k]?.[1];
    let changed=true;
    switch(b.opcode){
     case "motion_changexby":t.x+=v("DX");break;case "motion_changeyby":t.y+=v("DY");break;
     case "motion_setx":t.x=v("X");break;case "motion_sety":t.y=v("Y");break;
     case "motion_gotoxy":{const x=v("X"),y=v("Y");t.x=x;t.y=y;break}
     case "motion_movesteps":{const a=t.direction*Math.PI/180,n=v("STEPS");t.x+=Math.sin(a)*n;t.y+=Math.cos(a)*n;break}
     case "motion_pointindirection":t.direction=v("DIRECTION");changed=false;break;
     case "motion_turnright":t.direction+=v("DEGREES");changed=false;break;case "motion_turnleft":t.direction-=v("DEGREES");changed=false;break;
     case "looks_setsizeto":t.size=v("SIZE");break;case "looks_changesizeby":t.size+=v("CHANGE");break;
     case "data_changevariableby":case "data_setvariableto":{
      const field=b.fields?.VARIABLE,id=field?.[1],dest=Object.hasOwn(t.locals,id)?t.locals:world.shared;
      dest[id]=b.opcode==="data_setvariableto"?input(b,"VALUE",0):numeric(read(id))+v("VALUE");
      changed=variables.includes(field?.[0]);break;
     }
     case "control_repeat":{const n=Math.max(0,Math.round(v("TIMES")));for(let j=0;j<n;j++){step();walk(sub("SUBSTACK"),depth+1)}changed=false;break}
     case "control_if":case "control_if_else":{const yes=input(b,"CONDITION",0);walk(yes?sub("SUBSTACK"):b.opcode==="control_if_else"?sub("SUBSTACK2"):null,depth+1);changed=false;break}
     case "event_broadcast":case "event_broadcastandwait":queue.push("msg:"+broadcastName(b,blocks).toLowerCase());changed=false;break;
     case "looks_say":case "looks_think":case "looks_show":case "looks_hide":case "data_showvariable":case "data_hidevariable":changed=false;break;
     default:throw new Unsupported("Penilaian otomatis belum mendukung balok "+b.opcode+".");
    }
    if(changed)history.push(world.state());id=b.next;
   }
  }
  for(const b of Object.values(blocks)){
   if(!b||!b.topLevel)continue;
   const hit=key.startsWith("msg:")?b.opcode==="event_whenbroadcastreceived"&&"msg:"+String(b.fields?.BROADCAST_OPTION?.[0]).toLowerCase()===key
    :key==="bendera"?b.opcode==="event_whenflagclicked":b.opcode==="event_whenkeypressed"&&[triggers[key],"any"].includes(b.fields?.KEY_OPTION?.[0]);
   if(hit)walk(b.next);
  }
 }
 }
 return {state:world.state(),history};
}
function same(a,b){return keys.every(k=>close(a[k],b[k]));}
export function assessScratch(project,ref,trace=false){
 try{
  if(!Array.isArray(project?.targets)||!project.targets.some(t=>!t.isStage))return {ok:false};
  for(const offset of [-8,0,1,4,5,9,10,13]){
   let expected={...initial,x:offset,y:-offset,skor:offset,energi:offset,ukuran:97,waktu:offset,level:offset,kostum:offset,latar:offset};
   const world=environment(project,expected);
   for(const event of ["kanan","atas","spasi","bendera",ref.event,ref.event]){
    const want=simulate(ref,expected,event),got=execute(world,event);
    if(!same(want.state,got.state))return {ok:false};
    if(trace&&(want.history.length!==got.history.length||want.history.some((s,i)=>!same(s,got.history[i]))))return {ok:false};
    expected=want.state;
   }
  }
  return {ok:true};
 }catch(e){return {ok:false,note:e instanceof Unsupported?e.message:"Susunan skrip belum bisa diuji secara otomatis."};}
}
export function judgePractice(project){return assessScratch(project,{event:"bendera",blocks:[{kind:"change",value:"x",n:15}]});}

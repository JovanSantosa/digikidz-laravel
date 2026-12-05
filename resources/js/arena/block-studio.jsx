import {useEffect,useRef,useState} from "react";
import {Blocks,Braces,Download,Flag,GripVertical,Redo2,Trash2,Undo2,X} from "lucide-react";
import {useLanguage} from "./arena-language";
import {axes} from "../lib/missions.mjs";
import {category,endOf,eventText,isContainer,label,palette,place} from "../lib/block-editor.mjs";
import {Stage} from "./widgets";
import "../../css/studio.css";

const cls=name=>"cat-"+name.toLowerCase();
const sameTarget=(a,b)=>a?.type===b?.type&&a?.index===b?.index;


export function BlockStudio({mission,program,edit,status,onDownload}){
 const {locale,t}=useLanguage();
 function blockLabel(b){
  if(locale==="id")return label(b);
  if(b.kind==="event")return "when "+t(eventText[b.event]);
  if(b.kind==="repeat")return "repeat "+b.n+" times";
  if(b.kind==="if"||b.kind==="condition"){
   const comparison=t(b.value)+" "+b.op+" "+b.n;
   return b.kind==="if"?"if "+comparison+" then":comparison;
  }
  const set=(b.mode??b.kind)==="set";
  return (set?"set ":"change ")+t(b.value)+(set?" to ":" by ")+b.n;
 }
 const titleOf=(src,p)=>blockLabel(src.block??p.blocks[src.from]);
 const [tab,setTab]=useState("Gerakan"),[selection,select]=useState(null),[drag,setDrag]=useState(null),[over,setOver]=useState(null),[message,announce]=useState("");
 const [past,setPast]=useState([]),[future,setFuture]=useState([]);
 const root=useRef(null),canvas=useRef(null),gesture=useRef(null),suppressClick=useRef(false);
 function clear(){select(null);setDrag(null);setOver(null);gesture.current=null;}
 useEffect(()=>{function escape(e){if(e.key==="Escape")clear()}window.addEventListener("keydown",escape);return()=>window.removeEventListener("keydown",escape)},[]);
 function record(next){
  if(next!==program){setPast(h=>[...h.slice(-39),program]);setFuture([]);edit(next);}
 }
 function history(back){
  const items=back?past:future;if(!items.length)return;
  if(back){setPast(items.slice(0,-1));setFuture(h=>[...h,program])}
  else {setFuture(items.slice(0,-1));setPast(h=>[...h,program])}
  clear();edit(items.at(-1));announce(back?"Perubahan dibatalkan.":"Perubahan diulangi.");
 }
 function commit(src,t){
  try{record(place(program,src,t));announce(t.type==="trash"?"Balok dihapus.":"Susunan skrip diperbarui.");}
  catch(e){announce(e.message)}
  clear();
 }
 function targetAt(src,x,y){
  const el=document.elementFromPoint(x,y);
  if(!el || !root.current?.contains(el))return null;
  if(el.closest("[data-trash]"))return src.from!==undefined?{type:"trash"}:null;
  if(!el.closest("[data-workspace]"))return null;
  if(src.block?.kind==="event")return {type:"event"};
  if(src.block?.kind==="condition"){
   const field=el.closest("[data-condition]");return field?{type:"condition",index:Number(field.dataset.condition)}:null;
  }
  const slot=el.closest("[data-slot]");
  if(slot)return {type:"insert",index:Number(slot.dataset.slot)};
  const row=el.closest("[data-line]");
  if(row){const box=row.getBoundingClientRect(),i=Number(row.dataset.line);return {type:"insert",index:i+(y>box.top+box.height/2?1:0)}}
  const container=el.closest("[data-container-end]");
  return {type:"insert",index:container?Number(container.dataset.containerEnd):program.blocks.length};
 }
 function startPointer(e,source){
  if(e.button!==0||e.target.closest("input,select,[data-command]"))return;
  suppressClick.current=false;
  gesture.current={id:e.pointerId,source,x:e.clientX,y:e.clientY,active:false};
  (e.target.closest("button")??e.currentTarget).setPointerCapture(e.pointerId);
 }
 function movePointer(e){
  const g=gesture.current;if(!g||e.pointerId!==g.id)return;
  if(!g.active && Math.hypot(e.clientX-g.x,e.clientY-g.y)<5)return;
  g.active=true;suppressClick.current=true;
  if(!selection)select(g.source);
  const area=canvas.current,box=area.getBoundingClientRect();
  if(e.clientX>=box.left&&e.clientX<=box.right && e.clientY>=box.top&&e.clientY<=box.bottom){
   if(e.clientY<box.top+34)area.scrollTop-=14;
   if(e.clientY>box.bottom-34)area.scrollTop+=14;
  }
  const t=targetAt(g.source,e.clientX,e.clientY);
  setOver(t);setDrag({name:titleOf(g.source,program),color:category(g.source.block??program.blocks[g.source.from]),x:e.clientX,y:e.clientY});
 }
 function finishPointer(e){
  const g=gesture.current;if(!g||e.pointerId!==g.id)return;
  gesture.current=null;
  if(!g.active)return;
  const t=targetAt(g.source,e.clientX,e.clientY);
  if(t)commit(g.source,t);else clear();
 }
 function pick(src){
  if(suppressClick.current){suppressClick.current=false;return;}
  select(src);announce(t("Pilih tempat untuk ")+titleOf(src,program)+".");
 }
 const bind=src=>({onPointerDown:e=>startPointer(e,src),onPointerMove:movePointer,onPointerUp:finishPointer,onPointerCancel:clear});
 function slot(i,empty=false){
  const enabled=selection && !["condition","event"].includes(selection.block?.kind);
  const active=sameTarget(over,{type:"insert",index:i});
  return <button type="button" key={"slot"+i} data-slot={i} className={"insert-slot "+(enabled?"available ":"")+(active?"aim ":"")+(empty?"vacant":"")} tabIndex={enabled?0:-1} aria-label={t("Sisipkan balok pada posisi ")+(i+1)} onClick={()=>{if(enabled)commit(selection,{type:"insert",index:i})}}>{empty?t("Letakkan balok di sini"):""}</button>;
 }
 function patch(i,fields){
  record({...program,blocks:program.blocks.map((b,j)=>j===i?{...b,...fields}:b)});
 }
 function number(i,b){return <input aria-label={t("Nilai balok ")+(i+1)} type="number" min={b.kind==="repeat"?0:-180} max={b.kind==="repeat"?12:180} value={b.n} onChange={e=>patch(i,{n:Math.min(b.kind==="repeat"?12:180,Math.max(b.kind==="repeat"?0:-180,Math.trunc(Number(e.target.value)||0)))})}/>;}
 function dropdown(i,key,value,choices){return <select aria-label={(key==="op"?t("Operator"):"Target")+" balok "+(i+1)} value={value} onChange={e=>patch(i,{[key]:e.target.value})}>{choices.map(k=><option key={k} value={k}>{t(k)}</option>)}</select>;}
 function stack(start,end){
  const output=[];
  for(let i=start;i<end;){
   const b=program.blocks[i],next=endOf(program.blocks,i),inside=isContainer(b),src={from:i};
   const isSet=(b.mode??b.kind)==="set",group=category(b);
   output.push(slot(i));
   output.push(<div className={"script-group "+cls(group)+(selection?.from===i?" picked":"")} key={"block"+i} data-container-end={inside?next-1:undefined}>
    <div className="script-line" data-line={i} {...bind(src)}>
     <button type="button" aria-label={t("Pindahkan balok ")+(i+1)} className="move-grip" onClick={()=>pick(src)}><GripVertical size={14}/></button>
     {b.kind==="repeat"?<>{t("ulangi")} {number(i,b)} {t("kali")}</>:b.kind==="if"?<>{t("jika")} <span data-condition={i} className={"condition-socket "+(over?.type==="condition"&&over.index===i?"aim":"")} onClick={()=>{if(selection?.block?.kind==="condition")commit(selection,{type:"condition",index:i})}}>
      {selection?.block?.kind==="condition"?<button className="operator-replace" data-command="" aria-label={t("Tempatkan operator di sini")}>{t("Letakkan operator")}</button>:<>{dropdown(i,"value",b.value,axes)} {dropdown(i,"op",b.op,["<","=",">"])} {number(i,b)}</>}</span> {t("maka")}</>:<>
      <select aria-label={t("Perintah balok ")+(i+1)} value={isSet?"set":"change"} onChange={e=>patch(i,{mode:e.target.value})}><option value="set">{t("atur")}</option><option value="change">{t("ubah")}</option></select> {dropdown(i,"value",b.value,axes)} {isSet?t("ke"):t("sebesar")} {number(i,b)}
     </>}
     <button type="button" className="remove-block" data-command="" aria-label={t("Hapus balok ")+(i+1)} onClick={()=>commit(src,{type:"trash"})}><X size={12}/></button>
    </div>
    {inside&&<><div className="branch-body">{stack(i+1,next-1)}</div><div className="branch-end" data-slot={next}/></>}
   </div>);
   i=next;
  }
  output.push(slot(end,start===end));return output;
 }
 const eventChosen=selection?.block?.kind==="event";
 return <div className="block-studio" ref={root}>
  <div className="studio-bar"><span className="studio-title"><Blocks/>{t("Arena Blok")}</span><span className="studio-status">{t(status)}</span><div className="studio-actions"><button aria-label={t("Urungkan")} title={t("Urungkan")} disabled={!past.length} onClick={()=>history(true)}><Undo2/></button><button aria-label={t("Ulangi perubahan")} title={t("Ulangi perubahan")} disabled={!future.length} onClick={()=>history(false)}><Redo2/></button><button aria-label={t("Unduh proyek Scratch")} title={t("Unduh proyek Scratch (.sb3)")} onClick={onDownload}><Download/></button></div></div>
  <div className="studio-grid"><aside className="block-library"><h3><Blocks/>{t("Palet balok")}</h3><div className="library-inner"><div className="category-rail">{Object.keys(palette).map(c=><button key={c} className={cls(c)} aria-pressed={tab===c} onClick={()=>{setTab(c);clear()}}><i/>{t(c)}</button>)}</div>
  <div className="palette-list"><h4>{t(tab)}</h4>{palette[tab].map((b,i)=><button key={tab+i} type="button" {...bind({block:b})} className={"palette-block "+cls(tab)+(selection?.block===b?" selected":"")} onClick={()=>pick({block:b})}>{blockLabel(b)}</button>)}</div></div></aside>
  <section className="script-panel" data-workspace=""><h3><Braces/>{t("Area skrip")}</h3><div className="script-canvas" ref={canvas}>
  <div className="connected-stack"><div className={"hat-block cat-kejadian"+(over?.type==="event"?" aim":"")} onClick={()=>{if(eventChosen)commit(selection,{type:"event"})}}>
  <Flag size={15}/>{eventChosen?<button data-command="" className="operator-replace">{t("Ganti pemicu di sini")}</button>:<>{t("ketika")} <select aria-label={t("Pemicu skrip")} value={program.event} onChange={e=>record({...program,event:e.target.value})}>{Object.entries(eventText).map(([k,v])=><option value={k} key={k}>{t(v)}</option>)}</select></>}</div>{stack(0,program.blocks.length)}</div>
  </div><div className="canvas-tools"><span aria-live="polite">{t(message)||t("Seret balok dari palet ke area skrip.")}</span><button data-trash="" title={t("Hapus balok")} disabled={selection?.from===undefined} className={over?.type==="trash"?"aim":""} onClick={()=>selection?.from!==undefined&&commit(selection,{type:"trash"})}><Trash2 size={16}/></button></div></section>
  <Stage key={mission.id} m={mission} p={program}/></div>
  {drag&&<div aria-hidden="true" className={"drag-preview "+cls(drag.color)} style={{left:drag.x+12,top:drag.y+12}}>{drag.name}</div>}
 </div>;
}

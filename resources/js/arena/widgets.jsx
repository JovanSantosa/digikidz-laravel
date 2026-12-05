import {useEffect,useRef,useState} from "react";
import { X, Play, Flag, RotateCcw, Check, Loader2, AlertCircle, Pencil } from "lucide-react";
import {initial,simulate} from "../lib/missions.mjs";
export const pad=n=>String(n).padStart(2,"0");
export function SaveStatusBadge({status}){
 if(!status)return null;
 const isSaved=status==="Tersimpan";
 const isSaving=status.startsWith("Menyimpan");
 const isError=status.startsWith("Gagal");
 const isIdle=status==="Belum diedit";
 const variant=isSaved?"saved":isSaving?"saving":isError?"error":isIdle?"idle":"neutral";
 return <span className={"status-pill "+variant} aria-live="polite">
  {isSaved&&<Check size={14} strokeWidth={3}/>}
  {isSaving&&<Loader2 size={14} className="spin"/>}
  {isError&&<AlertCircle size={14}/>}
  {isIdle&&<Pencil size={13}/>}
  <span>{status}</span>
 </span>;
}
export function duration(ms){const s=Math.max(0,Math.floor(ms/1000));return [Math.floor(s/3600),Math.floor(s/60)%60,s%60].map(pad).join(":");}
export async function api(action,data={},key=""){
 const response=await fetch("/api/arena",{method:"POST",headers:{"Content-Type":"application/json",...(key?{"x-arena-key":key}:{})},body:JSON.stringify({action,...data})});
 let res;try{res=await response.json()}catch{throw Error("Server belum bisa dihubungi. Coba lagi.")}
 if(!response.ok)throw Error(res.error||"Permintaan gagal. Coba lagi.");return res;
}
export function Modal({title,close,children}){
 const dlg=useRef(null);
 useEffect(()=>{const d=dlg.current;d.showModal();return()=>d.close()},[]);
 return <dialog ref={dlg} onCancel={e=>{e.preventDefault();close()}} onClick={e=>{if(e.target===dlg.current)close()}}><div className="dialogBody"><div className="sectionLine"><h2>{title}</h2><button type="button" className="iconBtn" onClick={close} aria-label="Tutup"><X size={20}/></button></div>{children}</div></dialog>
}
export const evLabel={kanan:"panah kanan ditekan",atas:"panah atas ditekan",spasi:"spasi ditekan",bendera:"bendera hijau diklik"};
export function Stage({m,p}){
 const cases=m.id===6?[{x:-10},{x:0},{x:10}]:m.id===7?[{energi:3},{energi:5}]:m.id===9?[{skor:9},{skor:10},{skor:12}]:null;
 const [preset,setPreset]=useState(0);
 const [s,ss]=useState({...initial}),[info,si]=useState("Siap dijalankan."),[playing,sp]=useState(false);const timer=useRef(null);
 useEffect(()=>{clearTimeout(timer.current);ss({...initial,...cases?.[preset]});si("Siap dijalankan.");sp(false);return()=>clearTimeout(timer.current)},[m.id,p,preset]);
 function stop(){clearTimeout(timer.current);sp(false);si("Skrip dihentikan.")}
 function run(event){
  clearTimeout(timer.current);
  const {state,history,truncated}=simulate(p,s,event);
  si("Menjalankan skrip…");sp(true);
  let i=0;
  function frame(){
   if(i<history.length){ss(history[i]);i+=Math.max(1,Math.ceil(history.length/40));timer.current=setTimeout(frame,Math.min(160,1600/history.length));}
   else{ss(state);si(truncated?"Batas langkah uji tercapai. Periksa perulangan.":history.length?"Skrip selesai dijalankan.":"Pemicu ini tidak menjalankan balok.");sp(false);}
  }
  frame();
 }
 useEffect(()=>{
  function press(e){
   if(e.repeat||playing||e.ctrlKey||e.metaKey||e.altKey||document.querySelector("dialog[open]")||e.target.closest("input,select,textarea,button,[contenteditable=true]"))return;
   const ev={ArrowRight:"kanan",ArrowUp:"atas"," ":"spasi"}[e.key];
   if(ev){e.preventDefault();run(ev);}
  }
  window.addEventListener("keydown",press);return()=>window.removeEventListener("keydown",press);
 });
 const stat=["x","y",...new Set(p.blocks.filter(b=>b.value&&!["x","y"].includes(b.value)).map(b=>b.value))];
 return <section className="stage-panel"><div className="stage-head"><h3>Panggung</h3><div className="stage-controls"><button type="button" className="flag-run" aria-label="Klik bendera hijau" title="Klik bendera hijau" onClick={()=>run("bendera")}><Flag size={19} fill="currentColor"/></button><button type="button" className="stop-run" aria-label="Hentikan skrip" title="Hentikan skrip" disabled={!playing} onClick={stop}><span/></button></div></div>
 {cases&&<label className="scenario">Kondisi uji <select value={preset} onChange={e=>setPreset(Number(e.target.value))}>{cases.map((c,i)=><option value={i} key={i}>{Object.entries(c)[0].join(" = ")}</option>)}</select></label>}<div className="stage" tabIndex={0} aria-label="Panggung simulasi"><div className="axisX"/><div className="axisY"/><img alt={m.title} src={'/art/'+m.art+'-sprite.png'} style={{left:Math.max(12,Math.min(88,50+s.x/2))+"%",top:Math.max(15,Math.min(85,55-s.y/2))+"%",width:Math.max(20,Math.min(65,s.ukuran*.32))+"%"}}/></div>
 <div className="statRow">{stat.map(k=><span key={k}>{k} <b>{s[k]}</b></span>)}</div><p className="muted" aria-live="polite">{info}</p><div className="actions"><button type="button" className="primary" onClick={()=>run(m.event)} disabled={playing}><Play/>Uji skrip</button><button type="button" className="secondary" disabled={playing} onClick={()=>{ss({...initial,...cases?.[preset]});si("Panggung direset.")}}><RotateCcw/>Reset panggung</button></div><small>Pemicu uji: {evLabel[m.event]}.</small><div className="sprite-info"><img src={"/art/"+m.art+"-sprite.png"} alt=""/><div><small>Sprite</small><strong>{m.title}</strong></div></div></section>
}

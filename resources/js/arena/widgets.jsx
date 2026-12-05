import {useEffect,useRef,useState} from "react";
import {useLanguage} from "./arena-language";
import { X, Play, Flag, RotateCcw, KeyRound, Plus, RefreshCw, Download, Copy } from "lucide-react";
import { zipSync } from "fflate";
import {missions,initial,simulate} from "../lib/missions.mjs";
import { defaultMinutes, parseRoster } from "../lib/roster.mjs";
const entryStatus=r=>r.timedOut?"Waktu habis":r.finished?"Selesai":r.started?"Berjalan":"Belum mulai";
export const pad=n=>String(n).padStart(2,"0");
export function duration(ms){const s=Math.max(0,Math.floor(ms/1000));return [Math.floor(s/3600),Math.floor(s/60)%60,s%60].map(pad).join(":");}
export async function api(action,data={},key=""){
 const response=await fetch("/api/arena",{method:"POST",headers:{"Content-Type":"application/json",...(key?{"x-arena-key":key}:{})},body:JSON.stringify({action,...data})});
 let res;try{res=await response.json()}catch{throw Error("Server belum bisa dihubungi. Coba lagi.")}
 if(!response.ok)throw Error(res.error||"Permintaan gagal. Coba lagi.");return res;
}
export function Modal({title,close,children}){
 const {t}=useLanguage();
 const dlg=useRef(null);
 useEffect(()=>{const d=dlg.current;d.showModal();return()=>d.close()},[]);
 return <dialog ref={dlg} onCancel={e=>{e.preventDefault();close()}} onClick={e=>{if(e.target===dlg.current)close()}}><div className="dialogBody"><div className="sectionLine"><h2>{title}</h2><button className="iconBtn" onClick={close} aria-label={t("Tutup")}><X size={20}/></button></div>{children}</div></dialog>
}
export const evLabel={kanan:"panah kanan ditekan",atas:"panah atas ditekan",spasi:"spasi ditekan",bendera:"bendera hijau diklik"};
export function Stage({m,p}){
 const {t}=useLanguage();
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
 return <section className="stage-panel"><div className="stage-head"><h3>{t("Panggung")}</h3><div className="stage-controls"><button className="flag-run" aria-label={t("Klik bendera hijau")} title={t("Klik bendera hijau")} onClick={()=>run("bendera")}><Flag size={19} fill="currentColor"/></button><button className="stop-run" aria-label={t("Hentikan skrip")} title={t("Hentikan skrip")} disabled={!playing} onClick={stop}><span/></button></div></div>
 {cases&&<label className="scenario">{t("Kondisi uji")} <select value={preset} onChange={e=>setPreset(Number(e.target.value))}>{cases.map((c,i)=><option value={i} key={i}>{Object.entries(c)[0].join(" = ")}</option>)}</select></label>}<div className="stage" tabIndex={0} aria-label={t("Panggung simulasi")}><div className="axisX"/><div className="axisY"/><img alt={m.title} src={'/art/'+m.art+'-sprite.png'} style={{left:Math.max(12,Math.min(88,50+s.x/2))+"%",top:Math.max(15,Math.min(85,55-s.y/2))+"%",width:Math.max(20,Math.min(65,s.ukuran*.32))+"%"}}/></div>
 <div className="statRow">{stat.map(k=><span key={k}>{k} <b>{s[k]}</b></span>)}</div><p className="muted" aria-live="polite">{t(info)}</p><div className="actions"><button className="primary" onClick={()=>run(m.event)} disabled={playing}><Play/>{t("Uji skrip")}</button><button className="secondary" disabled={playing} onClick={()=>{ss({...initial,...cases?.[preset]});si("Panggung direset.")}}><RotateCcw/>{t("Reset panggung")}</button></div><small>{t("Pemicu uji:")} {t(evLabel[m.event])}.</small><div className="sprite-info"><img src={"/art/"+m.art+"-sprite.png"} alt=""/><div><small>Sprite</small><strong>{m.title}</strong></div></div></section>
}
const safeFileName=text=>String(text||"").trim().replace(/[^a-zA-Z0-9._-]+/g,"_").replace(/^_+|_+$/g,"")||"berkas";
function triggerBlobDownload(blob,filename){
 const u=URL.createObjectURL(blob);const a=document.createElement("a");a.href=u;a.download=filename;a.click();setTimeout(()=>URL.revokeObjectURL(u),5000);
}
async function fetchAdminSb3(code,id,key){
 const response=await fetch("/api/arena",{method:"POST",headers:{"Content-Type":"application/json","x-arena-key":key},body:JSON.stringify({action:"download",code,id})});
 if(!response.ok){let err;try{err=await response.json()}catch{}throw Error(err?.error||"Berkas .sb3 gagal diunduh.")}
 return new Uint8Array(await response.arrayBuffer());
}
export function Admin({exit}){
 const [key,sk]=useState(""),[rows,sr]=useState(null),[roster,setRoster]=useState(""),[minutes,setMinutes]=useState(String(defaultMinutes)),[err,se]=useState(""),[msg,sm]=useState(""),[busy,sb]=useState(false),[updated,su]=useState(0);
 const [selected,setSelected]=useState(null),[dlBusy,setDlBusy]=useState(false),[dlErr,setDlErr]=useState("");
 async function load(issue=false){
  sb(true);se("");sm("");
  try{
   if(issue)parseRoster(roster);
   const data=await api(issue?"issue":"list",issue?{roster,minutes:Number(minutes)}:{},key);
   sr(data.entries);su(data.now);
   if(issue){setRoster("");sm(data.added+" peserta berhasil didaftarkan.")}
  }catch(e){se(e.message)}finally{sb(false)}
 }
 async function downloadMission(r,id){
  setDlBusy(true);setDlErr("");
  try{
   const bytes=await fetchAdminSb3(r.code,id,key);
   const name=`${safeFileName(r.code)}-${pad(id+1)}-${safeFileName(missions[id].title)}.sb3`;
   triggerBlobDownload(new Blob([bytes],{type:"application/x.scratch.sb3"}),name);
  }catch(e){setDlErr(e.message)}finally{setDlBusy(false)}
 }
 async function downloadZip(targets,zipName){
  setDlBusy(true);setDlErr("");se("");
  try{
   const files={};
   for(const r of targets){
    const folder=targets.length>1?`${safeFileName(r.code)}-${safeFileName(r.name)}/`:"";
    for(const id of r.sb3Missions||[]){
     files[`${folder}${pad(id+1)}-${safeFileName(missions[id].title)}.sb3`]=await fetchAdminSb3(r.code,id,key);
    }
   }
   if(!Object.keys(files).length)throw Error("Belum ada berkas .sb3 yang tersimpan.");
   triggerBlobDownload(new Blob([zipSync(files)],{type:"application/zip"}),zipName);
  }catch(e){selected?setDlErr(e.message):se(e.message)}finally{setDlBusy(false)}
 }
 function csv(){const esc=v=>'"'+String(v??"").replace(/^[=+@\-]/,"'$&").replaceAll('"','""')+'"';
 const data=[["Nama","Kode","Status","Benar","Batas (menit)","Durasi",...missions.map(m=>m.title)],...rows.map(r=>[r.name,r.code,entryStatus(r),r.score,r.limitMinutes,r.finished?duration(r.finished-r.started):"",...missions.map((_,i)=>r.checks?(r.checks[i]?"Benar":"Belum benar"):"")])];
 triggerBlobDownload(new Blob(["\ufeff"+data.map(row=>row.map(esc).join(",")).join("\r\n")],{type:"text/csv;charset=utf-8"}),"hasil-debug-arena.csv")}
 const hasAnySb3=Boolean(rows?.some(r=>r.sb3Missions?.length));
 return <div className="content"><button className="back" onClick={exit}>‹ Kembali ke arena</button><div className="pageTitle"><span className="eyebrow"><KeyRound/> PANITIA</span><h1>Ruang panitia</h1></div>
 {rows===null?<form className="workPanel narrow" onSubmit={e=>{e.preventDefault();load()}}><h3>Masuk sebagai panitia</h3><p>Gunakan kunci panitia untuk membuat kode peserta dan melihat hasil lomba.</p><label>Kunci panitia<input autoFocus type="password" required value={key} onChange={e=>sk(e.target.value)}/></label><button className="primary" disabled={busy}>Masuk</button></form>:<>
 <div className="adminSummary">{[["Terdaftar",rows.length],["Sedang lomba",rows.filter(r=>r.started&&!r.finished).length],["Selesai",rows.filter(r=>r.finished).length]].map(([l,n])=><div key={l}><strong>{n}</strong><span>{l}</span></div>)}</div>
 <form className="workPanel" onSubmit={e=>{e.preventDefault();load(true)}}><h3>Daftarkan peserta sekaligus</h3><p>Salin dua kolom dari Excel atau Google Sheets. Letakkan nama di kolom pertama dan kode pilihan panitia di kolom kedua.</p><label>Nama dan kode peserta<textarea rows="5" value={roster} onChange={e=>setRoster(e.target.value)} required placeholder={"Nama peserta\tKode peserta\nUrian\tT1C01\nVania\tT1C02"}/></label><small>Bisa juga diketik satu peserta per baris, misalnya Urian;T1C01. Setiap kode harus unik.</small><label className="limitInput">Batas waktu untuk daftar ini (menit)<input type="number" required min="1" max="1440" step="1" value={minutes} onChange={e=>setMinutes(e.target.value)}/></label><button disabled={busy||!roster.trim()} className="primary"><Plus/>Daftarkan peserta</button></form>
 <div className="workPanel"><div className="sectionLine"><h3>Rekap peserta</h3><div className="actions"><button className="secondary" onClick={()=>load()} disabled={busy||dlBusy}><RefreshCw/>Perbarui</button><button className="secondary" disabled={!rows.length||dlBusy} onClick={csv}><Download/>Unduh CSV</button><button className="secondary" disabled={!hasAnySb3||busy||dlBusy} onClick={()=>downloadZip(rows.filter(r=>r.sb3Missions?.length),"semua-sb3-debug-arena.zip")}><Download/>{dlBusy&&!selected?"Mengunduh…":"Unduh semua .sb3 (.zip)"}</button></div></div>
 <p className="muted">Diurutkan berdasarkan jumlah benar, lalu waktu tercepat. Diperbarui pukul {new Date(updated).toLocaleTimeString("id-ID")}.</p>
 {rows.length===0?<p>Belum ada peserta. Buat kode di atas untuk memulai.</p>:<div className="tableScroll"><table><thead><tr>{["Peserta","Kode masuk","Status","Benar","Batas","Waktu pengerjaan","Misi belum benar","Berkas .sb3"].map(s=><th key={s}>{s}</th>)}</tr></thead><tbody>{rows.map(r=><tr key={r.code}><td>{r.name}</td><td><code>{r.code}</code> <button className="tinyBtn" aria-label={"Salin kode "+r.name} onClick={async()=>{try{await navigator.clipboard.writeText(r.code);sm("Kode "+r.name+" disalin.")}catch{sm("Salin kode yang tertera di tabel.")}}}><Copy size={15}/></button></td><td>{entryStatus(r)}</td><td>{r.finished?r.score+"/10":"—"}</td><td>{r.limitMinutes} menit</td><td>{r.started?duration((r.finished||updated)-r.started):"—"}</td><td>{r.checks?r.checks.map((c,i)=>c?null:i+1).filter(Boolean).join(", ")||"—":"—"}</td><td>{r.sb3Missions?.length?<button type="button" className="tinyBtn" disabled={dlBusy} onClick={()=>{setDlErr("");setSelected(r)}}><Download size={14}/> {r.sb3Missions.length} file</button>:"—"}</td></tr>)}</tbody></table></div>}</div></>}
 {selected&&<Modal title={`Berkas .sb3 · ${selected.name} (${selected.code})`} close={()=>{if(!dlBusy)setSelected(null)}}>
 <p>Pilih misi untuk mengunduh berkas <code>.sb3</code> terakhir peserta, atau unduh semua sekaligus dalam arsip ZIP.</p>
 <div className="resultsList">{missions.map(m=>{const has=selected.sb3Missions?.includes(m.id);const ok=selected.checks?.[m.id];return <div key={m.id} style={{alignItems:"center",gap:"12px"}}><span>{pad(m.id+1)} · {m.title} {selected.checks?<small className={ok?"yes":""}>({ok?"Benar":"Belum benar"})</small>:""}</span>{has?<button type="button" className="secondary" disabled={dlBusy} onClick={()=>downloadMission(selected,m.id)}><Download size={15}/>Unduh .sb3</button>:<span className="muted">—</span>}</div>})}</div>
 {dlErr&&<p className="error" role="alert">{dlErr}</p>}
 <div className="actions"><button type="button" className="primary" disabled={!selected.sb3Missions?.length||dlBusy} onClick={()=>downloadZip([selected],`${safeFileName(selected.code)}-${safeFileName(selected.name)}.zip`)}><Download/>{dlBusy?"Mengunduh…":"Unduh semua (.zip)"}</button><button type="button" className="secondary" disabled={dlBusy} onClick={()=>setSelected(null)}>Tutup</button></div>
 </Modal>}
 {err&&<p className="error" role="alert">{err}</p>}{msg&&<p className="success" role="status">{msg}</p>}</div>
}

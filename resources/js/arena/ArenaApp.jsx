import {useEffect,useRef,useState} from "react";
import { Gamepad2, Shield, BookOpen, Play, FlaskConical, Flag, Timer, Bug, Trophy, Check } from "lucide-react";
import {missions,fresh,practice} from "../lib/missions.mjs";
import {Admin,Modal,api,duration,pad} from "./widgets";
import {ScratchStudio,nativeSave} from "./scratch-studio";
import {judgePractice} from "../lib/judge-scratch.mjs";
import {LanguageProvider, useLanguage} from "./arena-language";
const scrollTop=()=>window.scrollTo({top:0,behavior:"instant"});
function Brand(){return <span className="brand"><span className="brandIcon"><Gamepad2 size={22} strokeWidth={2.4}/></span>DIGI<span className="brandTail">KIDZ</span></span>}
function Header({screen,home,guide,admin}){const {t}=useLanguage();return <header><div className="navWrap"><button className="brandBtn" onClick={home} aria-label={t("DIGIKIDZ Beranda")}><Brand/></button><nav><button className={screen!=="admin"?"active":""} onClick={home}><Gamepad2/>Arena</button><button onClick={guide}><BookOpen/>{t("Panduan")}</button></nav><button className={"adminBtn "+(screen==="admin"?"chosen":"")} onClick={admin}><Shield/>{t("Panitia")}</button></div></header>}
function Footer(){return <footer><Brand/><span>Scratch Debugging Challenge</span></footer>}
export default function App(){return <LanguageProvider><Arena/></LanguageProvider>}
function Arena(){
 const {locale,choose,t}=useLanguage();
 const [screen,screenTo]=useState("home"),[modal,sm]=useState(null),[code,sc]=useState(""),[entry,se]=useState(null),[candidate,setCandidate]=useState(null),[error,ser]=useState(""),[busy,sb]=useState(false),[idx,si]=useState(0),[program,sp]=useState(fresh(practice)),[status,ss]=useState(""),[clock,st]=useState(0),[demoMsg,sDemo]=useState("");
 const controller=useRef(null);
 const [nativeReady,setNativeReady]=useState(false);
 const row=useRef(null),dirty=useRef(null),queue=useRef(Promise.resolve()),delay=useRef(null),offset=useRef(0);
 function updateRow(r){row.current=r;se(r);offset.current=r.now-performance.now();st(r.now);if(r.finished){clearTimeout(delay.current);dirty.current=null;screenTo(current=>current==="race"?"result":current);}}
 useEffect(()=>{let live=true;const saved=localStorage.getItem("arena-code");if(saved){sc(saved);api("open",{code:saved}).then(r=>{if(live)updateRow(r)}).catch(e=>{if(live)ser(e.message)});}return()=>{live=false}},[]);
 useEffect(()=>{
  if(!entry?.started||entry.finished)return;
  let live=true,pending=false,lastTry=-Infinity;
  async function tick(force=false){
   const now=performance.now()+offset.current;st(now);
   if(pending||(!force && (now<entry.deadline||performance.now()-lastTry<3000)))return;
   pending=true;lastTry=performance.now();
   try{
    const r=await api("open",{code:entry.code});
    if(live && row.current?.code===r.code && !row.current?.finished && r.revision>=row.current.revision){
     if(r.finished){updateRow(r);sm(null);ser("");}
     else {offset.current=r.now-performance.now();st(r.now);}
    }
   }catch{if(live && now>=entry.deadline)ser("Waktu habis. Hasil akan tampil saat koneksi kembali.")}
   finally{pending=false;}
  }
  const resume=()=>{if(!document.hidden)tick(true)};
  const interval=setInterval(()=>tick(),250);
  window.addEventListener("online",resume);document.addEventListener("visibilitychange",resume);
  return()=>{live=false;clearInterval(interval);window.removeEventListener("online",resume);document.removeEventListener("visibilitychange",resume)};
 },[entry?.code,entry?.deadline,entry?.finished]);
 useEffect(()=>{function before(e){if(dirty.current){e.preventDefault();e.returnValue=""}}window.addEventListener("beforeunload",before);return()=>window.removeEventListener("beforeunload",before)},[]);
 function save(){
  clearTimeout(delay.current);
  const next=queue.current.catch(()=>{}).then(async()=>{
   let savedAny=false;
   while(dirty.current){const patch=dirty.current,r=row.current;savedAny=true;
    try{const data=patch.editor.program ? await api("save",{code:r.code,id:patch.id,revision:r.revision,program:patch.editor.program}) : await nativeSave(r.code,patch.id,r.revision,await patch.editor.snapshot());updateRow(data);if(dirty.current===patch)dirty.current=null;}
    catch(e){ss("Gagal menyimpan. Tekan Simpan untuk mencoba lagi.");throw e}
   }
   if(savedAny||row.current?.answers[idx])ss("Tersimpan");
  });queue.current=next;return next;
 }
 async function safeSave(){try{await save();ser("");return true}catch(e){ser(e.message);return false}}
 async function flushAndSave(){
  if(screen==="race")await controller.current?.flush?.();
  return safeSave();
 }
 async function go(s){
  if(busy)return;
  if(screen==="race"){
   sb(true);
   try{if(!(await flushAndSave()))return;}
   finally{sb(false);}
  }
  screenTo(s);sm(null);ser("");scrollTop();
 }
 function popup(s){ser("");if(s==="join")setCandidate(null);sm(s)}
 function openMission(i,r=row.current){si(i);sp(r?.answers[i]||fresh(missions[i]));ss(r?.answers[i]?"Tersimpan":"Belum diedit");sDemo("");}
 async function checkCode(){
  sb(true);ser("");
  try{const r=await api("open",{code});setCandidate(r)}
  catch(e){ser(e.message)}finally{sb(false)}
 }
 async function prepare(){
  sb(true);ser("");
  try{
   const r=await api("open",{code:candidate.code});
   updateRow(r);openMission(Math.max(0,missions.findIndex(m=>!r.answers[m.id])),r);
   setNativeReady(false);
   if(r.started)localStorage.setItem("arena-code",r.code);
   screenTo(r.finished?"result":r.started?"race":"prepare");sm(null);scrollTop();
  }catch(e){ser(e.message)}finally{sb(false)}
 }
 async function start(){
  if(!nativeReady || !controller.current || busy || screen!=="prepare")return;
  sb(true);ser("");
  try{
   const r=await api("start",{code:entry.code});localStorage.setItem("arena-code",r.code);
   updateRow(r);screenTo(r.finished?"result":"race");scrollTop();
  }catch(e){ser(e.message)}finally{sb(false)}
 }
 function enter(){if(entry?.started){if(entry.finished)screenTo("result");else{openMission(Math.max(0,missions.findIndex(m=>!entry.answers[m.id])));screenTo("race")}sm(null);scrollTop()}else popup("join")}
 function demo(){setNativeReady(false);sp(fresh(practice));sDemo("");screenTo("demo");sm(null);scrollTop()}
 function edit(editor){if(screen==="race" && (row.current.finished || performance.now()+offset.current>=row.current.deadline))return;sDemo("");if(screen==="race"){dirty.current={id:idx,editor};ss("Menyimpan…");clearTimeout(delay.current);delay.current=setTimeout(()=>safeSave(),Math.min(300,Math.max(0,row.current.deadline-(performance.now()+offset.current)-1000)))}}
 async function switchMission(i){
  if(busy||i===idx)return;
  sb(true);ser("");
  try{if(await flushAndSave())openMission(i);}
  finally{sb(false);}
 }
 async function commitAndSave(){
  if(busy)return;
  sb(true);ser("");
  try{await flushAndSave();}
  finally{sb(false);}
 }
 async function finish(){sb(true);ser("");try{if(screen==="race")await controller.current?.flush?.();await save();const r=await api("finish",{code:row.current.code,revision:row.current.revision});updateRow(r);screenTo("result");sm(null);scrollTop()}catch(e){ser(e.message)}finally{sb(false)}}
 const waitingResult=screen==="race" && entry && !entry.finished && clock>=entry.deadline;
 const preparing=screen==="prepare";
 const mission=screen==="demo"?practice:missions[idx];
 const active={...mission,title:t(mission.title),goal:t(mission.goal)};
 return <><Header screen={screen} home={()=>go("home")} guide={()=>popup("guide")} admin={()=>go("admin")}/>
 {screen==="home"&&<main className="content home">
 <section className="hero"><div className="heroArt" aria-hidden="true"/><div className="heroCopy"><span className="heroTag"><span className="pixelDot"/> SCRATCH DEBUGGING CHALLENGE</span><h1>DEBUG <em>ARENA</em></h1><p>{t("Temukan bug, perbaiki blok Scratch, dan tuntaskan 10 misi coding di arena DIGIKIDZ.")}</p><div className="languageChoices" role="group" aria-label={locale==="en"?"Language":"Bahasa"}>{[["en","English"],["id","Bahasa Indonesia"]].map(([value,label])=><button key={value} type="button" lang={value} aria-pressed={locale===value} onClick={()=>choose(value)}>{label}</button>)}</div><div className="actions"><button className="primary launch" onClick={enter}><Play fill="currentColor"/>{entry?.finished?t("Lihat hasil"):entry?.started?t("Lanjutkan lomba"):t("Mulai lomba")}</button><button className="secondary trial" onClick={demo}><FlaskConical/>{t("Coba latihan")}</button></div></div></section>
 </main>}
 {screen==="admin"&&<Admin exit={()=>go("home")}/>}
 {waitingResult&&<main className="content"><div className="workPanel result"><h1>{t("Waktu habis")}</h1><p>{t("Jawaban yang tersimpan hingga batas waktu dihitung. Mengambil hasil dari server…")}</p></div></main>}
 {(preparing||screen==="demo"||(screen==="race"&&!waitingResult))&&<main className="content studio-page"><button className="back" onClick={()=>go("home")}>{t("‹ Kembali ke arena")}</button><div className="sectionLine editorHead"><div><span className="eyebrow"><Bug/>{preparing?t("PERSIAPAN LOMBA"):screen==="demo"?t("LATIHAN BEBAS"):t("MISI ")+pad(idx+1)+" / 10"}</span><h1>{preparing?t("Siapkan editor"):active.title}</h1></div>{screen==="race"&&<span className={"clock"+(entry.deadline-clock<=60000?" urgent":"")}><Timer/>{t("Sisa waktu")} {duration(Math.ceil((entry.deadline-clock)/1000)*1000)}</span>}</div>
 {screen==="race"&&<div className="missionNav" aria-label={t("Pilih misi")}>{missions.map((m,i)=><button aria-label={t("Misi ")+(i+1)} aria-pressed={idx===i} key={i} disabled={busy} onClick={()=>switchMission(i)}>{pad(i+1)} {entry.answers[i]&&<Check size={12}/>}</button>)}</div>}
 {preparing?<div className="prepare-action"><p>{nativeReady?t("Editor siap."):t("Menyiapkan misi pertama.")} {t("Timer {minutes} menit mulai saat kamu menekan tombol di bawah.").replace("{minutes}",entry.limitMinutes)}</p><button className="primary" disabled={!nativeReady||busy} onClick={start}><Play/>{busy?t("Memulai…"):t("Mulai timer dan kerjakan")}</button></div>:<div className="brief"><Flag/><div><b>{t("Target misi")}</b><p>{active.goal}</p></div></div>}<ScratchStudio key={(screen==="demo"?"demo":"lomba")+active.id} locked={preparing} mission={active} program={program} code={entry?.code} status={screen==="demo"?t("Mode latihan"):status} edit={edit} controller={controller} onReady={setNativeReady}/>
 {screen==="race"&&entry.answers[idx]?.note&&<p className="notice">{t(entry.answers[idx].note)}</p>}
 {!preparing&&<div className="workBar">{screen==="demo"?<><button className="secondary" disabled={!nativeReady} onClick={()=>{const result=judgePractice(controller.current.getProject());sDemo(result.ok?"Benar! Robot maju 15 langkah ke kanan.":result.note||"Belum tepat. Periksa pemicu, arah, dan jarak gerak robot.")}}>{t("Cek latihan")}</button><button className="primary" onClick={enter}><Play/>{t("Masuk lomba")}</button></>:<><button className="secondary" disabled={busy} onClick={commitAndSave}>{t("Simpan")}</button>{idx<9&&<button className="primary" disabled={busy} onClick={()=>switchMission(idx+1)}>{t("Misi berikutnya")}</button>}<button className={idx===9?"primary":"textBtn"} disabled={busy} onClick={()=>popup("finish")}><Flag/>{t("Selesai lomba")}</button></>}</div>}
 {demoMsg&&<p className="notice" aria-live="polite">{t(demoMsg)}</p>}
 </main>}
 {screen==="result"&&entry?.finished&&<main className="content"><div className="workPanel result"><span className="trophy"><Trophy size={42}/></span><span className="eyebrow">{t("HASIL LOMBA")}</span><h1>{entry.timedOut?t("Waktu habis"):t("Lomba selesai!")}</h1><p>{entry.name}, {entry.timedOut?t("jawaban terakhir yang tersimpan sudah dinilai otomatis."):t("jawabanmu sudah tercatat.")}</p><div className="resultStats"><div><b>{entry.score}/10</b><small>{t("Misi benar")}</small></div><div><b>{duration(entry.finished-entry.started)}</b><small>{t("Total waktu")}</small></div></div><div className="resultsList">{missions.map((m,i)=><div key={i}><span>{pad(i+1)} · {t(m.title)}</span><b className={entry.checks[i]?"yes":""}>{entry.checks[i]?t("Benar"):t("Belum benar")}</b></div>)}</div><button className="secondary" onClick={()=>{localStorage.removeItem("arena-code");se(null);row.current=null;sc("");go("home")}}>{t("Keluar dari sesi peserta")}</button></div></main>}
 {error&&!modal&&<div className="content error" role="alert">{t(error)}</div>}<Footer/>
 {modal==="guide"&&<Modal title={t("Panduan lomba")} close={()=>sm(null)}><ol className="guideList"><li><b>{t("Coba latihan")}</b><p>{t("Seret balok dari palet kiri ke area skrip, lalu uji di panggung. Gunakan bendera hijau atau tombol yang diminta oleh misi. Waktu latihan bebas.")}</p></li><li><b>{t("Masuk dengan kode peserta")}</b><p>{t("Gunakan kode dari panitia. Periksa nama dan batas waktumu sebelum menyiapkan editor. Setelah editor siap, tekan Mulai timer dan kerjakan. Hitung mundur tetap berjalan saat halaman ditutup.")}</p></li><li><b>{t("Perbaiki 10 misi")}</b><p>{t("Baca target, ubah blok, lalu uji skrip. Jawaban tersimpan otomatis dan misi boleh dikerjakan dalam urutan apa pun.")}</p></li><li><b>{t("Kumpulkan hasil")}</b><p>{t("Kumpulkan lebih awal untuk mencatat durasi aktualmu. Saat waktu habis, sistem menilai jawaban tersimpan secara otomatis. Jumlah benar menentukan peringkat, lalu waktu tercepat jika skor sama.")}</p></li></ol><button className="primary" onClick={()=>sm(null)}>{t("Mengerti")}</button></Modal>}
 {modal==="join"&&<Modal title={candidate?t("Konfirmasi peserta"):t("Masuk ke arena")} close={()=>{if(!busy)sm(null)}}><form onSubmit={e=>{e.preventDefault();candidate?prepare():checkCode()}}>
 {candidate?<><div className="participantInfo"><strong>{candidate.name}</strong><code>{candidate.code}</code></div><p>{t("Batas waktu")} <b>{candidate.limitMinutes} {t("menit")}</b>. {candidate.finished?t("Hasil lombamu sudah tersedia."):candidate.started?t("Timer sudah berjalan sejak pertama kali kamu masuk lomba."):t("Siapkan editor terlebih dahulu. Setelah blok siap, kamu bisa memulai timer. Waktu terus berjalan meski halaman ditutup.")} {!candidate.finished&&t("Saat waktu habis, jawaban yang tersimpan dinilai otomatis.")}</p></>:<><p>{t("Masukkan kode dari panitia untuk memeriksa nama dan batas waktumu.")}</p><label>{t("Kode peserta")}<input autoFocus autoComplete="off" spellCheck="false" required value={code} onChange={e=>sc(e.target.value.toUpperCase())} placeholder={t("Misalnya T1C01")}/></label></>}
 {error&&<p className="error" role="alert">{t(error)}</p>}<div className="actions"><button className="primary" disabled={busy||!code.trim()}><Play/>{busy?t("Memuat…"):!candidate?t("Periksa kode"):candidate.finished?t("Lihat hasil"):candidate.started?t("Lanjutkan lomba"):t("Siapkan editor")}</button>{candidate&&<button type="button" className="secondary" disabled={busy} onClick={()=>{setCandidate(null);ser("")}}>{t("Ganti kode")}</button>}</div></form></Modal>}
 {modal==="finish"&&screen==="race"&&!waitingResult&&<Modal title={t("Kumpulkan jawaban?")} close={()=>{if(!busy)sm(null)}}><p>{new Set([...Object.keys(entry.answers),...(dirty.current?[String(idx)]:[])]).size} {t("dari 10 misi sudah diedit. Setelah dikumpulkan, timer berhenti dan jawaban terkunci.")}</p>{error&&<p className="error" role="alert">{t(error)}</p>}<div className="actions"><button className="primary" disabled={busy} onClick={finish}>{t("Ya, kumpulkan")}</button><button className="secondary" disabled={busy} onClick={()=>sm(null)}>{t("Kembali")}</button></div></Modal>}
 </>
}

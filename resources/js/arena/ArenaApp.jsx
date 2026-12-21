import {Suspense,lazy,useEffect,useRef,useState} from "react";
import { Gamepad2, Shield, BookOpen, Play, FlaskConical, Flag, Timer, Bug, Trophy, Check, Save, ArrowRight } from "lucide-react";
import {missions as competitionMissions,fresh,practice} from "../lib/missions.mjs";
import {Modal,SaveStatusBadge,api,duration,pad} from "./widgets";
import {ScratchStudio,nativeSave} from "./scratch-studio";
import {PrepareWorkspacePreview,SpotlightTour} from "./PrepareTour";
import {judgePractice} from "../lib/judge-scratch.mjs";
const AdminPanel=lazy(()=>import("./AdminPanel"));
const FileTrackArena=lazy(()=>import("./FileTrackArena"));
const isFileTrack=r=>Boolean(r?.track)&&r.track!=="scratch";
const scratchLanguageKey="arena-scratch-language";
const guideCopy={
 id:{
  title:"Panduan lomba",
  steps:[
   ["Coba latihan","Seret balok dari palet kiri ke area skrip, lalu uji di panggung. Gunakan bendera hijau atau tombol yang diminta oleh misi. Waktu latihan bebas."],
   ["Masuk dengan kode peserta","Gunakan kode dari panitia. Periksa nama dan batas waktumu sebelum menyiapkan editor. Setelah editor siap, tekan Mulai timer dan kerjakan. Hitung mundur tetap berjalan saat halaman ditutup."],
   ["Perbaiki 10 misi","Baca target, ubah blok, lalu uji skrip. Jawaban tersimpan otomatis dan misi dikerjakan berurutan. Setelah menekan Misi berikutnya, misi sebelumnya terkunci dan tidak bisa dibuka lagi."],
   ["Kumpulkan hasil","Kumpulkan lebih awal untuk mencatat durasi aktualmu. Saat waktu habis, sistem menilai jawaban tersimpan secara otomatis. Jumlah benar menentukan peringkat, lalu waktu tercepat jika skor sama."]
  ],
  ack:"Mengerti"
 },
 en:{
  title:"Competition guide",
  steps:[
   ["Try practice","Drag blocks from the left palette into the scripts area and test them on the stage. Use the green flag or the key named in the mission. Practice is untimed."],
   ["Enter your participant code","Use the code from the organizers. Check your name and time limit before opening the editor. When it is ready, select Start timer and begin. The countdown continues if you close the page."],
   ["Debug 10 missions","Read each goal, edit the blocks, and test your script. Answers save automatically. Missions go in order. Once you select Next mission, the previous one is locked and cannot be reopened."],
   ["Submit your answers","Submit early to record your finish time. When time runs out, your saved answers are graded automatically. Rankings use the number of correct answers, then the fastest time to break ties."]
  ],
  ack:"Got it"
 }
};
function readScratchLocale(){
 try{const saved=localStorage.getItem(scratchLanguageKey);return saved||"id";}catch{return "id";}
}
const scrollTop=()=>window.scrollTo({top:0,behavior:"instant"});
function Brand(){return <span className="brand"><img src="/art/brand/logo-white.webp" alt="DIGIKIDZ" className="brandLogo"/><span className="brandArenaTag">Debug Arena</span></span>}
function Header({screen,home,guide,admin}){return <header><div className="navWrap"><button type="button" className="brandBtn" onClick={home} aria-label="DIGIKIDZ Beranda"><Brand/></button><nav><button type="button" className={screen!=="admin"?"active":""} onClick={home}><Gamepad2/>Arena</button><button type="button" onClick={guide}><BookOpen/>Panduan</button></nav><button type="button" className={"adminBtn "+(screen==="admin"?"chosen":"")} onClick={admin}><Shield/>Panitia</button></div></header>}
function Footer(){return <footer><Brand/><span>Scratch Debugging Challenge · Since 2001</span></footer>}
function RaceClock({deadline,offsetRef}){
 const [seconds,setSeconds]=useState(()=>Math.max(0,Math.ceil((deadline-(performance.now()+offsetRef.current))/1000)));
 useEffect(()=>{
  const update=()=>{
   const next=Math.max(0,Math.ceil((deadline-(performance.now()+offsetRef.current))/1000));
   setSeconds(prev=>prev===next?prev:next);
  };
  update();
  const id=setInterval(update,250);
  return()=>clearInterval(id);
 },[deadline,offsetRef]);
 return <span className={"clock"+(seconds<=60?" urgent":"")}><Timer size={18}/><span className="clock-label">Sisa waktu</span><strong className="clock-time">{duration(seconds*1000)}</strong></span>;
}
const heroTracks=[
 {id:"scratch",label:"Scratch",tag:"SCRATCH DEBUGGING CHALLENGE",copy:"Temukan bug, perbaiki blok Scratch, dan tuntaskan 10 misi coding di arena resmi DIGIKIDZ."},
 {id:"construct",label:"Construct 3",tag:"CONSTRUCT 3 DEBUGGING CHALLENGE",copy:"Temukan bug di event sheet dan perilaku objek Construct 3, perbaiki, dan tuntaskan 10 misi layout dalam satu proyek di arena resmi DIGIKIDZ."},
 {id:"roblox",label:"Roblox Studio",tag:"ROBLOX STUDIO DEBUGGING CHALLENGE",copy:"Temukan bug di script Luau Roblox Studio, perbaiki kodenya, dan tuntaskan 10 rumah misi dalam satu peta di arena resmi DIGIKIDZ."}
];
function HeroTrackPicker({value,onChange}){
 return <div className="scratchLangRow heroTrackRow">
  <span className="scratchLangLabel">Track lomba</span>
  <div className="languageChoices" role="group" aria-label="Pilih track lomba">
   {heroTracks.map(t=><button key={t.id} type="button" aria-pressed={value===t.id} onClick={()=>onChange(t.id)}>{t.label}</button>)}
  </div>
 </div>;
}
function HeroBackdrop({track}){
 if(track==="construct")return <div className="heroScratchBg heroConstructBg">
  <div className="scratchMockStack scratchMockA cmSheet">
   <span className="cmRow"><span className="cmCond">⚑ System · On start of layout</span><span className="cmAct">Set <b>skor</b> to <b>0</b></span></span>
   <span className="cmRow"><span className="cmCond">Keyboard · On <b>Space</b> pressed</span><span className="cmAct">Add <b>5</b> to <b>skor</b></span></span>
   <span className="cmRow cmSub"><span className="cmCond">System · Repeat <b>4</b> times</span><span className="cmAct">Add <b>10</b> to <b>jarak</b></span></span>
  </div>
  <div className="scratchMockStack scratchMockB cmSheet">
   <span className="cmRow"><span className="cmCond">System · <b>skor</b> &gt; <b>9</b></span><span className="cmAct">Set <b>level</b> to <b>2</b></span></span>
   <span className="cmRow"><span className="cmCond">System · Else</span><span className="cmAct">Subtract <b>1</b> from <b>nyawa</b></span></span>
  </div>
 </div>;
 if(track==="roblox")return <div className="heroScratchBg heroRobloxBg">
  <div className="scratchMockStack scratchMockA rmCode">
   <span className="rmBar"><i/><i/><i/>Mission</span>
   <code><em>local function</em> <u>addCoins</u>(current, amount)</code>
   <code>{"  "}<em>return</em> current <s>+</s> amount</code>
   <code><em>end</em></code>
  </div>
  <div className="scratchMockStack scratchMockB rmCode">
   <span className="rmBar"><i/><i/><i/>Mission</span>
   <code><em>if</em> health <s>&gt;</s> <var>0</var> <em>then</em></code>
   <code>{"  "}<em>return</em> <var>true</var></code>
   <code><em>end</em></code>
  </div>
 </div>;
 return <div className="heroScratchBg">
    <div className="scratchMockStack scratchMockA">
     <span className="smBlock smHat">ketika ⚑ diklik</span>
     <span className="smBlock smControl">ulangi <b>4</b></span>
     <span className="smBlock smMotion">ubah x sebesar <b>10</b></span>
     <span className="smBlock smVar">ubah skor <b>+5</b></span>
    </div>
    <div className="scratchMockStack scratchMockB">
     <span className="smBlock smLooks">atur ukuran <b>100%</b></span>
     <span className="smBlock smOp">skor &gt; <b>9</b></span>
     <span className="smBlock smMotion">ubah y sebesar <b>20</b></span>
    </div>
   </div>;
}
function ScratchLanguagePicker({value,onChange,className=""}){
 return <div className={"scratchLangRow "+className}>
  <span className="scratchLangLabel">Bahasa Scratch</span>
  <div className="languageChoices" role="group" aria-label="Bahasa editor Scratch">
   {[["id","Bahasa Indonesia"],["en","English"]].map(([code,label])=><button key={code} type="button" lang={code} aria-pressed={value===code} onClick={()=>onChange(code)}>{label}</button>)}
  </div>
 </div>;
}
export default function App(){
 const [screen,screenTo]=useState("home"),[modal,sm]=useState(null),[code,sc]=useState(""),[entry,se]=useState(null),[candidate,setCandidate]=useState(null),[error,ser]=useState(""),[busy,sb]=useState(false),[idx,si]=useState(0),[program,sp]=useState(fresh(practice)),[status,ss]=useState(""),[deadlineReached,setDeadlineReached]=useState(false),[demoMsg,sDemo]=useState("");
 const [scratchLocale,setScratchLocale]=useState(readScratchLocale);
 const [guideLocale,setGuideLocale]=useState("id");
 const [heroTrack,setHeroTrack]=useState("scratch");
 const controller=useRef(null);
 const [nativeReady,setNativeReady]=useState(false);
 const [tutorialDone,setTutorialDone]=useState(false);
 const row=useRef(null),dirty=useRef(null),queue=useRef(Promise.resolve()),delay=useRef(null),offset=useRef(0),idxRef=useRef(0);
 idxRef.current=idx;
 const missions=entry?.practiceMissions||competitionMissions;
 function changeScratchLocale(value){
  if(typeof value!=="string"||!value)return;
  setScratchLocale(value);
  try{localStorage.setItem(scratchLanguageKey,value);}catch{}
 }
 function updateRow(r){
  row.current=r;se(r);offset.current=r.now-performance.now();
  setDeadlineReached(Boolean(!r.finished&&r.deadline!==null&&r.now>=r.deadline));
  if(r.finished){clearTimeout(delay.current);dirty.current=null;screenTo(current=>current==="race"||current==="file"?"result":current);}
 }
 useEffect(()=>{let live=true;const saved=localStorage.getItem("arena-code");if(saved){sc(saved);api("open",{code:saved}).then(r=>{if(live)updateRow(r)}).catch(e=>{if(live)ser(e.message)});}return()=>{live=false}},[]);
 useEffect(()=>{
  if(!entry?.started||entry.finished)return;
  let live=true,pending=false,lastTry=-Infinity;
  async function tick(force=false){
   const now=performance.now()+offset.current;
   if(now>=entry.deadline)setDeadlineReached(true);
   if(pending||(!force && (now<entry.deadline||performance.now()-lastTry<3000)))return;
   pending=true;lastTry=performance.now();
   try{
    const r=await api("open",{code:entry.code});
    if(live && row.current?.code===r.code && !row.current?.finished && r.revision>=row.current.revision){
     if(r.finished){updateRow(r);sm(null);ser("");}
     else {offset.current=r.now-performance.now();}
    }
   }catch{if(live && now>=entry.deadline)ser("Waktu habis. Hasil akan tampil saat koneksi kembali.")}
   finally{pending=false;}
  }
  const resume=()=>{if(!document.hidden)tick(true)};
  const interval=setInterval(()=>tick(),500);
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
   if(savedAny||row.current?.answers[idxRef.current])ss("Tersimpan");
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
 function openMission(i,r=row.current){si(i);idxRef.current=i;sp(r?.answers[i]||fresh((r?.practiceMissions||competitionMissions)[i]));ss(r?.answers[i]?"Tersimpan":"Belum diedit");sDemo("");}
 async function checkCode(){
  sb(true);ser("");
  try{const r=await api("open",{code});setCandidate(r)}
  catch(e){ser(e.message)}finally{sb(false)}
 }
 async function prepare(){
  sb(true);ser("");
  try{
   const r=await api("open",{code:candidate.code});
   if(isFileTrack(r)){
    updateRow(r);
    if(r.started)localStorage.setItem("arena-code",r.code);
    screenTo(r.finished?"result":"file");sm(null);scrollTop();
    return;
   }
   updateRow(r);openMission(r.currentMission||0,r);
   setNativeReady(false);
   setTutorialDone(false);
   if(r.started)localStorage.setItem("arena-code",r.code);
   screenTo(r.finished?"result":r.started?"race":"prepare");sm(null);scrollTop();
  }catch(e){ser(e.message)}finally{sb(false)}
 }
 async function start(){
  if(!nativeReady || !tutorialDone || !controller.current || busy || screen!=="prepare")return;
  sb(true);ser("");
  try{
   const r=await api("start",{code:entry.code});localStorage.setItem("arena-code",r.code);
   updateRow(r);screenTo(r.finished?"result":"race");scrollTop();
  }catch(e){ser(e.message)}finally{sb(false)}
 }
 function enter(){if(isFileTrack(entry)&&entry.started){screenTo(entry.finished?"result":"file");sm(null);scrollTop();return}if(entry?.started){if(entry.finished)screenTo("result");else{openMission(entry.currentMission||0);screenTo("race")}sm(null);scrollTop()}else popup("join")}
 function demo(){setNativeReady(false);sp(fresh(practice));sDemo("");screenTo("demo");sm(null);scrollTop()}
 function edit(editor){
  if(screen==="race" && (row.current.finished || performance.now()+offset.current>=row.current.deadline))return;
  sDemo("");
  if(screen==="race"){
   dirty.current={id:idx,editor};ss("Menyimpan…");clearTimeout(delay.current);
   const wait=editor.program?300:900;
   delay.current=setTimeout(()=>safeSave(),Math.min(wait,Math.max(0,row.current.deadline-(performance.now()+offset.current)-1000)));
  }
 }
 async function advanceMission(){
  if(busy)return;
  sb(true);ser("");
  try{
   if(await flushAndSave()){
    const r=await api("advance",{code:row.current.code,revision:row.current.revision});
    updateRow(r);sm(null);
    if(!r.finished)openMission(r.currentMission);
    scrollTop();
   }
  }catch(e){ser(e.message)}
  finally{sb(false);}
 }
 async function commitAndSave(){
  if(busy||(screen==="race"&&!dirty.current&&!controller.current))return;
  sb(true);ser("");ss("Menyimpan…");
  try{
   if(screen==="race")await controller.current?.flush?.();
   if(screen==="race"&&!dirty.current&&controller.current){
    const editor=controller.current.getProgram?{program:controller.current.getProgram()}:controller.current;
    dirty.current={id:idxRef.current,editor};
   }
   await safeSave();
  }finally{sb(false);}
 }
 async function finish(){sb(true);ser("");try{if(screen==="race")await controller.current?.flush?.();await save();const r=await api("finish",{code:row.current.code,revision:row.current.revision});updateRow(r);screenTo("result");sm(null);scrollTop()}catch(e){ser(e.message)}finally{sb(false)}}
 async function finishFileTrack(){
  const r=await api("finish",{code:row.current.code,revision:row.current.revision});
  updateRow(r);screenTo("result");sm(null);scrollTop();
 }
 const waitingResult=(screen==="race"||screen==="file") && entry && !entry.finished && deadlineReached;
 const preparing=screen==="prepare";
 const resultMissions=entry?.trackInfo?.missions||missions;
 const mission=screen==="demo"?practice:missions[idx];
 const isScratchEn=scratchLocale==="en";
 const primaryTitle=isScratchEn?mission.titleEn:mission.title;
 const secondaryTitle=isScratchEn?mission.title:mission.titleEn;
 const primaryGoal=isScratchEn?mission.goalEn:mission.goal;
 const secondaryGoal=isScratchEn?mission.goal:mission.goalEn;
 const guide=guideCopy[guideLocale];
 const activeHero=heroTracks.find(t=>t.id===heroTrack)||heroTracks[0];
 return <><Header screen={screen} home={()=>go("home")} guide={()=>popup("guide")} admin={()=>go("admin")}/>
 {screen==="home"&&<main className="content home">
 <section className="hero">
  <div className="heroCopy">
   <span className="heroTag"><span className="pixelDot"/> {activeHero.tag}</span>
   <h1>DEBUG <em>ARENA</em></h1>
   <p>{activeHero.copy}</p>
   <HeroTrackPicker value={heroTrack} onChange={setHeroTrack}/>
   <div className={"heroCollapse"+(heroTrack==="scratch"?"":" off")} aria-hidden={heroTrack!=="scratch"} inert={heroTrack!=="scratch"||undefined}><div><ScratchLanguagePicker value={scratchLocale} onChange={changeScratchLocale}/></div></div>
   <div className="actions">
    <button type="button" className="primary launch" onClick={enter}><Play fill="currentColor"/>{entry?.finished?"Lihat ucapan":entry?.started?"Lanjutkan lomba":"Mulai lomba"}</button>
    <button type="button" className={"secondary trial"+(heroTrack==="scratch"?"":" off")} disabled={heroTrack!=="scratch"} tabIndex={heroTrack==="scratch"?undefined:-1} aria-hidden={heroTrack!=="scratch"} onClick={demo}><FlaskConical/>Coba latihan</button>
   </div>
  </div>
  <div className="heroStage" aria-hidden="true">
   <HeroBackdrop key={heroTrack} track={heroTrack}/>
   <span className="heroOrbit heroOrbitA"/>
   <span className="heroOrbit heroOrbitB"/>
   <img src="/art/brand/planet-kuning.webp" alt="" className="heroPlanet"/>
   <img src="/art/brand/satelit.webp" alt="" className="heroSatelit"/>
   <img src="/art/brand/kibo-star.webp" alt="" className="heroKibo"/>
   <img src="/art/brand/star.webp" alt="" className="heroStar heroStarA"/>
   <img src="/art/brand/star.webp" alt="" className="heroStar heroStarB"/>
   <img src="/art/brand/jeno-planet.webp" alt="" className="heroMascotJeno"/>
   <img src="/art/brand/digi-rocket.webp" alt="" className="heroMascotRocket"/>
   <img src="/art/brand/tobi.webp" alt="" className="heroMascotTobi"/>
   <img src="/art/brand/puzzle.webp" alt="" className="heroPuzzle"/>
  </div>
 </section>
 </main>}
 {screen==="admin"&&<Suspense fallback={<div className="content"><p className="muted">Memuat ruang panitia…</p></div>}><AdminPanel exit={()=>go("home")}/></Suspense>}
 {waitingResult&&<main className="content"><div className="workPanel result"><h1>Waktu habis</h1><p>Jawaban yang tersimpan hingga batas waktu dihitung. Mengambil hasil dari server…</p></div></main>}
 {screen==="file"&&!waitingResult&&entry?.trackInfo&&<Suspense fallback={<div className="content"><p className="muted">Memuat arena…</p></div>}><FileTrackArena entry={entry} clock={entry.started!==null&&<RaceClock deadline={entry.deadline} offsetRef={offset}/>} onEntry={updateRow} onFinish={finishFileTrack} onLeave={()=>go("home")}/></Suspense>}
 {(preparing||screen==="demo"||(screen==="race"&&!waitingResult))&&<main className="content studio-page"><button type="button" className="back" onClick={()=>go("home")}>‹ Kembali ke arena</button><div className="sectionLine editorHead"><div><span className="eyebrow"><Bug/>{preparing?"PERSIAPAN LOMBA":screen==="demo"?"LATIHAN BEBAS":"MISI "+pad(idx+1)+" / "+missions.length}</span><h1>{preparing?"Siapkan editor":<>{primaryTitle}<span className="titleSub" lang={isScratchEn?"id":"en"}> ({secondaryTitle})</span></>}</h1></div>{screen==="race"&&<RaceClock deadline={entry.deadline} offsetRef={offset}/>}</div>
 {screen==="race"&&<div className="missionNav" aria-label="Pilih misi">{missions.map((m,i)=><button type="button" aria-label={"Misi "+(i+1)} aria-pressed={idx===i} aria-current={idx===i?"step":undefined} key={i} disabled title={i<idx?"Sudah dilewati":i>idx?"Belum dibuka":"Misi aktif"} className={i<idx?"done":i>idx?"ahead":""}>{pad(i+1)} {i<idx&&<Check size={12}/>}</button>)}</div>}
 {preparing&&<div className="prepare-action" data-tour="start"><p>{!tutorialDone?"Ikuti panduan cara pengerjaan terlebih dahulu sebelum memulai lomba.":nativeReady?"Editor siap.":"Menyiapkan editor Scratch…"} Timer {entry.limitMinutes} menit mulai saat kamu menekan tombol di bawah.</p><div className="actions"><button type="button" className="primary" disabled={!nativeReady||!tutorialDone||busy} onClick={start}><Play/>{busy?"Memulai…":"Mulai timer dan kerjakan"}</button>{tutorialDone&&<button type="button" className="secondary" disabled={busy} onClick={()=>setTutorialDone(false)}>Lihat ulang tutorial</button>}</div></div>}
 {preparing?<PrepareWorkspacePreview limitMinutes={entry.limitMinutes}><ScratchStudio key="prepare-practice" locked={false} mission={practice} program={fresh(practice)} code={entry?.code} status="Mode tutorial (contoh latihan)" edit={edit} controller={controller} onReady={setNativeReady} scratchLocale={scratchLocale} onScratchLocaleChange={changeScratchLocale}/></PrepareWorkspacePreview>:<div className="studioLayout"><div className="studioMain"><ScratchStudio key={(screen==="demo"?"demo":"lomba")+mission.id} locked={false} mission={mission} program={program} code={entry?.code} forceLight={screen!=="demo"&&entry?.mode==="latihan"} status={screen==="demo"?"Mode latihan":status} edit={edit} controller={controller} onReady={setNativeReady} scratchLocale={scratchLocale} onScratchLocaleChange={changeScratchLocale}/></div><aside className="studioAside" aria-label="Soal misi"><div className="brief"><Flag/><div><b>Target misi</b><p className="briefPrimary" lang={isScratchEn?"en":"id"}>{primaryGoal}</p><p className="briefSub" lang={isScratchEn?"id":"en"}><span className="briefBadge">{isScratchEn?"Indonesia":"English"}</span>{secondaryGoal}</p></div></div></aside></div>}
 {preparing&&<SpotlightTour active={!tutorialDone} onComplete={()=>setTutorialDone(true)}/>}
 {screen==="race"&&entry.answers[idx]?.note&&<p className="notice">{entry.answers[idx].note}</p>}
  {!preparing&&<div className="workBar">{screen==="demo"?<><button type="button" className="secondary" disabled={!nativeReady} onClick={()=>{const result=judgePractice(controller.current.getProject());sDemo(result.ok?"Benar! Robot maju 15 langkah ke kanan.":result.note||"Belum tepat. Periksa pemicu, arah, dan jarak gerak robot.")}}>Cek latihan</button><button type="button" className="primary" onClick={enter}><Play/>Masuk lomba</button></>:<><div className="save-control"><SaveStatusBadge status={status}/><button type="button" className="secondary save-btn" disabled={busy||!nativeReady} onClick={commitAndSave}><Save size={16}/>{status.startsWith("Menyimpan")?"Menyimpan…":"Simpan"}</button></div><div className="workBar-nav">{idx<missions.length-1&&<button type="button" className="primary" disabled={busy} onClick={()=>popup("next")}>Misi berikutnya <ArrowRight size={16}/></button>}<button type="button" className={idx===missions.length-1?"primary":"finishBtn"} disabled={busy} onClick={()=>popup("finish")}><Flag size={16}/>Selesai lomba</button></div></>}</div>}
 {demoMsg&&<p className="notice" aria-live="polite">{demoMsg}</p>}
 </main>}
 {screen==="result"&&entry?.finished&&<main className="content"><div className="workPanel result cheer"><div className="cheerArt" aria-hidden="true"><img src="/art/brand/kibo-star.webp" alt="" className="cheerSide"/><img src="/art/brand/tobi.webp" alt="" className="cheerMain"/><img src="/art/brand/digi-rocket.webp" alt="" className="cheerSide"/></div><span className="eyebrow">TERIMA KASIH</span><h1>{entry.timedOut?"Waktu habis, kamu tetap keren!":"Hebat, kamu sudah berjuang!"}</h1><p>{entry.name}, terima kasih sudah ikut DIGIKIDZ Debug Arena. Setiap bug yang kamu cari membuat kamu makin jago coding. Tetap semangat belajar, ya!</p><p className="cheerNote">Hasil lomba akan diumumkan oleh panitia.</p><button type="button" className="secondary" onClick={()=>{localStorage.removeItem("arena-code");se(null);row.current=null;sc("");go("home")}}>Keluar dari sesi peserta</button></div></main>}
 {error&&!modal&&<div className="content error" role="alert">{error}</div>}<Footer/>
 {modal==="guide"&&<Modal title={guide.title} close={()=>sm(null)}><div className="languageChoices guideLang" role="group" aria-label={guideLocale==="en"?"Guide language":"Bahasa panduan"}>{[["id","Bahasa Indonesia"],["en","English"]].map(([value,label])=><button key={value} type="button" lang={value} aria-pressed={guideLocale===value} onClick={()=>setGuideLocale(value)}>{label}</button>)}</div><ol className="guideList" lang={guideLocale}>{guide.steps.map(([head,body],i)=><li key={i}><b>{head}</b><p>{body}</p></li>)}</ol><button type="button" className="primary" onClick={()=>sm(null)}>{guide.ack}</button></Modal>}
 {modal==="join"&&<Modal title={candidate?"Konfirmasi peserta":"Masuk ke arena"} close={()=>{if(!busy)sm(null)}}><form onSubmit={e=>{e.preventDefault();candidate?prepare():checkCode()}}>
 {candidate?<><div className="participantInfo"><strong>{candidate.name}</strong><code>{candidate.code}</code></div><p>Batas waktu <b>{candidate.limitMinutes} menit</b>. {candidate.finished?"Lombamu sudah selesai.":candidate.started?"Timer sudah berjalan sejak pertama kali kamu masuk lomba.":isFileTrack(candidate)?"Kamu mengikuti track "+(candidate.trackInfo?.label||candidate.track)+". Siapkan aplikasinya dan coba latihan terlebih dahulu. Waktu terus berjalan meski halaman ditutup setelah timer dimulai.":"Siapkan editor terlebih dahulu. Setelah blok siap, kamu bisa memulai timer. Waktu terus berjalan meski halaman ditutup."} {!candidate.finished&&(isFileTrack(candidate)?"Saat waktu habis, berkas terakhir yang sudah diunggah dinilai otomatis.":"Saat waktu habis, jawaban yang tersimpan dinilai otomatis.")}</p>{!candidate.finished&&!isFileTrack(candidate)&&<ScratchLanguagePicker className="modalScratchLang" value={scratchLocale} onChange={changeScratchLocale}/>}</>:<><p>Masukkan kode dari panitia untuk memeriksa nama dan batas waktumu.</p><label>Kode peserta<input autoFocus autoComplete="off" spellCheck="false" required value={code} onChange={e=>sc(e.target.value.toUpperCase())} placeholder="Misalnya T1C01"/></label></>}
 {error&&<p className="error" role="alert">{error}</p>}<div className="actions"><button className="primary" disabled={busy||!code.trim()}><Play/>{busy?"Memuat…":!candidate?"Periksa kode":candidate.finished?"Lihat ucapan":candidate.started?"Lanjutkan lomba":isFileTrack(candidate)?"Siapkan lomba":"Siapkan editor"}</button>{candidate&&<button type="button" className="secondary" disabled={busy} onClick={()=>{setCandidate(null);ser("")}}>Ganti kode</button>}</div></form></Modal>}
 {modal==="next"&&screen==="race"&&!waitingResult&&<Modal title="Lanjut ke misi berikutnya?" close={()=>{if(!busy)sm(null)}}><p>Setelah lanjut, Misi {pad(idx+1)} terkunci dan tidak bisa dibuka atau diubah lagi.</p>{error&&<p className="error" role="alert">{error}</p>}<div className="actions"><button type="button" className="primary" disabled={busy} onClick={advanceMission}>Ya, lanjut</button><button type="button" className="secondary" disabled={busy} onClick={()=>sm(null)}>Kembali</button></div></Modal>}
 {modal==="finish"&&screen==="race"&&!waitingResult&&<Modal title="Kumpulkan jawaban?" close={()=>{if(!busy)sm(null)}}><p>{new Set([...Object.keys(entry.answers),...(dirty.current?[String(idx)]:[])]).size} dari {missions.length} misi sudah diedit. Setelah dikumpulkan, timer berhenti dan jawaban terkunci.</p>{error&&<p className="error" role="alert">{error}</p>}<div className="actions"><button type="button" className="primary" disabled={busy} onClick={finish}>Ya, kumpulkan</button><button type="button" className="secondary" disabled={busy} onClick={()=>sm(null)}>Kembali</button></div></Modal>}
 </>
}

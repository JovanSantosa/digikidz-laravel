import {useEffect,useRef,useState} from "react";
import {BlockStudio} from "./block-studio";
import {SaveStatusBadge} from "./widgets";
import {Download,RotateCcw} from "lucide-react";
import {buildProjectFile,compile,variableIds} from "../lib/export-scratch.mjs";
import {initial} from "../lib/missions.mjs";
import {isScenario} from "../lib/scenarios.mjs";

export async function nativeSave(code,id,revision,blob){
 const response=await fetch("/api/arena",{method:"POST",headers:{"Content-Type":"application/x.scratch.sb3","x-participant-code":code,"x-mission":String(id),"x-revision":String(revision)},body:blob});
 const data=await response.json();if(!response.ok)throw Error(data.error||"Proyek gagal disimpan.");return data;
}
async function loadProject(mission,saved,code){
 if(saved?.format!=="sb3")return (await buildProjectFile(mission,saved)).arrayBuffer();
 const res=await fetch("/api/arena",{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({action:"project",code,id:mission.id})});
 if(!res.ok)throw Error("Proyek tersimpan belum bisa dibuka. Coba lagi.");return res.arrayBuffer();
}

async function downloadProject(blob,title){
 const url=URL.createObjectURL(await blob);
 const a=document.createElement("a");a.href=url;a.download=title+".sb3";a.click();
 setTimeout(()=>URL.revokeObjectURL(url),3000);
}

function LightStudio({mission,program,status,edit,controller,onReady}){
 const [draft,setDraft]=useState(program),[downloadError,setDownloadError]=useState(""),current=useRef(program);
 const actions=useRef({edit,onReady});actions.current={edit,onReady};
 useEffect(()=>{
  controller.current={
   getProgram:()=>current.current,
   getProject:()=>({targets:[
    {isStage:true,variables:Object.fromEntries(Object.entries(variableIds).map(([name,id])=>[id,[name,initial[name]]])),blocks:{}},
    {isStage:false,blocks:compile(current.current),variables:{},x:0,y:0,size:100,direction:90}
   ]})
  };
  actions.current.onReady(true);
  return()=>{controller.current=null;actions.current.onReady(false);};
 },[controller]);
 return <>{downloadError&&<p role="alert">{downloadError}</p>}<BlockStudio mission={mission} program={draft} status={status}
  edit={next=>{current.current=next;setDraft(next);actions.current.edit({program:next});}}
  onDownload={()=>downloadProject(buildProjectFile(mission,current.current),mission.title).catch(e=>setDownloadError(e.message))}/></>;
}

const editorDocument = (locale,notice) => `<!doctype html>
<html lang="${locale}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<base href="/"><title>Editor Scratch · DIGIKIDZ</title>
<link rel="stylesheet" href="/scratch-editor/frame.css"></head>
<body><div id="scratch-root"></div><div id="notice" role="status">${notice}</div>
<script src="/scratch-editor/connect.js"></script></body></html>`;

function NativeStudio({bytes,mission,program,code,status,edit,controller,onReady,locked,onRetry,onLight,scratchLocale,onScratchLocaleChange}){
 const host=useRef(null),initial=useRef({mission,program,code,scratchLocale,bytes});
 const callbacks=useRef(null);callbacks.current={edit,onReady,onScratchLocaleChange};
 const [problem,setProblem]=useState(""),[downloadProblem,setDownloadProblem]=useState("");
 const [phase,setPhase]=useState("Mengunduh komponen Scratch…"),[ready,setReady]=useState(false);

 useEffect(()=>{
  const iframe=document.createElement("iframe");
  const project=initial.current;
  let active=true,loading=false,api,timer,modalWatch;
  iframe.title="Editor Scratch — "+project.mission.title;
  iframe.allowFullscreen=true;
  const changed=()=>{if(active && api)callbacks.current.edit(api);};
  function fail(message){
   if(!active)return;
   active=false;
   clearTimeout(timer);
   iframe.remove();
   setProblem(message);
  }
  // Scratch confirmation dialogs (e.g. delete sprite) open near the bottom of the frame; bring them into view.
  function keepModalVisible(){
   const doc=iframe.contentDocument;
   if(!doc?.body)return;
   modalWatch=new MutationObserver(()=>{
    const dialog=doc.querySelector(".ReactModal__Content");
    if(!dialog)return;
    const room=iframe.contentWindow.innerHeight-dialog.offsetHeight-12,top=parseFloat(dialog.style.top);
    if(top>room&&room>0)dialog.style.top=Math.max(8,room)+"px";
    const win=window,bottom=iframe.getBoundingClientRect().top+dialog.getBoundingClientRect().bottom,overflow=bottom-win.innerHeight+24;
    if(overflow>0)win.scrollBy({top:overflow,behavior:"smooth"});
   });
   modalWatch.observe(doc.body,{childList:true,subtree:true});
  }
  async function connected(event){
   if(!active || loading)return;
   loading=true;
   clearTimeout(timer);
   timer=setTimeout(()=>fail("Blok misi belum selesai dibuka. Tekan Coba lagi untuk membuka ulang proyek."),60000);
   setPhase("Membuka blok misi…");
   try{
    api=event.detail;
    const bytes=project.bytes?project.bytes.slice().buffer:await loadProject(project.mission,project.program,project.code);
    if(!active)return;
    await api.mount(bytes,project.mission.title,project.scratchLocale,value=>{if(active)callbacks.current.onScratchLocaleChange(value)});
    if(!active)return;
    clearTimeout(timer);
    controller.current=api;
    setReady(true);callbacks.current.onReady(true);
    keepModalVisible();
   }catch{fail("Proyek misi gagal dibuka di Scratch. Silakan coba lagi.");}
  }
  const bootError=e=>fail(e.detail);
  // Listen on this exact iframe before attaching it. Each retry owns a fresh frame.
  iframe.addEventListener("scratch-connected",connected);
  iframe.addEventListener("scratch-failed",bootError);
  iframe.addEventListener("scratch-edited",changed);
  callbacks.current.onReady(false);
  timer=setTimeout(()=>fail("Unduhan editor belum selesai. Tekan Coba lagi atau buka editor ringan jika tersedia."),90000);
  const initialNotice=project.scratchLocale==="en"?"Downloading Scratch…":"Mengunduh komponen Scratch…";
  iframe.srcdoc=editorDocument(project.scratchLocale,initialNotice);
  host.current.appendChild(iframe);
  return ()=>{
   active=false;clearTimeout(timer);modalWatch?.disconnect();
   iframe.removeEventListener("scratch-connected",connected);
   iframe.removeEventListener("scratch-failed",bootError);
   iframe.removeEventListener("scratch-edited",changed);
   if(controller.current===api)controller.current=null;
   iframe.remove();
  };
 },[controller]);

 async function download(){
  setDownloadProblem("");
  try{await downloadProject(controller.current.snapshot(),mission.title);}
  catch{setDownloadProblem("Proyek belum bisa diunduh. Silakan ulangi.");}
 }
 return <section className="native-studio"><div className="native-toolbar"><strong>Editor Scratch 3</strong>{ready?<SaveStatusBadge status={status}/>:<span aria-live="polite">{problem?"Editor belum siap":phase}</span>}
 <button type="button" onClick={download} disabled={!ready||locked}><Download size={16}/> Unduh .sb3</button></div>
 {downloadProblem&&<p role="alert">{downloadProblem}</p>}
 {!ready&&<div className="native-options">{problem&&<><span role="alert">{problem}</span><button type="button" onClick={onRetry}><RotateCcw size={14}/> Coba lagi</button></>}
 {initial.current.program?.format!=="sb3"&&!isScenario(initial.current.mission)&&<button type="button" onClick={onLight}>Gunakan editor ringan</button>}</div>}
 <div ref={host} className="native-scroll" inert={locked || undefined} aria-hidden={locked || undefined} style={locked?{opacity:0}:undefined}/>
 <small className="native-credit">Scratch Foundation · <a href="/scratch-editor/SOURCE.txt" target="_blank" rel="noreferrer">Sumber editor</a> · <a href="/scratch-editor/LICENSE" target="_blank" rel="noreferrer">Lisensi</a></small></section>;
}

export function ScratchStudio(props){
 const [version,retry]=useState(0),[light,useLight]=useState(Boolean(props.forceLight));
 if(light)return <div inert={props.locked || undefined} style={props.locked?{visibility:"hidden"}:undefined}><LightStudio {...props}/></div>;
 return <NativeStudio key={version} {...props} onRetry={()=>retry(v=>v+1)} onLight={()=>useLight(true)}/>;
}

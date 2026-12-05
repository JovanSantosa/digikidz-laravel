// This same-origin frame signals its own host, even if another editor is opening.
(async function(){
  const host=window.frameElement;
  const send=(type,detail)=>host.dispatchEvent(new CustomEvent(type,{detail}));
  function loadScript(name){
    return new Promise((resolve,reject)=>{
      const script=document.createElement("script");
      script.src="/scratch-editor/"+name;
      script.onload=resolve;
      script.onerror=reject;
      document.head.appendChild(script);
    });
  }
  try {
    await Promise.all(["scratch-gui-standalone.js","stage2d.js","arena.js"].map(loadScript));
    if(!window.GUI || !window.arenaScratch)throw Error();
  } catch {
    send("scratch-failed","Komponen Scratch gagal diunduh atau dijalankan. Silakan coba lagi.");
    return;
  }
  document.getElementById("notice").textContent=document.documentElement.lang==="en"?"Opening mission blocks…":"Membuka blok misi…";
  window.addEventListener("arena-edit",()=>send("scratch-edited"));
  send("scratch-connected",window.arenaScratch);
})();

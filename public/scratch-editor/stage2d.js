// Canvas preview for the competition sprites on devices without WebGL.
// The official Scratch VM still owns the scripts, events, variables and targets.
window.arenaStage2D = function installStage(vm) {
  const runtime=vm.runtime, images=new WeakMap(), adapted=new WeakSet();
  const panel=document.createElement("div"),canvas=document.createElement("canvas");
  canvas.width=480;canvas.height=360;canvas.tabIndex=0;
  panel.style.cssText="width:100%;max-width:480px;margin:auto;color:#514762;background:white;font:12px Arial,sans-serif;";
  canvas.style.cssText="display:block;width:100%;height:auto;border:1px solid #cbc9d5;border-radius:6px;background:white;";
  const caption=document.createElement("div");caption.style.cssText="padding:4px 7px;display:flex;gap:10px;justify-content:space-between";
  const variables=document.createElement("span"),mode=document.createElement("span");
  function labelStage(){
    const english=document.documentElement.lang==="en";
    canvas.setAttribute("aria-label",english?"Scratch 2D stage":"Panggung Scratch 2D");
    mode.textContent=english?"2D stage":"Panggung 2D";
  }
  labelStage();
  new MutationObserver(labelStage).observe(document.documentElement,{attributes:true,attributeFilter:["lang"]});
  caption.append(variables,mode);panel.append(canvas,caption);
  const ctx=canvas.getContext("2d");
  function getImage(costume){
    const asset=costume?.asset;if(!asset)return null;
    if(!images.has(asset)){const img=new Image();img.src=asset.encodeDataURI();images.set(asset,img);}
    return images.get(asset);
  }
  function adapt(target){
    if(adapted.has(target)||target.isStage)return;
    adapted.add(target);
    target.setSize=function(value){
      const costume=this.sprite.costumes[this.currentCostume],img=getImage(costume),scale=costume?.bitmapResolution||1;
      const w=(img?.naturalWidth||76)/scale,h=(img?.naturalHeight||78)/scale;
      this.size=Math.max(100*Math.min(1,Math.max(5/w,5/h)),Math.min(100*Math.min(720/w,540/h),value));
      this.runtime.requestTargetsUpdate(this);
    };
  }
  let attached=false;
  function draw(){
    const host=document.querySelector('[class*="stage-wrapper_stage-canvas-wrapper"]');
    if(host&&!host.contains(panel)){host.append(panel);attached=true;}
    if(attached&&!canvas.isConnected)return;
    ctx.fillStyle="#fff";ctx.fillRect(0,0,480,360);
    for(const target of runtime.targets){
      adapt(target);
      if(!target.isStage&&!target.visible)continue;
      const costume=target.sprite?.costumes?.[target.currentCostume],img=getImage(costume);
      if(!img?.complete||!img.naturalWidth)continue;
      ctx.save();
      if(target.isStage)ctx.drawImage(img,0,0,480,360);
      else{
        const resolution=costume.bitmapResolution||1;
        const cx=Number.isFinite(costume.rotationCenterX)?costume.rotationCenterX:img.naturalWidth/2;
        const cy=Number.isFinite(costume.rotationCenterY)?costume.rotationCenterY:img.naturalHeight/2;
        ctx.translate(240+target.x,180-target.y);
        if(target.rotationStyle==="all around")ctx.rotate((target.direction-90)*Math.PI/180);
        const sx=target.rotationStyle==="left-right"&&target.direction<0?-1:1;
        ctx.scale(sx*target.size/100/resolution,target.size/100/resolution);
        ctx.globalAlpha=Math.max(0,1-(target.effects?.ghost||0)/100);
        ctx.drawImage(img,-cx,-cy);
      }
      ctx.restore();
    }
    const stage=runtime.getTargetForStage();
    if(stage)variables.textContent=Object.values(stage.variables).filter(v=>v.name==="skor"||v.name==="energi").map(v=>v.name+" "+v.value).join("  ·  ");
    requestAnimationFrame(draw);
  }
  function mouse(event,isDown){const box=canvas.getBoundingClientRect();vm.postIOData("mouse",{x:event.clientX-box.left,y:event.clientY-box.top,canvasWidth:box.width,canvasHeight:box.height,isDown});}
  canvas.addEventListener("pointerdown",e=>{canvas.focus();mouse(e,true)});canvas.addEventListener("pointerup",e=>mouse(e,false));
  canvas.addEventListener("keydown",e=>{if(["ArrowRight","ArrowUp"," "].includes(e.key)){e.preventDefault();vm.postIOData("keyboard",{key:e.key,isDown:true})}});
  canvas.addEventListener("keyup",e=>vm.postIOData("keyboard",{key:e.key,isDown:false}));
  draw();
};

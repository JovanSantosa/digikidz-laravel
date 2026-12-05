// Integration for the standalone Scratch Foundation editor.
(() => {
  const root = document.getElementById("scratch-root");
  const notice = document.getElementById("notice");
  let vm, ready = false;
  const changed = () => { if (ready) window.dispatchEvent(new Event("arena-edit")); };

  window.arenaScratch = {
    mount(bytes, title, locale = "id", onLanguageChange = () => {}) {
      GUI.setAppElement(root);
      const state = new GUI.EditorState({locale});
      const storage = state.store.getState().scratchGui.config.storage.scratchStorage;
      // Let the GUI open the mission as its initial project, including its embedded assets.
      const projectId = "1";
      storage.builtinHelper._store(storage.AssetType.Project, storage.DataFormat.JSON, new Uint8Array(bytes), projectId);
      const editor = GUI.createStandaloneRoot(state, root);
      return new Promise((resolve, reject) => {
        let selected = false;
        const unsubscribe = state.store.subscribe(() => {
          const project = state.store.getState().scratchGui.projectState;
          if (project.error) { unsubscribe(); reject(new Error("Scratch gagal membaca proyek misi.")); }
        });
        editor.render({
          projectId, projectTitle:title,
          onSetLanguage(value){
            document.documentElement.lang = value;
            onLanguageChange(value);
          }, basePath:"/", canSave:false, canShare:false,
          canCreateNew:false, canCreateCopy:false, canRemix:false, canEditTitle:false,
          backpackVisible:false, showComingSoon:false, onClickLogo:()=>{},
          onVmInit(value){vm=value;},
          onProjectLoaded(){
            if (selected) { changed(); return; }
            selected = true;
            try {
              const sprite = vm.runtime.targets.find(target => !target.isStage && target.isOriginal);
              if (sprite) vm.setEditingTarget(sprite.id);
              if (!vm.renderer) window.arenaStage2D(vm);
              const hasBlocks = Boolean(sprite?.blocks?._blocks && Object.keys(sprite.blocks._blocks).length > 0);
              const readySelector = hasBlocks ? ".blocklyBlockCanvas .blocklyDraggable" : ".blocklyBlockCanvas";
              const reveal = () => {
                if (!root.querySelector(readySelector)) {
                  requestAnimationFrame(reveal);
                  return;
                }
                unsubscribe();
                vm.on("PROJECT_CHANGED", changed);
                ready = true;
                notice.hidden = true;
                resolve();
              };
              requestAnimationFrame(reveal);
            } catch (error) { unsubscribe(); reject(error); }
          }
        });
      });
    },
    getProject(){if(!ready) throw Error("Blok belum siap."); return JSON.parse(vm.toJSON());},
    snapshot(){if(!ready) throw Error("Blok belum siap."); return vm.saveProjectSb3();},
    flush(){
      if(!ready) return Promise.resolve();
      const input = document.querySelector(".blocklyHtmlInput");
      if(input){
        input.dispatchEvent(new KeyboardEvent("keydown",{key:"Enter",code:"Enter",keyCode:13,which:13,bubbles:true,cancelable:true}));
      }
      const active = document.activeElement;
      if(active && active !== document.body && typeof active.blur === "function"){
        active.blur();
      }
      return new Promise(resolve => requestAnimationFrame(() => setTimeout(resolve, 25)));
    }
  };
})();

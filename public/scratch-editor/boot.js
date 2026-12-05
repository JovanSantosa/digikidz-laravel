// Register the startup state before the larger GUI download begins.
(async function () {
  const notice = document.getElementById("notice");
  const boot = window.arenaBoot = {phase: notice.textContent};
  const script = (name) => new Promise((resolve, reject) => {
    const tag = document.createElement("script");
    tag.src = "/scratch-editor/" + name;
    tag.onload = resolve;
    tag.onerror = () => reject(new Error("Unduhan komponen Scratch gagal."));
    document.head.append(tag);
  });
  try {
    await Promise.all([script("scratch-gui-standalone.js"), script("stage2d.js"), script("arena.js")]);
    if (!window.GUI || !window.arenaScratch) throw Error("Scratch gagal disiapkan di peramban ini.");
    boot.phase = notice.textContent = "Membuka blok misi…";
    boot.ready = true;
  } catch (error) {
    boot.error = notice.textContent = error.message;
  }
})();

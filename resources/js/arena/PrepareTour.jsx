import { useCallback, useEffect, useLayoutEffect, useRef, useState } from "react";
import { ArrowLeft, ArrowRight, Check, Flag, Save, Sparkles, Timer } from "lucide-react";
import { SaveStatusBadge, pad } from "./widgets";

const STEPS = [
  {
    target: '[data-tour="brief"]',
    titleId: "1. Baca Target Misi",
    titleEn: "1. Read the Mission Goal",
    bodyId: "Setiap misi punya kotak Target Misi di sebelah kanan editor. Perhatikan gerakan atau skor yang diminta serta cara menjalankannya (Bendera Hijau, tombol keyboard, atau klik sprite). Terjemahan tersedia tepat di bawah soal.",
    bodyEn: "Every mission shows a Goal box on the right side of the editor. Check the requested movement or score and how to run it (Green Flag, a keyboard key, or clicking a sprite). A translation is always shown right below.",
  },
  {
    target: '[data-tour="editor"]',
    titleId: "2. Perbaiki Blok & Uji di Scratch",
    titleEn: "2. Fix Blocks & Test in Scratch",
    bodyId: "Ini adalah editor Scratch 3 asli (contoh latihan). Ubah angka/blok yang salah di area skrip tengah, lalu klik Bendera Hijau di panggung kanan untuk menguji gerakan sprite sebelum lanjut.",
    bodyEn: "This is the real Scratch 3 editor (practice example). Fix the wrong number or block in the center scripts area, then click the Green Flag on the right stage to test the sprite.",
  },
  {
    target: '[data-tour="save"]',
    titleId: "3. Simpan Jawaban (Otomatis & Manual)",
    titleEn: "3. Save Answers (Auto & Manual)",
    bodyId: "Saat lomba berjalan, setiap perubahan otomatis tersimpan (status berubah dari Menyimpan… ke Tersimpan). Kamu juga bisa menekan tombol Simpan sebelum menekan Misi berikutnya.",
    bodyEn: "During the competition, changes save automatically (status updates from Saving… to Saved). You can also press Save before you select Next mission.",
  },
  {
    target: '[data-tour="nav"]',
    titleId: "4. Misi Dikerjakan Berurutan",
    titleEn: "4. Missions Go in Order",
    bodyId: "Saat lomba ada 10 misi (01–10). Kamu hanya bisa maju: tekan Misi berikutnya untuk lanjut. Setelah itu misi sebelumnya terkunci dan tidak bisa dibuka lagi, jadi pastikan jawabannya sudah benar. Nomor misi hanya penanda posisi. Pratinjau ini hanya menampilkan satu misi contoh.",
    bodyEn: "The competition has 10 missions (01–10). You can only move forward: select Next mission to continue. The previous mission is then locked and cannot be reopened, so make sure your answer is right. The numbers only show your position. This preview shows just one sample mission.",
  },
  {
    target: '[data-tour="finish"]',
    titleId: "5. Timer & Selesai Lomba",
    titleEn: "5. Timer & Submit Competition",
    bodyId: "Timer di kanan atas berjalan mundur otomatis (tetap berjalan walau halaman ditutup). Jika semua sudah siap, klik Selesai lomba untuk menghentikan waktu dan melihat nilai.",
    bodyEn: "The countdown timer at the top right keeps running even if you close the page. When you are done, click Finish competition to stop the timer and view your score.",
  },
  {
    target: '[data-tour="start"]',
    titleId: "6. Mulai Timer & Kerjakan",
    titleEn: "6. Start Timer & Begin",
    bodyId: "Tutorial selesai! Pastikan status editor sudah siap, lalu tekan tombol Mulai timer dan kerjakan untuk membuka Misi 01 dan memulai waktu lomba.",
    bodyEn: "Tutorial complete! Wait until the editor status is ready, then press Start timer and begin to open Mission 01 and start the countdown.",
  },
];

export function PrepareWorkspacePreview({ limitMinutes, children }) {
  const [saveState, setSaveState] = useState("Belum diedit");
  const saveTimer = useRef(null);

  useEffect(() => () => clearTimeout(saveTimer.current), []);

  function triggerDemoSave() {
    clearTimeout(saveTimer.current);
    setSaveState("Menyimpan…");
    saveTimer.current = setTimeout(() => setSaveState("Tersimpan"), 350);
  }

  return (
    <div className="prepare-preview" aria-label="Pratinjau area pengerjaan lomba">
      <div className="preview-top">
        <span className="preview-tag">CONTOH TAMPILAN LOMBA (LATIHAN) · PREVIEW</span>
        <span className="clock preview-clock" data-tour="clock">
          <Timer size={18} />
          <span className="clock-label">Sisa waktu</span>
          <strong className="clock-time">{pad(Math.floor(limitMinutes / 60))}:{pad(limitMinutes % 60)}:00</strong>
          <small>(Belum berjalan)</small>
        </span>
      </div>

      <div className="missionNav preview-nav" data-tour="nav" aria-label="Pratinjau navigasi misi">
        {Array.from({ length: 1 }, (_, i) => (
          <button
            key={i}
            type="button"
            tabIndex={-1}
            aria-pressed={i === 0}
            className="preview-pill"
          >
            {pad(i + 1)} {i === 0 && saveState === "Tersimpan" && <Check size={12} />}
          </button>
        ))}
      </div>

      <div className="studioLayout">
        <div className="studioMain">
          <div className="tour-editor-wrap" data-tour="editor">
            {children}
          </div>
        </div>
        <aside className="studioAside" aria-label="Soal misi">
          <div className="brief" data-tour="brief">
            <Flag />
            <div>
              <b>Target misi (Contoh Latihan · Sample)</b>
              <p className="briefPrimary">Klik bendera hijau agar robot maju 15 langkah ke kanan. Perbaiki angka pada blok lalu jalankan kembali.</p>
              <p className="briefSub" lang="en">
                <span className="briefBadge">English</span>
                Click the green flag to move the robot 15 steps to the right. Fix the number in the block and run it again.
              </p>
            </div>
          </div>
        </aside>
      </div>

      <div className="workBar preview-workbar">
        <div className="save-control" data-tour="save">
          <SaveStatusBadge status={saveState} />
          <button
            type="button"
            className="secondary save-btn"
            onClick={triggerDemoSave}
          >
            <Save size={16} /> {saveState.startsWith("Menyimpan") ? "Menyimpan…" : "Simpan"}
          </button>
        </div>
        <div className="workBar-nav">
          <button type="button" className="finishBtn" data-tour="finish" tabIndex={-1}>
            <Flag size={16} /> Selesai lomba
          </button>
        </div>
      </div>
    </div>
  );
}

export function SpotlightTour({ active, onComplete, steps = STEPS }) {
  const [stepIndex, setStepIndex] = useState(0);
  const [rect, setRect] = useState(null);
  const [cardStyle, setCardStyle] = useState({ top: 24, left: 16 });
  const cardRef = useRef(null);

  const step = steps[stepIndex];

  const measure = useCallback(() => {
    if (!active) return;
    const el = document.querySelector(step.target);
    if (!el) return;
    const box = el.getBoundingClientRect();
    const padPx = 8;
    const targetRect = {
      top: Math.max(4, box.top - padPx),
      left: Math.max(4, box.left - padPx),
      width: Math.min(window.innerWidth - 8, box.width + padPx * 2),
      height: box.height + padPx * 2,
    };
    setRect(targetRect);

    const cardEl = cardRef.current;
    const cardHeight = cardEl ? cardEl.offsetHeight : 250;
    const cardWidth = cardEl ? cardEl.offsetWidth : Math.min(460, window.innerWidth - 24);
    const gap = 14;
    const spaceBelow = window.innerHeight - (targetRect.top + targetRect.height);
    const spaceAbove = targetRect.top;

    let top;
    if (spaceBelow >= cardHeight + gap) {
      top = targetRect.top + targetRect.height + gap;
    } else if (spaceAbove >= cardHeight + gap) {
      top = targetRect.top - cardHeight - gap;
    } else if (spaceBelow >= spaceAbove) {
      top = Math.max(12, window.innerHeight - cardHeight - 12);
    } else {
      top = 12;
    }

    const preferredLeft = targetRect.left + targetRect.width / 2 - cardWidth / 2;
    const left = Math.max(12, Math.min(window.innerWidth - cardWidth - 12, preferredLeft));
    setCardStyle({ top, left });
  }, [active, step.target]);

  useEffect(() => {
    if (!active) return;
    setStepIndex(0);
  }, [active]);

  useLayoutEffect(() => {
    if (!active) return;
    const el = document.querySelector(step.target);
    if (el) {
      const box = el.getBoundingClientRect();
      const tall = box.height > window.innerHeight * 0.62;
      el.scrollIntoView({ behavior: "smooth", block: tall ? "start" : "center" });
    }
    measure();
    const timer = setTimeout(measure, 340);
    let raf = 0;
    const onViewport = () => {
      cancelAnimationFrame(raf);
      raf = requestAnimationFrame(measure);
    };
    window.addEventListener("resize", onViewport);
    window.addEventListener("scroll", onViewport, { passive: true });
    return () => {
      clearTimeout(timer);
      cancelAnimationFrame(raf);
      window.removeEventListener("resize", onViewport);
      window.removeEventListener("scroll", onViewport);
    };
  }, [active, stepIndex, step.target, measure]);

  if (!active) return null;

  const isFirst = stepIndex === 0;
  const isLast = stepIndex === steps.length - 1;

  return (
    <div className="tour-layer" role="dialog" aria-modal="true" aria-labelledby="tour-title">
      {rect ? (
        <>
          <div className="tour-shade" style={{ top: 0, left: 0, right: 0, height: rect.top }} />
          <div className="tour-shade" style={{ top: rect.top + rect.height, left: 0, right: 0, bottom: 0 }} />
          <div className="tour-shade" style={{ top: rect.top, left: 0, width: rect.left, height: rect.height }} />
          <div className="tour-shade" style={{ top: rect.top, left: rect.left + rect.width, right: 0, height: rect.height }} />
          <div
            className="tour-spotlight"
            style={{
              top: rect.top,
              left: rect.left,
              width: rect.width,
              height: rect.height,
            }}
          />
        </>
      ) : (
        <div className="tour-shade" style={{ inset: 0 }} />
      )}
      <div className="tour-card" ref={cardRef} style={cardStyle}>
        <div className="tour-head">
          <span className="tour-step-badge">
            <Sparkles size={13} /> Panduan Wajib · {stepIndex + 1} / {steps.length}
          </span>
        </div>

        <h2 id="tour-title">{step.titleId}</h2>
        <p className="tour-title-en" lang="en">{step.titleEn}</p>

        <p className="tour-body-id">{step.bodyId}</p>
        <p className="tour-body-en" lang="en">
          <span className="briefBadge">English</span>
          {step.bodyEn}
        </p>

        <div className="tour-dots" aria-hidden="true">
          {steps.map((_, i) => (
            <span key={i} className={i === stepIndex ? "on" : i < stepIndex ? "done" : ""} />
          ))}
        </div>

        <div className="tour-actions">
          {!isFirst && (
            <button
              type="button"
              className="secondary"
              onClick={() => setStepIndex(i => Math.max(0, i - 1))}
            >
              <ArrowLeft size={16} /> Sebelumnya / Back
            </button>
          )}
          <button
            type="button"
            className="primary tour-next-btn"
            onClick={() => {
              if (isLast) {
                onComplete();
              } else {
                setStepIndex(i => Math.min(steps.length - 1, i + 1));
              }
            }}
          >
            {isLast ? "Selesai Tutorial / Finish" : "Lanjut / Next"} <ArrowRight size={16} />
          </button>
        </div>
      </div>
    </div>
  );
}

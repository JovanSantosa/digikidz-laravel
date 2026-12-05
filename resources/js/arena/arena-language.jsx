"use client";
import {createContext, useContext, useEffect, useState} from "react";
import {english} from "./arena-english";

const Language = createContext(null);
const storageKey = "arena-language";
const supported = value => value === "id" || value === "en";

export function LanguageProvider({children}) {
  const [locale, setLocale] = useState("id");
  useEffect(() => {
    try {
      const saved = window.localStorage.getItem(storageKey);
      if (supported(saved)) setLocale(saved);
    } catch {}
  }, []);
  useEffect(() => { document.documentElement.lang = locale; }, [locale]);
  function choose(value) {
    if (!supported(value)) return;
    setLocale(value);
    try { window.localStorage.setItem(storageKey, value); } catch {}
  }
  function t(value) {
    if (locale !== "en" || typeof value !== "string") return value;
    if (Object.hasOwn(english, value)) return english[value];
    const opcode = /^Penilaian otomatis belum mendukung balok (.+)\.$/.exec(value);
    return opcode ? `Automatic grading does not support the ${opcode[1]} block yet.` : value;
  }
  return <Language.Provider value={{locale, choose, t}}>{children}</Language.Provider>;
}

export const useLanguage = () => useContext(Language);

import { en, type TranslationKey } from "./en";
import { hi } from "./hi";
import { or } from "./or";

export type AppLanguage = "en" | "hi" | "or";
export const languageLabels: Record<AppLanguage, string> = { en: "English", hi: "हिंदी", or: "ଓଡ଼ିଆ" };
const dictionaries: Record<AppLanguage, Record<TranslationKey, string>> = { en, hi, or };

export const t = (language: AppLanguage, key: TranslationKey) => dictionaries[language][key] ?? en[key];

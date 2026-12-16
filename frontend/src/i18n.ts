import i18n from 'i18next'
import { initReactI18next } from 'react-i18next'
import es from './locales/es/translation.json'
import en from './locales/en/translation.json'
import type { Locale } from './types'

const key = 'support.portal.browserLocale'

export function browserLocale(): Locale {
  try {
    return localStorage.getItem(key) === 'en' ? 'en' : 'es'
  } catch {
    return 'es'
  }
}

export function setBrowserLocale(locale: Locale) {
  try {
    localStorage.setItem(key, locale)
  } catch {
    // Language can still change for the current session.
  }
}

void i18n.use(initReactI18next).init({
  resources: { es: { translation: es }, en: { translation: en } },
  lng: browserLocale(),
  fallbackLng: 'es',
  keySeparator: false,
  interpolation: { escapeValue: false },
  initAsync: false,
})

function setDocumentLocale(locale: string) {
  document.documentElement.lang = locale
  document.title = i18n.t('brand')
}

i18n.on('languageChanged', setDocumentLocale)
setDocumentLocale(i18n.language)

export default i18n

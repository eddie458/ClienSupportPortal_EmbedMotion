import { Globe2 } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import type { Locale } from '../types'

export function Language({ change }: { change: (locale: Locale) => void }) {
  const { t, i18n } = useTranslation()
  return <label className="language"><Globe2 size={17} aria-hidden="true" /><select
    value={i18n.language} aria-label={t('language')} onChange={event => change(event.target.value as Locale)}>
    <option value="es">ES</option><option value="en">EN</option>
  </select></label>
}

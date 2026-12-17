import { AlertCircle, ChevronLeft, CircleHelp, Folder, Inbox, LoaderCircle } from 'lucide-react'
import { useId, type ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router-dom'
import embedMotionLogo from '../assets/embedmotion-logo.svg'
import embedMotionLogoWhite from '../assets/embedmotion-logo-white.svg'
import type { Status } from '../types'
import { Button } from './ui/button'

export function Brand({ subtitle, inverted = false }: { subtitle?: string; inverted?: boolean }) {
  const { t } = useTranslation()
  return <span className="brand">
    <img className="brand-logo" src={inverted ? embedMotionLogoWhite : embedMotionLogo} alt="EmbedMotion" width={796} height={208} />
    {subtitle && <small>{t(subtitle)}</small>}
  </span>
}

export function Back({ to, label }: { to: string; label?: string }) {
  const { t } = useTranslation()
  return <Link to={to} className="back-link"><ChevronLeft size={17} />{t(label ?? 'back')}</Link>
}

export function Field({ label, hint, children }: { label: string; hint?: string; children: ReactNode }) {
  return <label className="field"><span className="field-label">{label}</span>{children}{hint && <small>{hint}</small>}</label>
}

export function PageHeading({ title, description, action }: { title: string; description?: string; action?: ReactNode }) {
  return <header className="page-heading"><div><h1>{title}</h1>{description && <p>{description}</p>}</div>{action}</header>
}

export function Loading() {
  const { t } = useTranslation()
  return <p className="loading" role="status"><LoaderCircle size={18} className="animate-spin" />{t('loading')}</p>
}

export function ErrorMessage({ message, retry }: { message?: string; retry?: () => void }) {
  const { t } = useTranslation()
  if (!message) return null
  return <div className="feedback error" role="alert"><AlertCircle size={18} /><span>{message}</span>
    {retry && <Button variant="ghost" size="small" onClick={retry}>{t('retry')}</Button>}</div>
}

export function Empty({ title, description, action }: { title: string; description?: string; action?: ReactNode }) {
  return <div className="empty"><div className="empty-icon"><Inbox size={24} /></div><strong>{title}</strong>
    {description && <p>{description}</p>}{action}</div>
}

export function StatusBadge({ status, internal }: { status: Status; internal: boolean }) {
  const { t } = useTranslation()
  return <span className={'state state-' + status}><i aria-hidden="true" />{t((internal ? 'internal.' : 'status.') + status)}</span>
}

export function ProjectName({ name, color }: { name: string; color: string }) {
  return <span className="project-name"><span className={'project-icon project-' + color}><Folder size={13} /></span>{name}</span>
}

export function Confirmation({ open, label, onClose, onConfirm }: {
  open: boolean; label: string; onClose: () => void; onConfirm: () => void
}) {
  const { t } = useTranslation()
  const id = useId()
  if (!open) return null
  return <dialog aria-labelledby={id} ref={node => { if (node && !node.open) node.showModal() }} onCancel={onClose}>
    <CircleHelp className="confirm-icon" size={28} /><h2 id={id}>{label}</h2>
    <div className="form-actions"><Button variant="secondary" onClick={onClose} autoFocus>{t('cancel')}</Button>
      <Button onClick={() => { onClose(); onConfirm() }}>{t('confirm')}</Button></div>
  </dialog>
}

export function initials(name: string) {
  return name.trim().split(/\s+/).slice(0, 2).map(part => part[0]).join('').toUpperCase()
}

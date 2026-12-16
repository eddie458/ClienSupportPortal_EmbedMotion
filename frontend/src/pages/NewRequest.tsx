import { ArrowRight, Check, ChevronDown, CircleHelp, Lightbulb, TriangleAlert } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, Navigate, useLocation, useNavigate, useParams } from 'react-router-dom'
import { api, errorText } from '../api'
import { Back, ErrorMessage, Field, PageHeading } from '../components/Common'
import { FilePicker, useFiles } from '../components/FilePicker'
import { Button } from '../components/ui/button'
import { requestTypes, type Account, type Project, type RequestType, type Ticket } from '../types'

const icons = { problem: TriangleAlert, question: CircleHelp, change: Lightbulb }

export function NewRequest({ user, projects }: { user: Account; projects: Project[] }) {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const picker = useFiles(user.uploads)
  const [type, setType] = useState<RequestType>('problem')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const active = projects.filter(project => project.is_active)
  const back = user.account_type === 'internal' ? '/tickets' : '/'

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const data = new FormData(event.currentTarget)
    data.set('screen', screen.width + 'x' + screen.height)
    picker.append(data)
    setError('')
    setBusy(true)
    try {
      const created = await api<Ticket>('/tickets', { method: 'POST', body: data })
      navigate('/requests/sent/' + created.id, { replace: true, state: { number: created.ticket_number } })
    } catch (error) {
      setError(errorText(error))
    } finally {
      setBusy(false)
    }
  }

  return <div className="page-stack narrow">
    <Back to={back} label={user.account_type === 'internal' ? 'tickets' : 'requests'} />
    <PageHeading title={t('newRequest')} description={t('newIntro')} />
    {!active.length ? <div className="feedback">{t('noProjects')}</div> :
      <form onSubmit={submit} onPaste={picker.paste} className="card form-card stack">
        <ErrorMessage message={error} />
        {active.length === 1 ? <><input type="hidden" name="project_id" value={active[0].id} />
          <div className="selected-project"><span>{t('project')}</span><strong>{active[0].name}</strong></div></> :
          <Field label={t('project')}><select name="project_id" required defaultValue="">
            <option value="" disabled>{t('select')}</option>
            {active.map(project => <option value={project.id} key={project.id}>{project.name}</option>)}
          </select></Field>}
        <fieldset className="request-types"><legend>{t('requestType')}</legend><div className="type-options">
          {requestTypes.map(value => {
            const Icon = icons[value]
            return <label className={'type-option' + (type === value ? ' selected' : '')} key={value}>
              <input type="radio" className="sr-only" name="request_type" value={value} checked={type === value} onChange={() => setType(value)} />
              <Icon size={21} /><span>{t('type.' + value)}</span></label>
          })}
        </div></fieldset>
        <Field label={t('description')}><textarea name="description" placeholder={t('descriptionHint')} required maxLength={20000} rows={6} /></Field>
        {user.account_mode === 'shared' && <Field label={t('reporter') + ' · ' + t('optional')}><input name="reporter_display_name" maxLength={100} /></Field>}
        <div className="field"><span className="field-label">{t('attachments')} <span className="muted">· {t('optional')}</span></span>
          <FilePicker picker={picker} limits={user.uploads} /></div>
        <details className="extra-details"><summary>{t('detailsOptional')}<ChevronDown size={17} /></summary>
          <div className="stack">{['intent', 'expected', 'actual'].map(key =>
            <Field key={key} label={t(key)}><input name={'additional_details[' + key + ']'} maxLength={3000} /></Field>)}</div>
        </details>
        <div className="form-actions"><Button variant="secondary" asChild><Link to={back}>{t('cancel')}</Link></Button>
          <Button type="submit" disabled={busy}>{t(busy ? 'sending' : 'submit')}<ArrowRight size={18} /></Button></div>
      </form>}
  </div>
}

export function RequestSent() {
  const { t } = useTranslation()
  const { id } = useParams()
  const state = useLocation().state as { number?: string } | null
  if (!id || !state?.number) return <Navigate to={id ? '/tickets/' + id : '/'} replace />

  return <div className="narrow confirmation-page card">
    <span className="confirmation-mark"><Check size={31} /></span>
    <h1>{t('sent')}</h1><p>{t('sentText')}</p>
    <span className="confirmation-number">{state.number}</span>
    <div className="form-actions"><Button asChild variant="secondary"><Link to="/">{t('goHome')}</Link></Button>
      <Button asChild><Link to={'/tickets/' + id}>{t('viewProgress')}<ArrowRight size={17} /></Link></Button></div>
  </div>
}

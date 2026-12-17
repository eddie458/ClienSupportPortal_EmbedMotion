import { ArrowRight, Check } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, Navigate, useLocation, useNavigate, useParams } from 'react-router-dom'
import { api, errorText } from '../api'
import { Back, ErrorMessage, Field, PageHeading } from '../components/Common'
import { FilePicker, useFiles } from '../components/FilePicker'
import { Button } from '../components/ui/button'
import { reportFrequencies, type Account, type Project, type Ticket } from '../types'

export function NewRequest({ user, projects }: { user: Account; projects: Project[] }) {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const picker = useFiles(user.uploads)
  const [reproductionUnknown, setReproductionUnknown] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const active = projects.filter(project => project.is_active)
  const back = user.account_type === 'internal' ? '/tickets' : '/'
  const optional = (key: string) => t(key) + ' · ' + t('optional')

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
    <PageHeading title={t('report')} />
    {!active.length ? <div className="feedback">{t('noProjects')}</div> :
      <form onSubmit={submit} onPaste={picker.paste} className="card form-card stack">
        <section className="report-section stack" aria-labelledby="report-problem">
          <h2 id="report-problem">{t('reportProblemSection')}</h2>
          {active.length === 1 ? <><input type="hidden" name="project_id" value={active[0].id} />
            <div className="selected-project"><span>{t('project')}</span><strong>{active[0].name}</strong></div></> :
            <Field label={t('project')}><select name="project_id" required defaultValue="">
              <option value="" disabled>{t('select')}</option>
              {active.map(project => <option value={project.id} key={project.id}>{project.name}</option>)}
            </select></Field>}
          <Field label={t('title')}><input name="title" placeholder={t('reportTitleHint')} required maxLength={160} /></Field>
          <Field label={t('description')} hint={t('descriptionHint')}>
            <textarea name="description" required maxLength={20000} rows={4} />
          </Field>
          <Field label={optional('affected_area')}><input name="affected_area" maxLength={160} /></Field>
        </section>
        <section className="report-section stack" aria-labelledby="report-reproduction">
          <h2 id="report-reproduction">{t('reportReproductionSection')}</h2>
          <div hidden={reproductionUnknown}>
            <Field label={t('steps_to_reproduce')} hint={t('reportStepsHint')}>
              <textarea name="steps_to_reproduce" required={!reproductionUnknown} disabled={reproductionUnknown} maxLength={20000} rows={4} />
            </Field>
          </div>
          <label className="check-field"><input type="checkbox" name="reproduction_unknown" value="1"
            checked={reproductionUnknown} onChange={event => setReproductionUnknown(event.target.checked)} />
            {t('reproduction_unknown')}
          </label>
          <Field label={reproductionUnknown ? t('reproduction_conditions') : optional('reproduction_conditions')}
            hint={reproductionUnknown ? t('reportConditionsHint') : undefined}>
            <textarea name="reproduction_conditions" required={reproductionUnknown} maxLength={3000} rows={2} />
          </Field>
          <div className="field-grid report-results">
            <Field label={t('actual_result')} hint={t('reportActualHint')}>
              <textarea name="actual_result" required maxLength={20000} rows={3} />
            </Field>
            <Field label={t('expected_result')}><textarea name="expected_result" required maxLength={20000} rows={3} /></Field>
          </div>
          <Field label={optional('frequency')}><select name="frequency" defaultValue="">
            <option value="">{t('emptySelection')}</option>
            {reportFrequencies.map(value => <option key={value} value={value}>{t('frequency.' + value)}</option>)}
          </select></Field>
        </section>
        <section className="report-section stack" aria-labelledby="report-context">
          <h2 id="report-context">{t('reportContextSection')}</h2>
          <div className="field-grid">
            <Field label={optional('affected_version')}><input name="affected_version" maxLength={160} /></Field>
            <Field label={optional('reported_environment')}><input name="reported_environment" maxLength={500} /></Field>
          </div>
          <Field label={optional('impact')} hint={t('reportImpactHint')}><textarea name="impact" maxLength={3000} rows={2} /></Field>
          {user.account_mode === 'shared' && <Field label={optional('reporter')}><input name="reporter_display_name" maxLength={100} /></Field>}
          <div className="field"><span className="field-label">{t('attachments')} <span className="muted">· {t('optional')}</span></span>
            <FilePicker picker={picker} limits={user.uploads} /></div>
        </section>
        <ErrorMessage message={error} />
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

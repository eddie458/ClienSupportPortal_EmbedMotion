import { CalendarClock, Check, ClipboardList, History, LockKeyhole, MessageSquareText, Paperclip, Send, Users } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { useParams } from 'react-router-dom'
import { api, displayDate, errorText, json } from '../api'
import { Back, Confirmation, Empty, ErrorMessage, Field, initials, Loading, ProjectName, StatusBadge } from '../components/Common'
import { AttachmentList, FilePicker, useFiles } from '../components/FilePicker'
import { Button } from '../components/ui/button'
import { useApi } from '../hooks/useApi'
import { priorities, statuses, type Account, type Named, type Ticket } from '../types'

export function TicketDetail({ user }: { user: Account }) {
  const { id } = useParams()
  const result = useApi<Ticket>('/tickets/' + id)
  if (result.error) return <ErrorMessage message={result.error} retry={result.reload} />
  if (!result.data) return <Loading />

  return <TicketScreen key={result.data.id} initial={result.data} user={user} />
}

function TicketScreen({ initial, user }: { initial: Ticket; user: Account }) {
  const [ticket, setTicket] = useState(initial)
  const [confirm, setConfirm] = useState<'closed' | 'reopened' | null>(null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const { t, i18n } = useTranslation()
  const internal = user.account_type === 'internal'
  const standalone = ticket.attachments.filter(file => file.comment_id === null)
  const report = ticket.additional_details
  const structured = Boolean(report?.actual_result && report.expected_result)

  function reportFields(keys: (keyof NonNullable<Ticket['additional_details']>)[]) {
    return keys.map(key => {
      const value = report?.[key]
      return value ? <div key={key} className="extra-info"><strong>{t(key)}</strong>
        <p className="content-text">{key === 'frequency' ? t('frequency.' + value) : value}</p></div> : null
    })
  }

  const evidence = standalone.length > 0 && <div className="detail-files">
    <strong><Paperclip size={16} />{t(structured ? 'attachments' : 'standaloneEvidence')}</strong>
    <AttachmentList files={standalone} />
  </div>

  async function changeStatus(next: 'closed' | 'reopened') {
    setBusy(true)
    setError('')
    try {
      setTicket(await api<Ticket>('/tickets/' + ticket.id + '/status', json('POST', { status: next })))
    } catch (error) {
      setError(errorText(error))
    } finally {
      setBusy(false)
    }
  }

  return <div className="page-stack">
    <Back to={internal ? '/tickets' : '/'} label={internal ? 'tickets' : 'requests'} />
    <header className="detail-heading">
      <div className="detail-meta"><span className="id-label">{ticket.ticket_number}</span><ProjectName {...ticket.project} /></div>
      <div><h1>{ticket.title}</h1><StatusBadge status={ticket.status} internal={internal} /></div>
    </header>
    <ErrorMessage message={error} />
    {!internal && ticket.status === 'resolved' && <section className="resolution-banner">
      <div className="confirmation-mark"><Check size={22} /></div><div><h2>{t('resolvedQuestion')}</h2><p>{t('resolvedHelp')}</p></div>
      <div className="form-actions"><Button variant="secondary" disabled={busy} onClick={() => setConfirm('reopened')}>{t('reopen')}</Button>
        <Button disabled={busy} onClick={() => setConfirm('closed')}>{t('confirmResolution')}</Button></div>
    </section>}
    <Confirmation open={Boolean(confirm)} label={t(confirm === 'closed' ? 'closePrompt' : 'reopenPrompt')}
      onClose={() => setConfirm(null)} onConfirm={() => { if (confirm) void changeStatus(confirm) }} />
    <div className="detail-grid">
      <div className="page-stack">
        <section className="card detail-card"><header><h2><ClipboardList size={19} />{t(structured ? 'reportProblemSection' : 'description')}</h2></header>
          <div className="detail-meta"><span>{t('type.' + ticket.request_type)}</span>
            <span><CalendarClock size={15} />{t('createdAt')} · {displayDate(ticket.created_at, i18n.language)}</span>
            {ticket.reporter_display_name && <span><Users size={15} />{ticket.reporter_display_name}</span>}</div>
          <p className="content-text">{ticket.description}</p>
          {structured ? <>
            {reportFields(['affected_area'])}
            <div className="report-section stack">
              <h3>{t('reportReproductionSection')}</h3>
              {!report?.steps_to_reproduce && <p className="muted">{t('reportNoSteps')}</p>}
              {reportFields(['steps_to_reproduce', 'reproduction_conditions', 'actual_result', 'expected_result', 'frequency'])}
            </div>
            {(report?.affected_version || report?.reported_environment || report?.impact || evidence) &&
              <div className="report-section stack">
                <h3>{t('reportContextSection')}</h3>
                {reportFields(['affected_version', 'reported_environment', 'impact'])}
                {evidence}
              </div>}
          </> : <>{reportFields(['intent', 'expected', 'actual'])}{evidence}</>}
        </section>
        <section className="card detail-card"><header><h2><MessageSquareText size={19} />{t('conversation')}</h2></header>
          {!ticket.comments.length && <p className="muted">{t('noComments')}</p>}
          <div className="messages">{ticket.comments.map(comment => <article className={'message ' + comment.visibility} key={comment.id}>
            <div className="avatar">{initials(comment.author_display_name || comment.author_name)}</div>
            <div><header><strong>{comment.author_display_name || comment.author_name}</strong>
              {comment.visibility === 'internal' && <span className="internal-chip"><LockKeyhole size={12} />{t('internalNote')}</span>}
              <time dateTime={comment.created_at}>{displayDate(comment.created_at, i18n.language, true)}</time>
            </header><p className="content-text">{comment.body}</p>
              <AttachmentList files={ticket.attachments.filter(file => file.comment_id === comment.id)} /></div>
          </article>)}</div>
          <Reply ticket={ticket} user={user} onSaved={setTicket} />
        </section>
      </div>
      <div className="page-stack">
        {internal && <TicketAdmin ticket={ticket} onSaved={setTicket} />}
        <section className="card detail-card history-card"><header><h2><History size={19} />{t(internal ? 'history' : 'progress')}</h2></header>
          {ticket.history.length === 0 && <Empty title={t('activityEmpty')} />}
          <ol className="timeline">{ticket.history.map((entry, index) => <li key={entry.id}>
            <span className={'timeline-dot ' + (index === 0 ? 'current' : '')} />
            <strong>{entry.to_status ? t((internal ? 'internal.' : 'status.') + entry.to_status) : t('event.' + entry.event)}</strong>
            <time dateTime={entry.created_at}>{displayDate(entry.created_at, i18n.language, true)}{entry.actor && ' · ' + entry.actor}</time>
            {internal && entry.from_status && <small>{t('internal.' + entry.from_status)} → {t('internal.' + entry.to_status)}</small>}
            {entry.explanation && <p className="content-text">{entry.explanation}</p>}
          </li>)}</ol>
        </section>
      </div>
    </div>
  </div>
}

function Reply({ ticket, user, onSaved }: { ticket: Ticket; user: Account; onSaved: (ticket: Ticket) => void }) {
  const { t } = useTranslation()
  const [visibility, setVisibility] = useState<'public' | 'internal'>('public')
  const picker = useFiles(user.uploads)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = event.currentTarget
    const data = new FormData(form)
    const body = String(data.get('body') ?? '').trim()
    const endpoint = body ? '/comments' : '/attachments'
    data.set('visibility', visibility)
    picker.append(data)
    setBusy(true)
    setError('')
    try {
      onSaved(await api<Ticket>('/tickets/' + ticket.id + endpoint, { method: 'POST', body: data }))
      form.reset()
      picker.reset()
    } catch (error) {
      setError(errorText(error))
    } finally {
      setBusy(false)
    }
  }

  return <form className="reply-form stack" onSubmit={submit} onPaste={picker.paste}>
    {user.account_type === 'internal' && <div className="reply-modes">
      <Button variant={visibility === 'public' ? 'secondary' : 'ghost'} size="small"
        aria-pressed={visibility === 'public'} onClick={() => setVisibility('public')}><MessageSquareText size={15} />{t('publicReply')}</Button>
      <Button variant={visibility === 'internal' ? 'secondary' : 'ghost'} size="small"
        aria-pressed={visibility === 'internal'} onClick={() => setVisibility('internal')}><LockKeyhole size={15} />{t('internalNote')}</Button>
    </div>}
    <ErrorMessage message={error} />
    {user.account_mode === 'shared' && <Field label={t('replyName') + ' · ' + t('optional')}><input name="reporter_display_name" maxLength={100} /></Field>}
    <textarea aria-label={t(visibility === 'internal' ? 'internalNote' : 'reply')} name="body" rows={4}
      required={!picker.files.length} maxLength={20000} placeholder={t('replyPlaceholder')} />
    <FilePicker picker={picker} limits={user.uploads} />
    <div className="form-actions"><Button type="submit" disabled={busy}><Send size={16} />
      {t(busy ? 'sending' : visibility === 'internal' ? 'saveNote' : 'sendReply')}</Button></div>
  </form>
}

function TicketAdmin({ ticket, onSaved }: { ticket: Ticket; onSaved: (ticket: Ticket) => void }) {
  const { t } = useTranslation()
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [saved, setSaved] = useState(false)

  async function submit(event: FormEvent<HTMLFormElement>, action: string) {
    event.preventDefault()
    const data: Record<string, unknown> = Object.fromEntries(new FormData(event.currentTarget))
    if (action === 'assignments') data.user_id = Number(data.user_id) || null
    if (!action) {
      for (const key of ['category_id', 'module_id', 'version_id', 'related_ticket_id']) data[key] = Number(data[key]) || null
      data.tags = [...new Set(String(data.tags ?? '').split(',').map(tag => tag.trim()).filter(Boolean))]
      data.target_date ||= null
    }
    setBusy(true)
    setError('')
    setSaved(false)
    try {
      const result = await api<Ticket>('/tickets/' + ticket.id + (action ? '/' + action : ''), json(action ? 'POST' : 'PATCH', data))
      onSaved(result)
      setSaved(true)
    } catch (error) {
      setError(errorText(error))
    } finally {
      setBusy(false)
    }
  }

  function choices(key: string, items: Named[] = [], selected?: number | null) {
    return <Field label={t(key)}><select name={key + '_id'} defaultValue={selected ?? ''}>
      <option value="">{t('none')}</option>{items.map(item => <option value={item.id} key={item.id}>{item.name}</option>)}
    </select></Field>
  }

  return <section className="card detail-card ticket-admin">
    <header><h2><ClipboardList size={19} />{t('ticketSettings')}</h2></header>
    <ErrorMessage message={error} />
    {saved && <p role="status" className="feedback success">{t('saved')}</p>}
    <form className="stack compact" onSubmit={event => void submit(event, 'status')}>
      <Field label={t('status')}><select name="status" defaultValue={ticket.status}>
        {statuses.map(item => <option key={item} value={item}>{t('internal.' + item)}</option>)}
      </select></Field>
      <Field label={t('explanation')}><input name="explanation" maxLength={4000} /></Field>
      <Button variant="secondary" size="small" type="submit" disabled={busy}>{t('updateStatus')}</Button>
    </form>
    {ticket.can_assign && <form className="stack compact" onSubmit={event => void submit(event, 'assignments')}>
      <Field label={t('assigned')}><select name="user_id" defaultValue={ticket.assigned_to_user_id ?? ''}>
        <option value="">{t('unassigned')}</option>
        {ticket.developers?.map(item => <option value={item.id} key={item.id}>{item.name}</option>)}
      </select></Field><Button variant="secondary" size="small" type="submit" disabled={busy}>{t('assign')}</Button>
    </form>}
    <details className="manage-details"><summary>{t('ticketSettings')}</summary>
      <form className="stack compact" onSubmit={event => void submit(event, '')}>
        <Field label={t('title')}><input name="title" defaultValue={ticket.title} maxLength={160} required /></Field>
        {ticket.can_prioritize ? <Field label={t('priority')}><select name="priority" defaultValue={ticket.priority}>
          {priorities.map(item => <option key={item} value={item}>{t('priority.' + item)}</option>)}
        </select></Field> : <span>{t('priority')} · {t('priority.' + ticket.priority)}</span>}
        {choices('category', ticket.categories, ticket.category_id)}
        {choices('module', ticket.modules, ticket.module_id)}
        {choices('version', ticket.versions, ticket.version_id)}
        <Field label={t('internalDescription')}><textarea name="internal_description" defaultValue={ticket.internal_description ?? ''} rows={3} maxLength={20000}/></Field>
        <Field label={t('resolution')}><textarea name="resolution_notes" defaultValue={ticket.resolution_notes ?? ''} rows={3} maxLength={20000} /></Field>
        <Field label={t('targetDate')}><input type="date" name="target_date" defaultValue={ticket.target_date ?? ''} /></Field>
        <Field label={t('tags')} hint={t('tagsHint')}><input name="tags" defaultValue={ticket.tags?.join(', ') ?? ''} /></Field>
        <Field label={t('related')}><input name="related_ticket_id" type="number" min={1} defaultValue={ticket.related_ticket_id ?? ''} /></Field>
        <Button size="small" type="submit" disabled={busy}>{t('save')}</Button>
      </form>
    </details>
    {ticket.reporter && <small className="muted">{t('reporterAccount')} · {ticket.reporter.name} ({ticket.reporter.username})</small>}
    {ticket.environment && <details className="manage-details"><summary>{t('environment')}</summary>
      <dl>{Object.entries(ticket.environment).filter(([, value]) => value).map(([key, value]) =>
        <div key={key}><dt>{t(key)}</dt><dd>{value}</dd></div>)}</dl></details>}
  </section>
}

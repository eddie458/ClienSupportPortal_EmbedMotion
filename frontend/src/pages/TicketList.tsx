import { ArrowRight, Check, ChevronLeft, ChevronRight, ListFilter, MessageCircleMore, Plus, Search, Ticket as TicketIcon } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router-dom'
import { displayDate } from '../api'
import { Empty, ErrorMessage, Field, Loading, PageHeading, ProjectName, StatusBadge } from '../components/Common'
import { Button } from '../components/ui/button'
import { useApi } from '../hooks/useApi'
import { priorities, statuses, type Account, type Dashboard, type Project, type TicketPage, type TicketSummary } from '../types'

export function TicketTable({ items, internal }: { items: TicketSummary[]; internal: boolean }) {
  const { t, i18n } = useTranslation()
  return <table className="ticket-table"><thead><tr>
    <th scope="col">{t('request')}</th><th scope="col">{t('project')}</th><th scope="col">{t('status')}</th>
    {internal && <th scope="col">{t('priority')}</th>}<th scope="col">{t('activity')}</th><th scope="col"><span className="sr-only">{t('viewProgress')}</span></th>
  </tr></thead><tbody>{items.map(item => <tr key={item.id}>
    <td className="ticket-cell"><Link to={'/tickets/' + item.id} className="ticket-link">
      <span className="ticket-glyph"><TicketIcon size={17} /></span>
      <span><small>{item.ticket_number}</small><strong>{item.title}</strong></span></Link></td>
    <td className="project-cell"><ProjectName name={item.project.name} color={item.project.color} /></td>
    <td className="status-cell"><StatusBadge status={item.status} internal={internal} /></td>
    {internal && <td className={'priority-cell priority-' + item.priority}>{t('priority.' + item.priority)}</td>}
    <td className="date-cell"><time dateTime={item.updated_at ?? item.public_activity_at}>{displayDate(item.updated_at ?? item.public_activity_at, i18n.language)}</time></td>
    <td className="arrow-cell"><Link to={'/tickets/' + item.id} aria-label={t('viewProgress') + ' ' + item.ticket_number}><ArrowRight size={16} /></Link></td>
  </tr>)}</tbody></table>
}

export function TicketList({ user, projects }: { user: Account; projects: Project[] }) {
  const { t } = useTranslation()
  const internal = user.account_type === 'internal'
  const [project, setProject] = useState('')
  const [query, setQuery] = useState('')
  const [status, setStatus] = useState('')
  const [extra, setExtra] = useState<Record<string, string>>({})
  const [expanded, setExpanded] = useState(false)
  const [page, setPage] = useState(1)
  const params = new URLSearchParams({ page: String(page) })
  for (const [key, value] of Object.entries({ project, q: query.trim(), status, ...extra })) if (value) params.set(key, value)
  const result = useApi<TicketPage>('/tickets?' + params)
  const categories = projects.filter(item => !project || String(item.id) === project).flatMap(item =>
    (item.categories ?? []).map(category => ({ ...category, project: item.name })))
  const filtered = Boolean(project || status || query || Object.values(extra).some(Boolean))
  const newButton = <Button asChild><Link to="/requests/new"><Plus size={18} />{t(internal ? 'newRequest' : 'report')}</Link></Button>
  function filters(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setExtra(Object.fromEntries([...new FormData(event.currentTarget).entries()].map(([name, value]) => [name, String(value)])))
    setPage(1)
    setExpanded(false)
  }

  return <div className="page-stack">
    {internal ? <PageHeading title={t('tickets')} action={newButton} /> : <>
      <PageHeading title={t('welcome', { name: user.name.split(' ')[0] })} description={t('welcomeText')} />
      <section className="help-hero">
        <div className="help-content"><h2>{t('needHelp')}</h2><p>{t('helpText')}</p>
          <Button asChild variant="hero"><Link to="/requests/new"><Plus size={19} />{t('report')}<ArrowRight className="hero-arrow" size={17} /></Link></Button>
        </div>
        <div className="help-art" aria-hidden="true"><span className="orbit orbit-outer" /><span className="orbit orbit-inner" />
          <span className="hero-spark spark-top">✦</span><span className="hero-spark spark-bottom">✦</span>
          <span className="hero-chat"><MessageCircleMore size={49} strokeWidth={1.5} /></span><span className="hero-check"><Check size={23} strokeWidth={2.7} /></span>
        </div>
      </section>
    </>}
    <section className="card requests-card">
      <header className="card-heading"><div><h2>{t(internal ? 'tickets' : 'requests')}</h2>
        {result.data && <p>{t('items', { count: result.data.total })}</p>}</div>
        <div className="list-controls">
          {internal && <label className="search-field"><Search size={17} />
            <input aria-label={t('search')} placeholder={t('search')} value={query}
              onChange={event => { setQuery(event.target.value); setPage(1) }} maxLength={120} /></label>}
          {(projects.length > 1 || internal) && <select aria-label={t('project')} value={project} onChange={event => {
            setProject(event.target.value); setExtra(current => ({ ...current, category: '' })); setPage(1)
          }}><option value="">{t('allProjects')}</option>
            {projects.map(item => <option key={item.id} value={item.id}>{item.name}</option>)}</select>}
          <select aria-label={t('status')} value={status} onChange={event => { setStatus(event.target.value); setPage(1) }}>
            <option value="">{t('allStatuses')}</option>
            {statuses.map(value => <option value={value} key={value}>{t((internal ? 'internal.' : 'status.') + value)}</option>)}
          </select>
          {internal && <Button variant="secondary" aria-expanded={expanded}
            onClick={() => setExpanded(!expanded)}><ListFilter size={16} />{t('filters')}</Button>}
        </div>
      </header>
      {internal && expanded && <form onSubmit={filters} className="advanced-filters">
        <Field label={t('priority')}><select name="priority" defaultValue={extra.priority ?? ''}>
          <option value="">{t('allPriorities')}</option>{priorities.map(item => <option key={item} value={item}>{t('priority.' + item)}</option>)}
        </select></Field>
        <Field label={t('category')}><select name="category" defaultValue={extra.category ?? ''}>
          <option value="">{t('allCategories')}</option>{categories.map(item => <option key={item.id} value={item.id}>
            {project ? item.name : item.project + ' · ' + item.name}</option>)}
        </select></Field>
        <Field label={t('from')}><input type="date" name="from" defaultValue={extra.from} /></Field>
        <Field label={t('to')}><input type="date" name="to" defaultValue={extra.to} /></Field>
        <Button type="submit">{t('filter')}</Button>
      </form>}
      {filtered && <div className="clear-filters"><Button variant="ghost" size="small" onClick={() => {
        setProject(''); setQuery(''); setStatus(''); setExtra({}); setPage(1); setExpanded(false)
      }}>{t('resetFilters')}</Button></div>}
      {result.error ? <ErrorMessage message={result.error} retry={result.reload} /> : !result.data ? <Loading /> :
        result.data.items.length ? <TicketTable items={result.data.items} internal={internal} /> :
          <Empty title={t(filtered ? 'noResults' : 'noTickets')} description={filtered || internal ? undefined : t('noTicketsHelp')} />}
      {result.data && result.data.last_page > 1 && <footer className="pagination">
        <span>{t('page', { page, total: result.data.last_page })}</span>
        <div><Button size="icon" variant="secondary" disabled={page === 1} aria-label={t('previous')}
          onClick={() => setPage(page - 1)}><ChevronLeft size={18} /></Button>
        <Button size="icon" variant="secondary" disabled={page === result.data.last_page} aria-label={t('next')}
          onClick={() => setPage(page + 1)}><ChevronRight size={18} /></Button></div>
      </footer>}
    </section>
  </div>
}

export function InternalDashboard() {
  const { t } = useTranslation()
  const result = useApi<Dashboard>('/dashboard')
  return <div className="page-stack">
    <PageHeading title={t('teamOverview')} description={t('teamIntro')} action={
      <Button asChild><Link to="/requests/new"><Plus size={18} />{t('newRequest')}</Link></Button>} />
    {result.error ? <ErrorMessage message={result.error} retry={result.reload} /> : !result.data ? <Loading /> :
      <>
        <div className="metrics">{Object.entries(result.data.counts).map(([metric, count]) =>
          <div className="card metric" key={metric}><span>{t('stat.' + metric)}</span><strong>{count}</strong></div>)}</div>
        <section className="card"><header className="card-heading"><h2>{t('byProject')}</h2></header>
          <div className="project-counts">{result.data.projects.map(project => <div key={project.id}>
            <ProjectName name={project.name} color={project.color} /><strong>{project.tickets_count}</strong>
          </div>)}</div>
        </section>
        <section className="card requests-card"><header className="card-heading"><h2>{t('recent')}</h2>
          <Button variant="secondary" size="small" asChild><Link to="/tickets">{t('tickets')}<ArrowRight size={15} /></Link></Button></header>
          {result.data.recent.length ? <TicketTable items={result.data.recent} internal /> : <Empty title={t('activityEmpty')} />}
        </section>
      </>}
  </div>
}

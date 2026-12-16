import { ArrowRight, Building2, MailPlus, Plus, Settings2, UsersRound } from 'lucide-react'
import { useState, type FormEvent, type ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { api, errorText, json } from '../api'
import { Back, Confirmation, Empty, ErrorMessage, Field, Loading, PageHeading, ProjectName } from '../components/Common'
import { Button } from '../components/ui/button'
import { useApi } from '../hooks/useApi'
import type { Account, ManagedUser, Member, Organization, Project, UploadLimits } from '../types'

function AdminForm({ submit, children, label }: {
  submit: (data: FormData) => Promise<void>; children: ReactNode; label?: string
}) {
  const { t } = useTranslation()
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [saved, setSaved] = useState(false)

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setError('')
    setSaved(false)
    setBusy(true)
    try {
      await submit(new FormData(event.currentTarget))
      setSaved(true)
    } catch (error) {
      setError(errorText(error))
    } finally {
      setBusy(false)
    }
  }

  return <form className="stack" onSubmit={save}>
    <ErrorMessage message={error} />{saved && <p className="feedback success" role="status">{t('saved')}</p>}
    {children}
    <div className="form-actions"><Button type="submit" disabled={busy}>{t(busy ? 'saving' : label ?? 'save')}</Button></div>
  </form>
}

export function ProjectsPage({ user, projects }: { user: Account; projects: Project[] }) {
  const { t } = useTranslation()
  const admin = user.internal_role === 'administrator'
  return <div className="page-stack"><PageHeading title={t('projects')} action={admin &&
    <Button asChild><Link to="/projects/new"><Plus size={18} />{t('newProject')}</Link></Button>} />
    {projects.length === 0 && <div className="card"><Empty title={t('noProjectsYet')} /></div>}
    <div className="admin-grid">{projects.map(project => <article className="card project-card" key={project.id}>
      <header><ProjectName name={project.name} color={project.color} /><span className="state">
        {t(project.is_active ? 'active' : 'archived')}</span></header>
      <span className="muted">{project.organization?.name} · {project.prefix}</span>
      {project.description && <p>{project.description}</p>}
      {project.can_manage && <Button variant="secondary" size="small" asChild><Link to={'/projects/' + project.id}>
        <Settings2 size={16} />{t('edit')}<ArrowRight size={15} /></Link></Button>}
    </article>)}</div>
  </div>
}

export function ProjectPage({ projects, refresh }: { projects: Project[]; refresh: () => void }) {
  const { t } = useTranslation()
  const { id } = useParams()
  const navigate = useNavigate()
  const existing = id ? projects.find(project => project.id === Number(id) && project.can_manage) : undefined
  const orgs = useApi<Organization[]>(id ? null : '/admin/organizations')

  if (id && !existing) return <ErrorMessage message={t('notFound')} />

  async function submit(fields: FormData) {
    const data: Record<string, unknown> = Object.fromEntries(fields)
    for (const key of ['modules', 'versions', 'categories']) {
      data[key] = [...new Set(String(data[key] ?? '').split('\n').map(value => value.trim()).filter(Boolean))]
    }
    for (const key of ['is_active', 'developer_priority']) data[key] = fields.has(key)
    await api('/admin/projects' + (id ? '/' + id : ''), json(id ? 'PATCH' : 'POST', data))
    refresh()
    if (!id) navigate('/projects')
  }

  return <div className="page-stack narrow"><Back to="/projects" label="projects" />
    <PageHeading title={existing?.name ?? t('newProject')} />
    <section className="card form-card">
      <AdminForm submit={submit} label={id ? 'save' : 'saveNew'}>
        <Field label={t('name')}><input name="name" required maxLength={150} defaultValue={existing?.name} /></Field>
        {!existing && <>
          <ErrorMessage message={orgs.error} retry={orgs.reload} />
          <Field label={t('organization')}><select name="organization_id" required defaultValue="">
            <option value="" disabled>{t('select')}</option>{orgs.data?.map(org => <option key={org.id} value={org.id}>{org.name}</option>)}
          </select></Field>
          {!orgs.error && orgs.data?.length === 0 && <Link className="text-link" to="/people">{t('newOrganization')}</Link>}
          <div className="field-grid">
            <Field label={t('identifier')}><input name="identifier" pattern="[a-zA-Z0-9_\-]+" required maxLength={70} /></Field>
            <Field label={t('prefix')}><input name="prefix" pattern="[A-Z][A-Z0-9]{1,11}" required maxLength={12} /></Field>
          </div>
        </>}
        <Field label={t('description')}><textarea name="description" rows={3} maxLength={5000} defaultValue={existing?.description ?? ''} /></Field>
        <Field label={t('color')}><select name="color" defaultValue={existing?.color ?? 'blue'}>
          {['blue', 'teal', 'purple', 'amber'].map(color => <option key={color} value={color}>{t('color.' + color)}</option>)}
        </select></Field>
        <label className="check-field"><input type="checkbox" name="is_active" defaultChecked={existing?.is_active ?? true} />{t('active')}</label>
        <label className="check-field"><input type="checkbox" name="developer_priority" defaultChecked={existing?.developer_priority} />{t('developerPriority')}</label>
        <div className="field-grid admin-values">
          <Field label={t('modules')} hint={t('listHint')}><textarea name="modules" rows={3} defaultValue={existing?.modules?.map(value => value.name).join('\n')} /></Field>
          <Field label={t('versions')} hint={t('listHint')}><textarea name="versions" rows={3} defaultValue={existing?.versions?.map(value => value.name).join('\n')} /></Field>
          <Field label={t('categories')} hint={t('listHint')}><textarea name="categories" rows={3} defaultValue={existing?.categories?.map(value => value.name).join('\n')} /></Field>
        </div>
      </AdminForm>
    </section>
    {existing && <ProjectMembers project={existing} />}
  </div>
}

function ProjectMembers({ project }: { project: Project }) {
  const { t } = useTranslation()
  const members = useApi<Member[]>('/admin/projects/' + project.id + '/members')
  const [remove, setRemove] = useState<Member | null>(null)
  const [error, setError] = useState('')

  async function change(username: string, member: boolean) {
    await api('/admin/projects/' + project.id + '/members/' + encodeURIComponent(username), json('PUT', { member }))
    members.reload()
  }

  return <section className="card detail-card"><header><h2><UsersRound size={18} />{t('members')}</h2></header>
    <ErrorMessage message={error || members.error} />
    <div className="admin-list">{members.data?.map(member => <div key={member.id} className="admin-row">
      <div><strong>{member.name}</strong><small>{member.username} · {t(member.internal_role ? 'role.' + member.internal_role : 'account.client')}</small></div>
      {member.account_mode !== 'shared' && <Button variant="ghost" size="small" onClick={() => setRemove(member)}>{t('removeMember')}</Button>}
    </div>)}</div>
    {members.data?.length === 0 && <p className="muted">{t('noMembers')}</p>}
    <Confirmation open={Boolean(remove)} label={t('removeMemberPrompt')} onClose={() => setRemove(null)}
      onConfirm={() => { if (remove) void change(remove.username, false).catch(error => setError(errorText(error))) }} />
    <AdminForm label="addMember" submit={async fields => { await change(String(fields.get('username')), true) }}>
      <Field label={t('username')}><input name="username" required maxLength={80} /></Field>
    </AdminForm>
  </section>
}

export function PeoplePage({ projects, account }: { projects: Project[]; account: Account }) {
  const { t } = useTranslation()
  const orgs = useApi<Organization[]>('/admin/organizations')
  const users = useApi<ManagedUser[]>('/admin/users')
  const [section, setSection] = useState<'users' | 'orgs'>('users')
  const [invite, setInvite] = useState(false)
  const [org, setOrg] = useState<Organization | 'new' | null>(null)
  const [edit, setEdit] = useState<ManagedUser | null>(null)
  const [confirm, setConfirm] = useState<ManagedUser | null>(null)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  async function update(user: ManagedUser, active: boolean) {
    setError('')
    try {
      await api('/admin/users/' + user.id, json('PATCH', { is_active: active }))
      users.reload()
    } catch (error) {
      setError(errorText(error))
    }
  }

  async function resend(user: ManagedUser) {
    setError('')
    setNotice('')
    try {
      await api('/admin/users/' + user.id + '/invitation', { method: 'POST' })
      setNotice(t('invitationsSent'))
    } catch (error) {
      setError(errorText(error))
    }
  }

  return <div className="page-stack">
    <PageHeading title={t('people')} action={<Button onClick={() => section === 'users' ? setInvite(!invite) : setOrg('new')}>
      {section === 'users' ? <MailPlus size={18} /> : <Plus size={18} />}{t(section === 'users' ? 'invite' : 'newOrganization')}</Button>} />
    <div className="section-switch">
      <Button variant={section === 'users' ? 'secondary' : 'ghost'} aria-pressed={section === 'users'} onClick={() => setSection('users')}><UsersRound size={16} />{t('people')}</Button>
      <Button variant={section === 'orgs' ? 'secondary' : 'ghost'} aria-pressed={section === 'orgs'} onClick={() => setSection('orgs')}><Building2 size={16} />{t('organizations')}</Button>
    </div>
    <ErrorMessage message={error} />{notice && <div className="feedback success" role="status">{notice}</div>}
    {section === 'users' ? <>
      {invite && <InviteForm projects={projects} organizations={orgs.data ?? []} onSaved={() => {
        setInvite(false); users.reload(); setNotice(t('invitationsSent'))
      }} />}
      {edit && <section className="card form-card narrow">
        <AdminForm key={edit.id} submit={async fields => {
          await api('/admin/users/' + edit.id, json('PATCH', {
            ...Object.fromEntries(fields),
            ...(edit.account_type === 'client' ? { organization_ids: fields.getAll('organization_ids').map(Number) } : {}),
          }))
          setEdit(null); users.reload()
          if (edit.id === account.id) window.location.reload()
        }}>
          <div className="field-grid">
            <Field label={t('name')}><input name="name" defaultValue={edit.name} maxLength={120} required /></Field>
            <Field label={t('username')}><input name="username" defaultValue={edit.username} maxLength={80} required /></Field>
            <Field label={t('email')}><input name="email" type="email" defaultValue={edit.email} maxLength={190} required /></Field>
            <Field label={t('language')}><select name="preferred_locale" defaultValue={edit.preferred_locale}>
              <option value="es">Español</option><option value="en">English</option>
            </select></Field>
          </div>
          {edit.account_type === 'internal' && edit.id !== account.id && <Field label={t('role')}>
            <select name="internal_role" defaultValue={edit.internal_role ?? 'developer'}>
              {['administrator', 'project_manager', 'developer'].map(role =>
                <option value={role} key={role}>{t('role.' + role)}</option>)}
            </select>
          </Field>}
          {edit.account_type === 'client' && <Field label={t('organizations')}>
            <select name="organization_ids" multiple defaultValue={edit.organizations.map(org => String(org.id))}>
              {orgs.data?.map(org => <option key={org.id} value={org.id}>{org.name}</option>)}
            </select>
          </Field>}
        </AdminForm>
      </section>}
      <section className="card detail-card"><h2>{t('people')}</h2>
        <ErrorMessage message={users.error} retry={users.reload} />
        {!users.data && !users.error && <Loading />}
        {users.data?.length === 0 && <Empty title={t('noUsers')} />}
        <div className="admin-list">{users.data?.map(user => <div className="admin-row" key={user.id}>
          <div><strong>{user.name}</strong><small>{user.username} · {user.email}</small>
            <small>{t(user.internal_role ? 'role.' + user.internal_role : 'account.client')}{user.account_mode && ' · ' + t('mode.' + user.account_mode)}
            {user.projects.length > 0 && ' · ' + user.projects.map(project => project.name).join(', ')}</small></div>
          <div className="admin-actions"><span className="state">{t(user.pending ? 'pending' : user.is_active ? 'active' : 'inactive')}</span>
            <Button variant="secondary" size="small" onClick={() => setEdit(user)}>{t('edit')}</Button>
            {user.pending ? <Button variant="ghost" size="small" onClick={() => void resend(user)}>{t('resend')}</Button> :
              user.id !== account.id && <Button variant="ghost" size="small"
                onClick={() => user.is_active ? setConfirm(user) : void update(user, true)}>{t(user.is_active ? 'deactivate' : 'activate')}</Button>}
          </div>
        </div>)}</div>
      </section>
    </> : <>
      {org && <section className="card form-card narrow">
        <AdminForm key={org === 'new' ? 'new' : org.id} label={org === 'new' ? 'saveNew' : 'save'} submit={async fields => {
          await api('/admin/organizations' + (org === 'new' ? '' : '/' + org.id),
            json(org === 'new' ? 'POST' : 'PATCH', Object.fromEntries(fields)))
          setOrg(null); orgs.reload()
        }}>
          <Field label={t('name')}><input name="name" defaultValue={org === 'new' ? '' : org.name} required maxLength={150} /></Field>
          <Field label={t('description')}><textarea name="description" defaultValue={org === 'new' ? '' : org.description ?? ''} rows={3} maxLength={5000} /></Field>
        </AdminForm>
      </section>}
      <section className="card detail-card"><h2>{t('organizations')}</h2>
        <ErrorMessage message={orgs.error} retry={orgs.reload} />
        {!orgs.data && !orgs.error && <Loading />}
        {orgs.data?.length === 0 && <Empty title={t('noOrganizations')} />}
        <div className="admin-list">{orgs.data?.map(item => <div className="admin-row" key={item.id}>
          <div><strong>{item.name}</strong>{item.description && <small>{item.description}</small>}</div>
          <Button variant="secondary" size="small" onClick={() => setOrg(item)}>{t('edit')}</Button></div>)}</div>
      </section>
    </>}
    <Confirmation open={Boolean(confirm)} label={t('deactivatePrompt')} onClose={() => setConfirm(null)}
      onConfirm={() => { if (confirm) void update(confirm, false) }} />
  </div>
}

function InviteForm({ projects, organizations, onSaved }: {
  projects: Project[]; organizations: Organization[]; onSaved: () => void
}) {
  const { t } = useTranslation()
  const [type, setType] = useState('client')
  const [mode, setMode] = useState('individual')
  const shared = type === 'client' && mode === 'shared'

  return <section className="card form-card narrow"><h2>{t('invite')}</h2>
    <AdminForm label="invite" submit={async fields => {
      const data = Object.fromEntries(fields)
      const projectIds = shared ? [fields.get('shared_project')].filter(Boolean) : fields.getAll('project_ids')
      await api('/admin/users', json('POST', {
        ...data, project_ids: projectIds.map(Number), organization_ids: fields.getAll('organization_ids').map(Number),
      }))
      onSaved()
    }}>
      <div className="field-grid">
        <Field label={t('name')}><input name="name" maxLength={120} required /></Field>
        <Field label={t('username')}><input name="username" maxLength={80} required /></Field>
        <Field label={t('email')}><input name="email" type="email" maxLength={190} required /></Field>
        <Field label={t('language')}><select name="preferred_locale"><option value="es">Español</option><option value="en">English</option></select></Field>
        <Field label={t('account')}><select name="account_type" value={type} onChange={event => setType(event.target.value)}>
          <option value="client">{t('account.client')}</option><option value="internal">{t('account.internal')}</option>
        </select></Field>
        {type === 'client' ? <Field label={t('accountMode')}><select name="account_mode" value={mode} onChange={event => setMode(event.target.value)}>
          <option value="individual">{t('mode.individual')}</option><option value="shared">{t('mode.shared')}</option>
        </select></Field> : <Field label={t('role')}><select name="internal_role">
          {['developer', 'project_manager', 'administrator'].map(role => <option key={role} value={role}>{t('role.' + role)}</option>)}
        </select></Field>}
      </div>
      {shared ? <Field label={t('project')}><select name="shared_project" required defaultValue="">
        <option value="" disabled>{t('select')}</option>{projects.map(project => <option key={project.id} value={project.id}>{project.name}</option>)}
      </select></Field> : <div className="field-grid">
        <Field label={t('projects')}><select name="project_ids" multiple>
          {projects.map(project => <option value={project.id} key={project.id}>{project.name}</option>)}</select></Field>
        {type === 'client' && <Field label={t('organizations')}><select name="organization_ids" multiple>
          {organizations.map(org => <option value={org.id} key={org.id}>{org.name}</option>)}</select></Field>}
      </div>}
    </AdminForm>
  </section>
}

export function SettingsPage() {
  const { t } = useTranslation()
  const settings = useApi<UploadLimits>('/admin/settings')
  return <div className="page-stack narrow"><PageHeading title={t('settings')} />
    <ErrorMessage message={settings.error} retry={settings.reload} />
    {!settings.data && !settings.error && <Loading />}
    {settings.data && <section className="card form-card">
      <h2>{t('uploadSettings')}</h2><p className="muted">{t('uploadSettingsHint')}</p>
      <AdminForm submit={async fields => {
        await api('/admin/settings', json('PATCH', Object.fromEntries(fields))); settings.reload()
      }}>
        <Field label={t('maxFiles')}><input type="number" name="max_files" min={1} max={20} required defaultValue={settings.data.max_files} /></Field>
        <Field label={t('maxKb')}><input type="number" name="max_kb" min={1} max={51200} required defaultValue={settings.data.max_kb} /></Field>
      </AdminForm>
    </section>}
  </div>
}

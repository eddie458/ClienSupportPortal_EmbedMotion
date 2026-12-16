import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, Navigate, Route, Routes, useLocation, useNavigate } from 'react-router-dom'
import { api, errorText, json, session, sessionExpired } from './api'
import { Empty, ErrorMessage, Loading } from './components/Common'
import { Button } from './components/ui/button'
import { useApi } from './hooks/useApi'
import { browserLocale, setBrowserLocale } from './i18n'
import { PortalLayout } from './layouts/PortalLayout'
import { PeoplePage, ProjectPage, ProjectsPage, SettingsPage } from './pages/Administration'
import { AuthPage } from './pages/AuthPage'
import { NewRequest, RequestSent } from './pages/NewRequest'
import { TicketDetail } from './pages/TicketDetail'
import { InternalDashboard, TicketList } from './pages/TicketList'
import type { Account, Locale, Project } from './types'

export function App() {
  const { i18n } = useTranslation()
  const navigate = useNavigate()
  const location = useLocation()
  const [user, setUser] = useState<Account | null | undefined>()
  const [error, setError] = useState('')
  const projects = useApi<Project[]>(user ? '/projects' : null)

  useEffect(() => {
    let mounted = true
    session().then(({ user }) => {
      if (mounted) applyUser(user)
    }).catch(error => { if (mounted) setError(errorText(error)) })
    const expired = () => applyUser(null)
    window.addEventListener(sessionExpired, expired)
    return () => { mounted = false; window.removeEventListener(sessionExpired, expired) }
  }, [])

  useEffect(() => { window.scrollTo(0, 0) }, [location.pathname])

  function applyUser(account: Account | null) {
    setUser(account)
    void i18n.changeLanguage(account && account.account_mode !== 'shared' ? account.preferred_locale : browserLocale())
  }

  async function change(locale: Locale) {
    setError('')
    try {
      if (user && user.account_mode !== 'shared') {
        const updated = await api<{ user: Account }>('/auth/locale', json('PATCH', { locale }))
        setUser(updated.user)
      } else {
        setBrowserLocale(locale)
      }
      await i18n.changeLanguage(locale)
    } catch (error) {
      setError(errorText(error))
    }
  }

  async function logout() {
    await api('/auth/logout', { method: 'POST' })
    applyUser(null)
    navigate('/login', { replace: true, state: null })
  }

  if (user === undefined) return error ? <div className="workspace">
    <ErrorMessage message={error} retry={() => window.location.reload()} /></div> : <Loading />

  if (!user) {
    const mode = location.pathname === '/forgot' ? 'forgot' : location.pathname === '/reset' ? 'reset' :
      location.pathname === '/invite' ? 'invite' : 'login'
    if (!['/login', '/forgot', '/reset', '/invite'].includes(location.pathname)) {
      return <Navigate to="/login" state={{ from: location.pathname + location.search }} replace />
    }
    return <AuthPage key={mode} mode={mode} changeLanguage={locale => void change(locale)} onLogin={account => {
      applyUser(account)
      const from = (location.state as { from?: string } | null)?.from
      navigate(from?.startsWith('/') && !from.startsWith('//') ? from : '/', { replace: true })
    }} />
  }

  const internal = user.account_type === 'internal'
  const admin = user.internal_role === 'administrator'
  const manager = admin || user.internal_role === 'project_manager'
  const available = projects.data ?? []
  const projectScreen = (element: React.ReactNode) => projects.error ? <ErrorMessage message={projects.error} retry={projects.reload} /> :
    projects.data ? element : <Loading />

  return <>
    {error && <ErrorMessage message={error} />}
    <Routes><Route element={<PortalLayout user={user} changeLanguage={locale => void change(locale)} logout={logout} />}>
      <Route index element={internal ? <InternalDashboard /> : projectScreen(<TicketList key="client" user={user} projects={available} />)} />
      <Route path="requests/new" element={projectScreen(<NewRequest user={user} projects={available} />)} />
      <Route path="requests/sent/:id" element={<RequestSent />} />
      <Route path="tickets/:id" element={<TicketDetail user={user} />} />
      {internal && <>
        <Route path="tickets" element={projectScreen(<TicketList key="internal" user={user} projects={available} />)} />
        <Route path="projects" element={projectScreen(<ProjectsPage user={user} projects={available} />)} />
      </>}
      {manager && <Route path="projects/:id" element={projectScreen(<ProjectPage projects={available} refresh={projects.reload} />)} />}
      {admin && <>
        <Route path="projects/new" element={<ProjectPage projects={available} refresh={projects.reload} />} />
        <Route path="people" element={projectScreen(<PeoplePage projects={available} account={user} />)} />
        <Route path="settings" element={<SettingsPage />} />
      </>}
      <Route path="login" element={<Navigate to="/" replace />} />
      <Route path="*" element={<Missing />} />
    </Route></Routes>
  </>
}

function Missing() {
  const { t } = useTranslation()
  return <div className="card"><Empty title={t('notFound')} action={<Button asChild><Link to="/">{t('goHome')}</Link></Button>} /></div>
}

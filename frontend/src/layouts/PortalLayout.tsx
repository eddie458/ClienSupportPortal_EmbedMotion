import { Bell, FolderKanban, LayoutDashboard, ListChecks, LogOut, Menu, Plus, Settings, UsersRound, X, type LucideIcon } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, NavLink, Outlet, useLocation } from 'react-router-dom'
import { api, displayDate, errorText } from '../api'
import { Brand, ErrorMessage, initials } from '../components/Common'
import { Language } from '../components/Language'
import { Button } from '../components/ui/button'
import { useApi } from '../hooks/useApi'
import type { Account, Locale, Notice } from '../types'

type NavigationItem = { to: string; label: string; Icon: LucideIcon }

function SideNavigation({ items, collapsed = false, onNavigate }: {
  items: NavigationItem[]; collapsed?: boolean; onNavigate?: () => void
}) {
  const { t } = useTranslation()
  return <nav className="side-nav" aria-label={t('navigation')}>
    {items.map(({ to, label, Icon }) => <NavLink key={to} to={to} end={to === '/'}
      title={collapsed ? t(label) : undefined} onClick={onNavigate}>
      <Icon size={18} aria-hidden="true" /><span className={collapsed ? 'sr-only' : undefined}>{t(label)}</span>
    </NavLink>)}
  </nav>
}

export function PortalLayout({ user, changeLanguage, logout }: {
  user: Account; changeLanguage: (locale: Locale) => void; logout: () => Promise<void>
}) {
  const { t, i18n } = useTranslation()
  const internal = user.account_type === 'internal'
  const admin = user.internal_role === 'administrator'
  const location = useLocation()
  const notices = useApi<Notice[]>('/notifications')
  const [open, setOpen] = useState(false)
  const [error, setError] = useState('')
  const [collapsed, setCollapsed] = useState(false)
  const [drawerOpen, setDrawerOpen] = useState(false)
  const drawer = useRef<HTMLDialogElement>(null)
  const unread = notices.data?.filter(notice => !notice.read_at).length ?? 0
  useEffect(() => { if (open) notices.reload() }, [open])
  useEffect(() => {
    setOpen(false)
    drawer.current?.close()
  }, [location.pathname])
  useEffect(() => {
    const desktop = window.matchMedia('(min-width: 1100px)')
    function closeOnDesktop(event: MediaQueryListEvent) {
      if (event.matches) drawer.current?.close()
    }
    desktop.addEventListener('change', closeOnDesktop)
    return () => desktop.removeEventListener('change', closeOnDesktop)
  }, [])

  const menu = internal ? [
    { to: '/', label: 'dashboard', Icon: LayoutDashboard },
    { to: '/tickets', label: 'tickets', Icon: ListChecks },
    { to: '/projects', label: 'projects', Icon: FolderKanban },
    ...(admin ? [{ to: '/people', label: 'people', Icon: UsersRound }, { to: '/settings', label: 'settings', Icon: Settings }] : []),
  ] : [
    { to: '/', label: 'requests', Icon: ListChecks },
    { to: '/requests/new', label: 'report', Icon: Plus },
  ]

  return <>
    <a className="skip-link" href="#main-content">{t('skip')}</a>
    <header className="portal-header"><div className="header-inner">
      <Button className="portal-menu-toggle desktop-menu-toggle" size="icon" variant="ghost"
        aria-controls="portal-sidebar" aria-expanded={!collapsed} aria-label={t(collapsed ? 'expandMenu' : 'collapseMenu')}
        onClick={() => setCollapsed(!collapsed)}><Menu size={21} /></Button>
      <Button className="portal-menu-toggle mobile-menu-toggle" size="icon" variant="ghost"
        aria-controls="portal-drawer" aria-expanded={drawerOpen} aria-haspopup="dialog" aria-label={t('openMenu')}
        onClick={() => {
          setOpen(false)
          drawer.current?.showModal()
          setDrawerOpen(true)
        }}><Menu size={21} /></Button>
      <Link className="brand-link" to="/"><Brand subtitle={internal ? 'internalPortal' : 'clientPortal'} /></Link>
      <div className="header-actions">
        <Language change={changeLanguage} />
        <div className="notice-wrapper" onKeyDown={event => { if (event.key === 'Escape') setOpen(false) }}>
          <Button size="icon" variant="ghost" aria-expanded={open} aria-label={t('notifications')} className="notice-button"
            onClick={() => setOpen(!open)}><Bell size={19} />{unread > 0 && <span className="notice-dot" />}</Button>
          {open && <section className="notices card" aria-label={t('notifications')}>
            <header><h2>{t('notifications')}</h2>{unread > 0 && <span>{t('unread', { count: unread })}</span>}</header>
            <ErrorMessage message={notices.error} retry={notices.reload} />
            {!notices.error && !notices.data && <p className="muted">{t('loading')}</p>}
            {notices.data?.length === 0 && <p className="muted">{t('notificationsEmpty')}</p>}
            {notices.data?.map(notice => <Link to={'/tickets/' + notice.ticket_id} key={notice.id}
              className={notice.read_at ? 'notice' : 'notice unread'} onClick={() => {
                setOpen(false)
                if (!notice.read_at) void api('/notifications/' + notice.id + '/read', { method: 'POST' })
                  .then(notices.reload).catch(error => setError(errorText(error)))
              }}><strong>{t('event.' + notice.event)}</strong>
              <span>{notice.ticket_number} · {displayDate(notice.created_at, i18n.language)}</span></Link>)}
          </section>}
        </div>
        <span className="header-divider" />
        <div className="avatar" title={user.name} aria-label={user.name}>{initials(user.name)}</div>
        <Button size="icon" variant="ghost" onClick={() => void logout().catch(error => setError(errorText(error)))}
          aria-label={t('logout')} title={t('logout')}><LogOut size={18} /></Button>
      </div>
    </div></header>
    <div className={collapsed ? 'portal-frame sidebar-collapsed' : 'portal-frame'}>
      <aside className="portal-sidebar card" id="portal-sidebar">
        <SideNavigation items={menu} collapsed={collapsed} />
      </aside>
      <main id="main-content" className="workspace" tabIndex={-1}>
        <ErrorMessage message={error} />
        <Outlet />
      </main>
    </div>
    <dialog className="portal-drawer" id="portal-drawer" ref={drawer} aria-labelledby="portal-drawer-title"
      onClose={() => setDrawerOpen(false)}
      onClick={event => { if (event.target === event.currentTarget) drawer.current?.close() }}>
      <div className="drawer-panel">
        <header className="drawer-header">
          <h2 id="portal-drawer-title">{t('navigation')}</h2>
          <Button size="icon" variant="ghost" aria-label={t('closeMenu')} autoFocus onClick={() => drawer.current?.close()}>
            <X size={20} />
          </Button>
        </header>
        <SideNavigation items={menu} onNavigate={() => drawer.current?.close()} />
      </div>
    </dialog>
  </>
}

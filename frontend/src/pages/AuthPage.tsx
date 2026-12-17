import { ArrowRight, Eye, EyeOff, KeyRound, MessageCircleMore } from 'lucide-react'
import { useId, useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useSearchParams } from 'react-router-dom'
import { api, errorText, json } from '../api'
import { Brand, ErrorMessage, Field } from '../components/Common'
import { Language } from '../components/Language'
import { Button } from '../components/ui/button'
import type { Account, Locale } from '../types'

type Mode = 'login' | 'forgot' | 'reset' | 'invite'

export function AuthPage({ mode, onLogin, changeLanguage }: {
  mode: Mode; onLogin: (account: Account) => void; changeLanguage: (locale: Locale) => void
}) {
  const { t } = useTranslation()
  const [query] = useSearchParams()
  const [busy, setBusy] = useState(false)
  const [visible, setVisible] = useState(false)
  const [error, setError] = useState('')
  const [success, setSuccess] = useState('')
  const passwordId = useId()
  const login = mode === 'login'
  const recovery = mode === 'forgot'
  const title = login ? 'login' : recovery ? 'recovery' : mode === 'invite' ? 'acceptInvitation' : 'newPassword'

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const fields = Object.fromEntries(new FormData(event.currentTarget))
    setBusy(true)
    setError('')
    try {
      if (login) {
        const response = await api<{ user: Account }>('/auth/login', json('POST', fields))
        onLogin(response.user)
      } else if (recovery) {
        await api('/auth/recovery', json('POST', fields))
        setSuccess('recoverySent')
      } else {
        const path = mode === 'invite' ? '/auth/invitations/accept' : '/auth/reset'
        await api(path, json('POST', { ...fields, token: query.get('token'), ...(mode === 'reset' ? { email: query.get('email') } : {}) }))
        setSuccess(mode === 'invite' ? 'invitationSuccess' : 'resetSuccess')
      }
    } catch (error) {
      setError(errorText(error))
    } finally {
      setBusy(false)
    }
  }

  return <div className="auth-page">
    <aside className="auth-aside">
      <Link to="/" className="brand-link"><Brand inverted /></Link>
      <div className="auth-aside-content"><div className="auth-symbol"><MessageCircleMore size={42} strokeWidth={1.5} /></div>
        <h2>{t('signInTitle')}</h2><p>{t('signInCaption')}</p></div>
      <div className="auth-orbit" aria-hidden="true" />
    </aside>
    <main className="auth-main">
      <div className="auth-controls"><div className="mobile-brand"><Brand /></div><Language change={changeLanguage} /></div>
      <div className="auth-form">
        <div className="auth-key"><KeyRound size={23} /></div><h1>{t(title)}</h1>
        {(login || recovery) && <p>{t(login ? 'loginHelp' : 'recoveryHelp')}</p>}
        {success ? <div className="stack"><div className="feedback success" role="status">{t(success)}</div>
          <Button variant="secondary" asChild><Link to="/login">{t('login')}</Link></Button></div> :
          <form onSubmit={submit} className="stack">
            <ErrorMessage message={error} />
            {login && <Field label={t('identity')}><input name="login" autoComplete="username" required maxLength={190} /></Field>}
            {recovery ? <Field label={t('email')}><input type="email" name="email" autoComplete="email" required maxLength={190} /></Field> : <>
              <div className="field">
                <label htmlFor={passwordId} className="field-label">{t(login ? 'password' : 'newPassword')}</label>
                <span className="password-field">
                  <input id={passwordId} type={visible ? 'text' : 'password'} name="password" required
                    minLength={login ? undefined : 12} maxLength={login ? 255 : 72}
                    autoComplete={login ? 'current-password' : 'new-password'} />
                  <Button variant="ghost" size="icon" aria-label={t(visible ? 'hidePassword' : 'showPassword')}
                    onClick={() => setVisible(!visible)}>{visible ? <EyeOff size={18} /> : <Eye size={18} />}</Button>
                </span>
                {!login && <small>{t('passwordHint')}</small>}
              </div>
              {!login && <Field label={t('confirmPassword')}><input type="password" name="password_confirmation" autoComplete="new-password" minLength={12} maxLength={72} required /></Field>}
            </>}
            <Button type="submit" disabled={busy}>{t(busy ? 'sending' : recovery ? 'sendLink' : login ? 'login' : 'save')}<ArrowRight size={17} /></Button>
            {login ? <Link className="text-link auth-link" to="/forgot">{t('forgot')}</Link> :
              <Link className="text-link auth-link" to="/login">{t('login')}</Link>}
          </form>}
      </div>
    </main>
  </div>
}

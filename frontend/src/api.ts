import i18n from './i18n'
import type { Account } from './types'

let csrf = ''
export const sessionExpired = 'portal:session-expired'

export class ApiError extends Error {
  constructor(public status: number, message: string, public fields?: Record<string, string[]>) {
    super(message)
  }
}

function headers() {
  return new Headers({ Accept: 'application/json', 'X-Portal-Locale': i18n.language })
}

export async function session() {
  const response = await fetch('/api/v1/auth/session', { headers: headers(), cache: 'no-store' })
  if (!response.ok) throw new ApiError(response.status, i18n.t('error'))
  const data = await response.json() as { csrf: string; user: Account | null }
  csrf = data.csrf
  return data
}

export async function api<T>(path: string, options: RequestInit = {}, retried = false): Promise<T> {
  const requestHeaders = headers()
  if (options.body && !(options.body instanceof FormData)) requestHeaders.set('Content-Type', 'application/json')

  if (options.method && options.method !== 'GET') {
    if (!csrf) await session()
    requestHeaders.set('X-CSRF-TOKEN', csrf)
  }

  const response = await fetch('/api/v1' + path, { ...options, headers: requestHeaders, cache: 'no-store' })
  if (response.status === 419 && !retried) {
    await session()
    return api(path, options, true)
  }
  if (response.status === 401) {
    csrf = ''
    window.dispatchEvent(new Event(sessionExpired))
  }
  if (response.status === 204) return undefined as T
  const data = await response.json().catch(() => null)
  if (!response.ok) {
    throw new ApiError(response.status, data?.message || i18n.t('error'), data?.errors)
  }
  if (data?.csrf) csrf = data.csrf
  return data as T
}

export function json(method: string, data: unknown): RequestInit {
  return { method, body: JSON.stringify(data) }
}

export function errorText(error: unknown): string {
  if (error instanceof ApiError) {
    const messages = Object.values(error.fields ?? {}).flat()
    return messages.length ? [...new Set(messages)].join(' ') : error.message
  }
  return i18n.t('error')
}

export function displayDate(value: string, locale: string, time = false) {
  const normalized = value.includes('T') ? value : value.replace(' ', 'T') + 'Z'
  const date = new Date(normalized)
  return Number.isNaN(date.getTime()) ? value : new Intl.DateTimeFormat(locale, {
    day: 'numeric', month: 'short', year: 'numeric', ...(time ? { hour: '2-digit', minute: '2-digit' } : {}),
  }).format(date)
}

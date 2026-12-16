import { useEffect, useState } from 'react'
import { api, errorText } from '../api'

export function useApi<T>(path: string | null) {
  const [result, setResult] = useState<{ path: string | null; data?: T; error?: string }>({ path: null })
  const [version, setVersion] = useState(0)
  useEffect(() => {
    if (!path) return
    const controller = new AbortController()
    api<T>(path, { signal: controller.signal })
      .then(data => setResult({ path, data }))
      .catch(error => { if (!controller.signal.aborted) setResult({ path, error: errorText(error) }) })
    return () => controller.abort()
  }, [path, version])

  return {
    data: path === result.path ? result.data : undefined,
    error: path === result.path ? result.error : undefined,
    reload: () => { setResult({ path: null }); setVersion(current => current + 1) },
  }
}

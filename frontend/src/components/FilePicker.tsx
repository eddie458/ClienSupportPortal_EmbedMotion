import { FileText, Paperclip, UploadCloud, X } from 'lucide-react'
import { useEffect, useRef, useState, type ClipboardEvent } from 'react'
import { useTranslation } from 'react-i18next'
import type { Attachment, UploadLimits } from '../types'
import { ErrorMessage } from './Common'
import { Button } from './ui/button'

function Preview({ file }: { file: File }) {
  const [src, setSrc] = useState('')
  useEffect(() => {
    if (!file.type.startsWith('image/')) return
    const url = URL.createObjectURL(file)
    setSrc(url)
    return () => URL.revokeObjectURL(url)
  }, [file])
  return src ? <img src={src} alt="" /> : <FileText size={20} />
}

export function useFiles(limits: UploadLimits) {
  const { t } = useTranslation()
  const [files, setFiles] = useState<File[]>([])
  const [error, setError] = useState('')
  function add(incoming: File[]) {
    const next = [...files]
    const issues = new Set<string>()

    for (let file of incoming) {
      if (!file.name.includes('.') && file.type === 'image/png') {
        file = new File([file], 'screenshot-' + Date.now() + '.png', { type: 'image/png' })
      }
      const extension = file.name.split('.').at(-1)?.toLowerCase() ?? ''
      if (!limits.extensions.includes(extension)) issues.add('fileType')
      else if (file.size > limits.max_kb * 1024) issues.add('fileSize')
      else if (next.length >= limits.max_files) issues.add('fileCount')
      else if (!next.some(other => other.name === file.name && other.lastModified === file.lastModified && other.size === file.size)) next.push(file)
    }

    setFiles(next)
    setError([...issues].map(issue => t(issue)).join(' '))
  }
  function paste(event: ClipboardEvent) {
    const incoming = [...event.clipboardData.files]
    if (incoming.length) { event.preventDefault(); add(incoming) }
  }
  function append(data: FormData) {
    files.forEach(file => data.append('files[]', file))
  }
  function reset() {
    setFiles([])
    setError('')
  }
  return { files, error, add, paste, append, reset, remove: (index: number) => {
    setError('')
    setFiles(current => current.filter((_, other) => other !== index))
  } }
}

export function FilePicker({ picker, limits }: { picker: ReturnType<typeof useFiles>; limits: UploadLimits }) {
  const { t, i18n } = useTranslation()
  const input = useRef<HTMLInputElement>(null)
  const [dragging, setDragging] = useState(false)
  return <div className="file-picker">
    <div className={'drop-zone' + (dragging ? ' dragging' : '')}
      onDragOver={event => { event.preventDefault(); setDragging(true) }}
      onDragLeave={() => setDragging(false)}
      onDrop={event => { event.preventDefault(); setDragging(false); picker.add([...event.dataTransfer.files]) }}>
      <UploadCloud size={23} className="drop-icon" />
      <div><strong>{t('dropFiles')}</strong>
        <small>{t('fileHint', { extensions: limits.extensions.join(', ').toUpperCase(), count: limits.max_files,
          size: new Intl.NumberFormat(i18n.language, { maximumFractionDigits: 2 }).format(limits.max_kb / 1024) })}</small></div>
      <input hidden type="file" multiple ref={input} aria-label={t('pickFiles')} accept={limits.extensions.map(ext => '.' + ext).join(',')}
        onChange={event => { picker.add([...(event.target.files ?? [])]); event.target.value = '' }} />
      <Button variant="secondary" size="small" onClick={() => input.current?.click()}><Paperclip size={16} />{t('pickFiles')}</Button>
    </div>
    <ErrorMessage message={picker.error} />
    {picker.files.map((file, index) => <div className="file-chip" key={file.name + index}>
      <Preview file={file} /><span>{file.name}</span><Button size="icon" variant="ghost" aria-label={t('removeFile', { name: file.name })}
        onClick={() => picker.remove(index)}><X size={16} /></Button></div>)}
  </div>
}

export function AttachmentList({ files }: { files: Attachment[] }) {
  return <div className="attachment-list">{files.map(file =>
    <a className="file-chip" href={'/api/v1/attachments/' + file.id + '/download'} key={file.id}>
      <Paperclip size={16} /><span>{file.original_name}</span>
    </a>)}</div>
}

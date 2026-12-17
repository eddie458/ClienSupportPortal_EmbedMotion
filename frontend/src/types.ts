export type Locale = 'es' | 'en'
export type Role = 'administrator' | 'project_manager' | 'developer'
export type Named = { id: number; name: string }
export type UploadLimits = { max_files: number; max_kb: number; extensions: string[] }
export type Account = Named & {
  account_type: 'client' | 'internal'
  account_mode: 'individual' | 'shared' | null
  internal_role: Role | null
  preferred_locale: Locale
  uploads: UploadLimits
}
export type Organization = Named & { description: string | null }
export type Project = Named & {
  identifier: string
  color: string
  description: string | null
  is_active: boolean
  organization_id?: number
  organization?: Named
  prefix?: string
  can_manage?: boolean
  developer_priority?: boolean
  modules?: Named[]
  versions?: Named[]
  categories?: Named[]
}
export const statuses = [
  'submitted', 'under_review', 'planned', 'in_progress', 'awaiting_client', 'testing',
  'resolved', 'closed', 'reopened', 'rejected', 'duplicate',
] as const
export const priorities = ['critical', 'high', 'medium', 'low'] as const
export type Status = typeof statuses[number]
export type Priority = typeof priorities[number]
export type RequestType = 'problem' | 'question' | 'change'
export const reportFrequencies = ['always', 'sometimes', 'once'] as const
type ReportDetails = Partial<{
  steps_to_reproduce: string
  reproduction_conditions: string
  actual_result: string
  expected_result: string
  frequency: typeof reportFrequencies[number]
  affected_area: string
  affected_version: string
  reported_environment: string
  impact: string
  intent: string
  expected: string
  actual: string
}>
export type TicketSummary = {
  id: number
  ticket_number: string
  title: string
  status: Status
  priority?: Priority
  request_type: RequestType
  project: Pick<Project, 'id' | 'name' | 'color' | 'identifier'>
  public_activity_at: string
  updated_at?: string
  created_at: string
}
export type Attachment = {
  id: number
  comment_id: number | null
  original_name: string
  visibility: 'public' | 'internal'
  mime: string
  size: number
}
export type Comment = {
  id: number
  body: string
  visibility: 'public' | 'internal'
  author_name: string
  author_display_name: string | null
  created_at: string
}
export type HistoryItem = {
  id: number
  event: string
  from_status: Status | null
  to_status: Status | null
  created_at: string
  actor?: string
  explanation?: string | null
  details?: string
}
export type Ticket = TicketSummary & {
  description: string
  additional_details: ReportDetails | null
  reporter_display_name: string | null
  resolved_at: string | null
  closed_at: string | null
  comments: Comment[]
  attachments: Attachment[]
  history: HistoryItem[]
  reporter?: Named & { username: string }
  internal_description?: string | null
  resolution_notes?: string | null
  target_date?: string | null
  related_ticket_id?: number | null
  assigned_to_user_id?: number | null
  category_id?: number | null
  module_id?: number | null
  version_id?: number | null
  tags?: string[]
  environment?: Record<string, string | null>
  developers?: Named[]
  categories?: Named[]
  modules?: Named[]
  versions?: Named[]
  can_assign?: boolean
  can_prioritize?: boolean
}
export type TicketPage = { items: TicketSummary[]; total: number; page: number; last_page: number }
export type Dashboard = { counts: Record<string, number>; projects: (Named & {color: string; tickets_count: number})[]; recent: TicketSummary[] }
export type Notice = { id: number; ticket_id: number; ticket_number: string; event: string; read_at: string | null; created_at: string }
export type Member = Pick<Account, 'id' | 'name' | 'account_type' | 'account_mode' | 'internal_role'> & { username: string; is_active: boolean }
export type ManagedUser = Member & { email: string; preferred_locale: Locale; projects: Named[]; organizations: Named[]; pending: boolean }

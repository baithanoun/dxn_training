// Mirrors API Resources (UserResource, Admin/*Resource). All ids are strings.
export type Role = "SUPER_ADMIN" | "ADMIN" | "LEADER" | "TRAINEE"
export type ContentStatus = "draft" | "published"
export type LevelType = "lesson" | "quiz" | "chat_battle" | "match_pairs" | "order_sequence"

// Mirrors GET/PUT /api/admin/settings; keys stay snake_case as the API sends them.
export interface AppSettings {
  app_name: string
  team_name: string
  team_tagline: string | null
  team_bio: string | null
  team_welcome: string | null
  app_download_url: string | null
  app_version: string | null
  default_language: "ar"
  maintenance_mode: boolean
  xp_lesson_default: number
  hearts_default: number
  heart_refill_hours: number
  streak_reminder_days: number
  xp_first_try_multiplier: number
  xp_replay_ratio: number
  session_minutes: number
  quiz_rate_limit_per_minute: number
  analytics_retention_days: number
  requires_member_id: boolean
  unlock_mode: "sequential" | "free"
  review_enabled: boolean
  review_session_size: number
  logo_url: string | null
  brand_primary_color: string | null
  brand_secondary_color: string | null
}

export interface User {
  id: string
  fullName: string
  email: string | null
  phone: string | null
  dxnId: string | null
  role: Role
  gender: "MALE" | "FEMALE" | null
  sponsorId: string | null
  totalXp: number
  currentStreak: number
  hearts: number
  gems: number
  isActive: boolean
  tenantId: string | null
  tenantName: string | null
  tenantCode: string | null
  tenantIsDefault: boolean
  tenantLogoUrl: string | null
}

// Mirrors Super\TenantResource.
export interface Tenant {
  id: string
  name: string
  code: string
  status: "active" | "suspended"
  isDefault: boolean
  logoUrl: string | null
  brandPrimaryColor: string | null
  brandSecondaryColor: string | null
  usersCount: number
  createdAt: string | null
}

export interface Level {
  id: string
  skillId: string
  title: string
  type: LevelType
  passThreshold: number
  xpReward: number
  orderIndex: number
  isFinalQuiz: boolean
  status: ContentStatus
  cardsCount?: number
  roundsCount?: number
}

export interface Skill {
  id: string
  sectionId: string
  title: string
  icon: string | null
  orderIndex: number
  status: ContentStatus
  levels?: Level[]
}

export interface Section {
  id: string
  title: string
  description: string | null
  orderIndex: number
  bagId: string | null
  certificateTitle: string | null
  requiredSectionId: string | null
  status: ContentStatus
  skills?: Skill[]
}

export type CardMediaType = "image" | "video" | "audio" | "pdf" | "word" | "youtube"

/** A media item and a lesson card while they are being edited (no server ids). */
export interface CardMediaRow {
  type: CardMediaType
  url: string
}

export interface CardRow {
  key: number
  title: string
  body: string
  tip: string
  media: CardMediaRow[]
}

export interface CardMediaItem {
  id: string
  type: CardMediaType
  url: string
  orderIndex: number
}

export interface Card {
  id: string
  title: string
  body: string
  tip: string | null
  mediaUrl: string | null
  media: CardMediaItem[]
  orderIndex: number
}

export interface RoundOption {
  id: string
  text: string
  isCorrect: boolean
  isNeutral: boolean
  trustImpact: number
  feedback: string | null
  xpBonus: number
  orderIndex: number
}

export interface Round {
  id: string
  title: string
  prompt: string
  initialTrust: number
  orderIndex: number
  options: RoundOption[]
}

export interface LevelDetail extends Level {
  cards: Card[]
  rounds: Round[]
}

// Mirrors Admin\AdminUserResource. Roles are serialized uppercase; ids stay strings.
export interface AdminUser {
  id: string
  fullName: string
  email: string | null
  phone: string | null
  dxnId: string | null
  role: Role
  gender: "MALE" | "FEMALE" | null
  leaderId: string | null
  leaderName: string | null
  totalXp: number
  currentStreak: number
  lastActivityDate: string | null
  isActive: boolean
  certificatesCount: number
  createdAt: string | null
  tenantName?: string | null
  tenantId?: string | null
}

export interface AdminCertificate {
  sectionId: string
  sectionTitle: string | null
  code: string
  issuedAt: string | null
}

// Shape returned by GET admin/users/{id} for published sections.
export interface SectionProgress {
  sectionId: string
  sectionTitle: string
  completedLevels: number
  totalLevels: number
  progressPercent: number
}

export interface AdminUserDetail extends AdminUser {
  certificates: AdminCertificate[]
  sectionsProgress: SectionProgress[]
}

export interface Paginated<T> {
  data: T[]
  meta: {
    page: number
    perPage: number
    total: number
    lastPage: number
  }
}

// Mirrors Admin\TeamController@index (leaderName added alongside the leader object).
export interface TeamSummary {
  leaderId: string
  leader: AdminUser
  leaderName: string
  members: number
  completion: number
  activeToday: number
}

export interface TeamMember extends AdminUser {
  progressPercent: number
}

export interface TeamDetail {
  leader: AdminUser
  members: TeamMember[]
}

// Mirrors Admin\DashboardController@overview.
export interface OverviewStat {
  title: string
  value: number | string
  change: number
  changeType: "up" | "down"
  icon: string
}

export interface OverviewActivity {
  date: string
  sessions: number
  activeUsers: number
}

export interface FailedSkill {
  name: string
  failureRate: number
}

export interface InactiveUser {
  id: string
  name: string
  lastActive: string | null
  xp: number
  role: Role
}

export interface CertificateCount {
  sectionId: string
  title: string
  issuedCount: number
}

export interface BagProgress {
  sectionId: string
  title: string
  percent: number
}

export interface DashboardOverview {
  stats: OverviewStat[]
  activity: OverviewActivity[]
  failedSkills: FailedSkill[]
  inactiveUsers: InactiveUser[]
  certificatesBySection: CertificateCount[]
  bagsProgress: BagProgress[]
}

// Mirrors Admin\DashboardController@analytics.
// Mirrors Admin\AuditLogController@index.
export interface AuditEntry {
  id: string
  actorId: string | null
  actorName: string | null
  method: string
  path: string
  route: string | null
  targetId: string | null
  payload: Record<string, unknown> | null
  status: number
  ip: string | null
  createdAt: string | null
}

export interface AnalyticsSummary {
  title: string
  value: string
  change: number
}

export interface FunnelStep {
  name: string
  value: number
}

export interface FailedQuestion {
  id: string
  question: string
  attempts: number
  errorRate: number
  avgTime: string
  skillTitle: string
}

export interface RetentionDay {
  day: string
  rate: number
}

export interface AnalyticsData {
  summary: AnalyticsSummary[]
  funnel: FunnelStep[]
  failedQuestions: FailedQuestion[]
  retention: RetentionDay[]
}

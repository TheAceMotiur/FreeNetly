export type EngineKey =
    | 'hybrid'
    | 'apache'
    | 'nginx'
    | 'openlitespeed'
    | 'lighttpd';

export type ProtocolKey = 'ftp' | 'ftps' | 'sftp';

export type StatusKey = 'active' | 'suspended';

export type UserRoleKey = 'admin' | 'reseller' | 'user';

export interface LimitSummary {
    used: number;
    limit: number;
    percent?: number;
    state?: LimitState;
}

export type LimitState = 'ok' | 'warning' | 'full';

export interface Pagination {
    page: number;
    lastPage: number;
    total: number;
    from: number | null;
    to: number | null;
}

export interface LimitForm {
    websites: string;
    databases: string;
    mailboxes: string;
    ftp_accounts: string;
    disk_mb: string;
    bandwidth_mb?: string;
    inodes?: string;
}

export interface UserRow {
    id: number;
    name: string;
    email: string;
    username?: string | null;
    homeDirectory?: string | null;
    parentId?: number | null;
    parentName?: string | null;
    serverName?: string | null;
    maxAccounts?: number | null;
    clientCount?: number;
    role: UserRoleKey;
    roleLabel: string;
    suspended: boolean;
    lastLogin: string | null;
    createdAt: string | null;
    planId?: number | null;
    planName?: string | null;
    counts: {
        websites: number;
        databases: number;
        mailboxes: number;
        ftpAccounts: number;
    };
    limits: {
        websites: number;
        databases: number;
        mailboxes: number;
        ftp_accounts: number;
        disk_mb: number;
    };
}

export interface AccountUser {
    id: number;
    name: string;
    email: string;
    role: UserRoleKey;
    roleLabel: string;
    lastLogin: string | null;
    createdAt: string | null;
}

export interface AccountOption {
    id: number;
    name: string;
    email: string;
    username?: string | null;
}

export interface AdminSummary {
    users: number;
    admins: number;
    suspended: number;
    installs: number;
}

export interface ActivityEntry {
    id: number;
    actor: string;
    action: string;
    description: string;
    createdAt: string | null;
    timeAgo: string | null;
}

export interface EngineOption {
    value: EngineKey;
    label: string;
    tagline: string;
    port: number;
    configDirectory: string;
    configExtension: string;
    restartCommand: string;
    supportsHttp2: boolean;
    phpHandler: string;
}

export interface EngineSummary extends EngineOption {
    count: number;
}

export interface DatabaseEngineOption {
    value: 'mysql' | 'mariadb';
    label: string;
    tagline: string;
    port: number;
    serverBinary: string;
}

export interface DatabaseEngineSummary extends DatabaseEngineOption {
    count: number;
}

export interface ProtocolOption {
    value: ProtocolKey;
    label: string;
    tagline: string;
    port: number;
    isEncrypted: boolean;
}

export interface WebsiteRow {
    id: number;
    domain: string;
    engine: EngineKey;
    engineLabel: string;
    documentRoot: string;
    phpVersion: string;
    port: number;
    sslEnabled: boolean;
    forceHttps: boolean;
    gzipEnabled: boolean;
    status: StatusKey;
    statusLabel: string;
    owner: string | null;
    userId: number | null;
    accountName: string | null;
    notes: string | null;
    configPath: string;
    createdAt: string | null;
}

export interface DatabaseRow {
    id: number;
    name: string;
    engine: 'mysql' | 'mariadb';
    engineLabel: string;
    username: string;
    charset: string;
    sizeMb: number;
    dumpAt?: string | null;
    hasDump?: boolean;
    users?: number;
    userRows?: Array<{ id: number; username: string; host: string | null; privileges: string[] }>;
    phpmyadminUrl?: string;
    status: StatusKey;
    statusLabel: string;
    createdAt: string | null;
}

export interface MailRow {
    id: number;
    email: string;
    domain: string;
    quotaMb: number;
    forwardTo: string | null;
    forwarder?: boolean;
    autoresponder?: string | null;
    autoresponderSubject?: string | null;
    spamFilter?: boolean;
    usedMb?: number;
    percent?: number;
    checkedAt?: string | null;
    status: StatusKey;
    statusLabel: string;
    createdAt: string | null;
}

export interface FtpRow {
    id: number;
    username: string;
    homeDirectory: string;
    protocol: ProtocolKey;
    protocolLabel: string;
    port: number;
    quotaMb: number;
    status: StatusKey;
    statusLabel: string;
    createdAt: string | null;
}

export interface ServiceStatus {
    key: string;
    label: string;
    category: string;
    binaries: string[];
    path: string | null;
    installed: boolean;
}

export interface ServiceSummary {
    installed: number;
    total: number;
    categories: Array<{ name: string; services: ServiceStatus[] }>;
}

export interface RuntimeInfo {
    php: string;
    laravel: string;
    host: string;
    os: string;
    panelVersion: string;
}

export interface DomainOption {
    id: number;
    domain: string;
}

export interface UsageStat {
    used: number;
    limit: number;
}

export interface AccountInfo {
    name: string;
    email: string;
    role: UserRoleKey;
    roleLabel: string;
    domain: string | null;
    lastLogin: string | null;
    activeSince: string | null;
}

export interface StackComponent {
    key: string;
    label: string;
    icon: string;
    version: string;
    package: string;
    port: number | null;
    installed: boolean;
    path: string | null;
    detected: string | null;
}

export interface StackFeature {
    label: string;
    value: string;
}

export interface StackDefinition {
    value: 'hybrid';
    label: string;
    tagline: string;
    description: string;
    engine: EngineKey;
    engineLabel: string;
    components: StackComponent[];
    features: StackFeature[];
}

export interface InstalledStack {
    installed: boolean;
    hostActions: boolean;
    stack: 'hybrid' | null;
    label: string | null;
    tagline: string | null;
    description: string | null;
    engine: EngineKey | null;
    engineLabel: string | null;
    method: string | null;
    methodLabel: string | null;
    installedAt: string | null;
    components: Array<{
        key: string;
        label: string;
        version: string;
        expected: string | null;
    }>;
    available: Record<string, boolean>;
    phpVersions: string[];
    databaseEngine: 'mysql' | 'mariadb' | null;
    databaseEngines: string[];
    ftpProtocols: ProtocolKey[];
    features: StackFeature[];
}

export interface InstallStep {
    key: string;
    label: string;
    status: string;
    detail: string;
    command?: string;
    output?: string;
    exit?: number;
}

export interface StackInstallRecord {
    id: number;
    label: string;
    mode: string;
    method: string;
    status: string;
    message: string | null;
    converted: number;
    realigned: number;
    progress: number;
    stage: string | null;
    running: boolean;
    hostApplied: boolean;
    logPath: string | null;
    createdAt: string | null;
    finishedAt: string | null;
    steps: InstallStep[];
}

export interface StackHealthRow {
    key: string;
    label: string;
    version: string;
    detected: string | null;
    expected: string | null;
    path: string | null;
    port: number | null;
    listening: boolean | null;
    drift: boolean;
    status: string;
}

export interface StackHealthReport {
    components: StackHealthRow[];
    running: number;
    total: number;
    checkedAt: string | null;
}

export interface FlashProps {
    success: string | null;
    error: string | null;
    info?: string | null;
    secret: string | null;
    dryRun?: string[];
}

export interface PlanRow {
    id: number;
    name: string;
    notes: string | null;
    limits: Record<string, number | null>;
    isReseller?: boolean;
    maxAccounts?: number | null;
    priceCents?: number;
    dnsTemplate?: string;
    users: number;
}

export interface PlanOption {
    id: number;
    name: string;
    limits: Record<string, number | null>;
}

export interface LoginRow {
    id: number;
    browser: string;
    ip: string | null;
    successful: boolean;
    at: string | null;
    timeAgo: string | null;
}

export interface SessionRow {
    id: string;
    ip: string | null;
    browser: string;
    lastSeen: string;
}

export interface AccountResourceRow {
    id: number;
    name: string;
    status: string;
    detail: string;
}

export interface RecentActionRow {
    id: number;
    action: string;
    description: string;
    timeAgo: string | null;
}

export interface SslStatus {
    status: string;
    label: string;
    issuer: string | null;
    expiresAt: string | null;
    daysLeft: number | null;
    path: string;
}

export interface SiteLog {
    available: boolean;
    path: string | null;
    lines: string[];
    directory: string;
}

export interface WebsiteBackupRow {
    id: number;
    filename: string;
    size: string;
    createdAt: string | null;
    files?: number;
    checkedAt?: string | null;
    checkStatus?: string | null;
    checkResult?: string | null;
}

export interface ClientRow {
    id: number;
    username: string | null;
    name: string;
    email: string;
    suspended: boolean;
    planId: number | null;
    planName: string | null;
    limits: {
        websites: number;
        databases: number;
        mailboxes: number;
        ftp_accounts: number;
        disk_mb: number;
    };
    counts: {
        websites: number;
        databases: number;
        mailboxes: number;
        ftp_accounts: number;
    };
    createdAt: string | null;
}

export interface ClientQuota {
    used: number;
    quota: number;
}

export interface PlanChoice {
    id: number;
    name: string;
    limits: Record<string, number | null>;
    assignable: boolean;
}

export interface ApiTokenRow {
    id: number;
    name: string;
    abilities: string[];
    allowedIps?: string[];
    lastUsed: string | null;
    expiresAt: string | null;
    createdAt: string | null;
}

export interface BrandingProps {
    company: string;
    support_email: string | null;
    brand_color: string;
    panel_domain: string | null;
}

export interface ServerRow {
    id: number;
    name: string;
    hostname: string;
    ip: string | null;
    maxAccounts: number | null;
    notes: string | null;
    isDefault: boolean;
    accounts: number;
}

export interface HostTaskRow {
    id: number;
    kind: string;
    label: string;
    command: string;
    status: string;
    output: string | null;
    attempts: number;
    ranAt: string | null;
    createdAt: string | null;
    waitingHours?: number | null;
    website: string | null;
    account: string | null;
    server?: string | null;
}

export interface ApiCallRow {
    id: number;
    method: string;
    path: string;
    status: number;
    ip: string | null;
    token: string | null;
    account: string | null;
    at: string | null;
}

export interface DnsRecordRow {
    id: number;
    name: string;
    type: string;
    content: string;
    ttl: number;
    priority: number | null;
}

export interface FileEntry {
    name: string;
    path: string;
    directory: boolean;
    size: number;
    modified: string;
    writable: boolean;
}

export interface AppInstallRow {
    id: number;
    app: string;
    version: string | null;
    status: string;
    adminUrl: string | null;
    database: string | null;
    createdAt: string | null;
}

export interface CronRunRow {
    id: number;
    exitCode: number | null;
    failed: boolean;
    at: string | null;
    output: string | null;
}

export interface CronJobRow {
    id: number;
    label: string;
    schedule: string;
    command: string;
    enabled: boolean;
    lastRunAt: string | null;
    runs?: CronRunRow[];
}

export interface UsagePoint {
    captured_on: string;
    visits: number;
    bandwidth_mb: number;
}

export interface TrafficStats {
    available: boolean;
    hits: number;
    bytes: number;
    unique: number;
    topPages: Array<{ path: string; hits: number }>;
    statuses: Record<string, number>;
    referrers: Array<{ host: string; hits: number }>;
}

export interface PreviewInfo {
    url: string | null;
    supported: boolean;
    host: string | null;
}

export interface UptimeSummary {
    available: boolean;
    total: number;
    up: number;
    availability: number;
    last: {
        ok: boolean;
        at: string | null;
        status: number | null;
        ms: number | null;
        error: string | null;
    } | null;
}

export interface MaintenanceInfo {
    on: boolean;
    note: string | null;
    ips: string[];
    supported: boolean;
}

export interface PoolRow {
    used: number;
    limit: number;
    percent: number;
    sold: number;
}

export interface WhmcsInfo {
    endpoint: string;
    host: string;
    port: number;
    secure: boolean;
    username: string;
}

export interface HostCommandRow {
    id: number;
    key: string;
    label: string;
    status: string;
    detail: string;
    command: string | null;
}

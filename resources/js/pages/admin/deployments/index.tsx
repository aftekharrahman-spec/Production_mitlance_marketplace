import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import {
    Activity,
    AlertTriangle,
    BookOpen,
    CheckCircle2,
    Clock,
    Copy,
    Database,
    ExternalLink,
    GitBranch,
    GitCommit,
    KeyRound,
    Play,
    RefreshCw,
    Rocket,
    Save,
    Server,
    ShieldCheck,
    Terminal,
    Trash2,
    Webhook,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';

interface DeploymentSettingsState {
    provider: string;
    github_repo: string;
    deploy_branch: string;
    ssh_host: string;
    ssh_port: number;
    ssh_username: string;
    ssh_target_dir: string;
    php_binary: string;
    composer_binary: string;
    auto_migrate: boolean;
    auto_optimize: boolean;
    auto_health_check: boolean;
    webhook_secret: string;
    ssh_public_key: string | null;
}

interface EnvironmentMeta {
    app_env: string;
    app_url: string;
    php_version: string;
    laravel_version: string;
    git_branch: string;
    git_commit: string;
    webhook_url: string;
}

interface MigrationsMeta {
    total_files: number;
    applied_count: number;
    pending_count: number;
    pending_files: string[];
    recent_applied: Array<{
        migration: string;
        batch: number;
    }>;
    database_driver: string;
}

interface DeploymentLogItem {
    id: number;
    trigger_source: string;
    environment: string;
    branch: string;
    commit_sha: string | null;
    commit_message: string | null;
    actor: string | null;
    status: 'running' | 'succeeded' | 'failed';
    migrations_ran: string[];
    migrations_count: number;
    duration_ms: number;
    output_log: string | null;
    started_at: string | null;
    finished_at: string | null;
}

interface GeneratedKeyPair {
    public_key: string;
    private_key: string;
    algorithm: string;
}

interface Props {
    settings: DeploymentSettingsState;
    environment: EnvironmentMeta;
    migrations: MigrationsMeta;
    logs: DeploymentLogItem[];
    generatedKeyPair?: GeneratedKeyPair | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Admin Console', href: '/admin' },
    { title: 'CI/CD & Hostinger Deploy', href: '/admin/deployments' },
];

type TabKey = 'overview' | 'config' | 'credentials' | 'guide';

export default function AdminDeploymentsIndex({ settings, environment, migrations, logs, generatedKeyPair }: Props) {
    const [activeTab, setActiveTab] = useState<TabKey>(generatedKeyPair ? 'credentials' : 'overview');
    const [expandedLogId, setExpandedLogId] = useState<number | null>(logs[0]?.id ?? null);
    const [runningMode, setRunningMode] = useState<string | null>(null);
    const [generatingKey, setGeneratingKey] = useState(false);

    const form = useForm({
        provider: settings.provider,
        github_repo: settings.github_repo,
        deploy_branch: settings.deploy_branch,
        ssh_host: settings.ssh_host,
        ssh_port: settings.ssh_port,
        ssh_username: settings.ssh_username,
        ssh_target_dir: settings.ssh_target_dir,
        php_binary: settings.php_binary,
        composer_binary: settings.composer_binary,
        auto_migrate: settings.auto_migrate,
        auto_optimize: settings.auto_optimize,
        auto_health_check: settings.auto_health_check,
    });

    const copyText = (value: string, label: string) => {
        if (!value) {
            toast.error(`Nothing to copy for ${label}`);
            return;
        }
        navigator.clipboard?.writeText(value);
        toast.success(`${label} copied to clipboard`);
    };

    const triggerPipeline = (mode: 'full' | 'migrate_only' | 'optimize_only' | 'health_only') => {
        setRunningMode(mode);
        router.post(
            route('admin.deployments.run'),
            { mode },
            {
                preserveScroll: true,
                onFinish: () => setRunningMode(null),
            },
        );
    };

    const handleGenerateSshKey = () => {
        setGeneratingKey(true);
        router.post(
            route('admin.deployments.ssh-key'),
            {},
            {
                preserveScroll: true,
                onSuccess: () => setActiveTab('credentials'),
                onFinish: () => setGeneratingKey(false),
            },
        );
    };

    const githubSecretsList = [
        {
            name: 'HOSTINGER_SSH_HOST',
            value: form.data.ssh_host || 'e.g. 145.223.xx.xx (From Hostinger hPanel -> SSH Access)',
            ready: Boolean(form.data.ssh_host),
            desc: 'Hostinger server IP address or hostname',
        },
        {
            name: 'HOSTINGER_SSH_PORT',
            value: String(form.data.ssh_port || 65002),
            ready: true,
            desc: 'Hostinger SSH port (65002 for Shared/Cloud hPanel, 22 for VPS)',
        },
        {
            name: 'HOSTINGER_SSH_USER',
            value: form.data.ssh_username || 'u388444897',
            ready: Boolean(form.data.ssh_username),
            desc: 'Hostinger SSH username (u388444897)',
        },
        {
            name: 'HOSTINGER_SSH_PRIVATE_KEY',
            value: generatedKeyPair?.private_key || 'Generate an SSH Keypair above to copy the Private Key',
            ready: Boolean(generatedKeyPair?.private_key || settings.ssh_public_key),
            desc: 'Full OpenSSH Private Key (-----BEGIN ... PRIVATE KEY-----)',
        },
        {
            name: 'HOSTINGER_TARGET_DIR',
            value: form.data.ssh_target_dir,
            ready: Boolean(form.data.ssh_target_dir),
            desc: 'Absolute path to your Laravel project root on Hostinger',
        },
        {
            name: 'HOSTINGER_DB_DATABASE',
            value: 'u388444897_production',
            ready: true,
            desc: 'Hostinger MySQL Database Name',
        },
        {
            name: 'HOSTINGER_DB_USERNAME',
            value: 'u388444897_production',
            ready: true,
            desc: 'Hostinger MySQL Database Username',
        },
        {
            name: 'HOSTINGER_DB_PASSWORD',
            value: 'Set your Hostinger MySQL password in GitHub Secrets',
            ready: true,
            desc: 'Hostinger MySQL Database Password (auto-injected into .env)',
        },
        {
            name: 'HOSTINGER_PHP_BIN',
            value: form.data.php_binary || 'php',
            ready: true,
            desc: 'PHP CLI binary on Hostinger (default: php)',
        },
    ];

    const sshConnectCommand = `ssh -p ${form.data.ssh_port || 65002} ${form.data.ssh_username || 'u123456789'}@${form.data.ssh_host || 'YOUR_HOSTINGER_IP'}`;
    const firstTimeCloneCommands = `cd ${form.data.ssh_target_dir}
git clone https://github.com/${form.data.github_repo}.git .
cp .env.example .env
${form.data.composer_binary || 'composer'} install --no-dev --optimize-autoloader
${form.data.php_binary || 'php'} artisan key:generate
${form.data.php_binary || 'php'} artisan migrate --force --seed
${form.data.php_binary || 'php'} artisan storage:link`;

    return (
        <AppLayout panel="admin" breadcrumbs={breadcrumbs}>
            <Head title="CI/CD & Hostinger Deployment — Admin" />

            <div className="mx-auto flex w-full max-w-7xl flex-col gap-6 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-col justify-between gap-4 rounded-2xl border bg-gradient-to-r from-slate-950 via-slate-900 to-indigo-950 p-6 text-white shadow-lg lg:flex-row lg:items-center">
                    <div className="space-y-1.5">
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge className="bg-emerald-500/20 text-emerald-300 hover:bg-emerald-500/20">
                                <Rocket className="mr-1.5 size-3.5" />
                                Hostinger SSH CI/CD Engine
                            </Badge>
                            <Badge variant="outline" className="border-white/20 text-slate-200">
                                <GitBranch className="mr-1 size-3" />
                                {environment.git_branch} @ {environment.git_commit}
                            </Badge>
                            {migrations.pending_count === 0 ? (
                                <Badge className="bg-sky-500/20 text-sky-300">
                                    <CheckCircle2 className="mr-1 size-3" />
                                    DB Schema Synced ({migrations.applied_count} tables/migrations)
                                </Badge>
                            ) : (
                                <Badge className="bg-amber-500/20 text-amber-300">
                                    <AlertTriangle className="mr-1 size-3" />
                                    {migrations.pending_count} Pending Migration(s)
                                </Badge>
                            )}
                        </div>
                        <h1 className="text-2xl font-bold tracking-tight">CI/CD & Hostinger Automated Deployment Studio</h1>
                        <p className="max-w-3xl text-sm text-slate-300">
                            Push-to-deploy GitHub Actions pipeline over SSH with automatic database schema migration (
                            <code className="rounded bg-white/10 px-1.5 py-0.5 text-xs text-emerald-300">php artisan migrate --force</code>
                            ), zero-downtime asset bundling, SSH deploy key generation, and real-time deployment audit logs.
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2.5">
                        <Button
                            type="button"
                            variant="secondary"
                            size="sm"
                            disabled={runningMode !== null}
                            onClick={() => triggerPipeline('migrate_only')}
                            className="bg-white/10 text-white hover:bg-white/20"
                        >
                            <Database className="mr-1.5 size-4 text-amber-300" />
                            {runningMode === 'migrate_only' ? 'Migrating...' : 'Run Migrations Now'}
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            disabled={runningMode !== null}
                            onClick={() => triggerPipeline('full')}
                            className="bg-emerald-500 font-semibold text-slate-950 hover:bg-emerald-400"
                        >
                            <Play className="mr-1.5 size-4" />
                            {runningMode === 'full' ? 'Running Pipeline...' : 'Run Full CI/CD Pipeline'}
                        </Button>
                    </div>
                </div>

                {/* KPI Cards */}
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardContent className="flex items-start justify-between p-5">
                            <div className="space-y-1">
                                <p className="text-muted-foreground text-xs font-medium tracking-wider uppercase">Database Migrations</p>
                                <p className="text-2xl font-bold">
                                    {migrations.applied_count} / {migrations.total_files}
                                </p>
                                <p className="text-muted-foreground text-xs">
                                    {migrations.pending_count === 0
                                        ? 'All database tables up to date'
                                        : `${migrations.pending_count} pending migration(s) ready`}
                                </p>
                            </div>
                            <div className="rounded-xl bg-emerald-500/10 p-2.5 text-emerald-600 dark:text-emerald-400">
                                <Database className="size-5" />
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="flex items-start justify-between p-5">
                            <div className="space-y-1">
                                <p className="text-muted-foreground text-xs font-medium tracking-wider uppercase">Hostinger SSH Target</p>
                                <p className="truncate text-lg font-bold">
                                    {settings.ssh_host ? `${settings.ssh_host}:${settings.ssh_port}` : 'SSH Host Not Set'}
                                </p>
                                <p className="text-muted-foreground truncate text-xs">
                                    User: {settings.ssh_username || 'Not configured'} · Auto-Migrate: {settings.auto_migrate ? 'ON' : 'OFF'}
                                </p>
                            </div>
                            <div className="rounded-xl bg-sky-500/10 p-2.5 text-sky-600 dark:text-sky-400">
                                <Server className="size-5" />
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="flex items-start justify-between p-5">
                            <div className="space-y-1">
                                <p className="text-muted-foreground text-xs font-medium tracking-wider uppercase">GitHub Actions Repo</p>
                                <p className="truncate text-sm font-bold">{settings.github_repo}</p>
                                <p className="text-muted-foreground text-xs">
                                    Branch: <span className="font-mono font-semibold">{settings.deploy_branch}</span> (Push-to-Deploy)
                                </p>
                            </div>
                            <div className="rounded-xl bg-violet-500/10 p-2.5 text-violet-600 dark:text-violet-400">
                                <GitCommit className="size-5" />
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="flex items-start justify-between p-5">
                            <div className="space-y-1">
                                <p className="text-muted-foreground text-xs font-medium tracking-wider uppercase">Runtime Stack</p>
                                <p className="text-lg font-bold">PHP {environment.php_version}</p>
                                <p className="text-muted-foreground text-xs">
                                    Laravel {environment.laravel_version} · {migrations.database_driver.toUpperCase()} ({environment.app_env})
                                </p>
                            </div>
                            <div className="rounded-xl bg-amber-500/10 p-2.5 text-amber-600 dark:text-amber-400">
                                <Activity className="size-5" />
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* Navigation Tabs */}
                <div className="flex flex-wrap gap-2 border-b pb-3">
                    <Button
                        type="button"
                        variant={activeTab === 'overview' ? 'default' : 'outline'}
                        size="sm"
                        onClick={() => setActiveTab('overview')}
                    >
                        <Terminal className="mr-1.5 size-4" />
                        Pipeline, Migrations & Logs ({logs.length})
                    </Button>
                    <Button type="button" variant={activeTab === 'config' ? 'default' : 'outline'} size="sm" onClick={() => setActiveTab('config')}>
                        <Server className="mr-1.5 size-4" />
                        Hostinger SSH & Auto-Migrate Config
                    </Button>
                    <Button
                        type="button"
                        variant={activeTab === 'credentials' ? 'default' : 'outline'}
                        size="sm"
                        onClick={() => setActiveTab('credentials')}
                    >
                        <KeyRound className="mr-1.5 size-4" />
                        SSH Key Generator & GitHub Secrets
                    </Button>
                    <Button type="button" variant={activeTab === 'guide' ? 'default' : 'outline'} size="sm" onClick={() => setActiveTab('guide')}>
                        <BookOpen className="mr-1.5 size-4" />
                        Step-by-Step Hostinger Setup Guide
                    </Button>
                </div>

                {/* TAB 1: OVERVIEW, MIGRATIONS & LOGS */}
                {activeTab === 'overview' && (
                    <div className="grid gap-6 lg:grid-cols-3">
                        {/* Left column: Database Migration Status & Quick Maintenance */}
                        <div className="space-y-6 lg:col-span-1">
                            <Card>
                                <CardHeader className="pb-3">
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <Database className="size-4 text-emerald-500" />
                                        Database Schema & Auto-Migration
                                    </CardTitle>
                                    <CardDescription>
                                        Any new migration file pushed to GitHub is automatically executed on Hostinger via{' '}
                                        <code className="text-xs">php artisan migrate --force</code>.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    {migrations.pending_count > 0 ? (
                                        <div className="rounded-xl border border-amber-500/30 bg-amber-500/10 p-3.5">
                                            <div className="flex items-center justify-between">
                                                <span className="text-xs font-semibold text-amber-700 dark:text-amber-300">
                                                    {migrations.pending_count} Pending Migration(s) Detected
                                                </span>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    disabled={runningMode !== null}
                                                    onClick={() => triggerPipeline('migrate_only')}
                                                >
                                                    Apply Now
                                                </Button>
                                            </div>
                                            <ul className="mt-2 space-y-1 font-mono text-xs text-amber-800 dark:text-amber-200">
                                                {migrations.pending_files.map((file) => (
                                                    <li key={file} className="truncate">
                                                        • {file}
                                                    </li>
                                                ))}
                                            </ul>
                                        </div>
                                    ) : (
                                        <div className="flex items-center gap-2.5 rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-3.5 text-xs text-emerald-800 dark:text-emerald-200">
                                            <CheckCircle2 className="size-4 shrink-0 text-emerald-500" />
                                            <span>
                                                All <strong>{migrations.total_files}</strong> migration files are applied in the active database.
                                            </span>
                                        </div>
                                    )}

                                    <div className="space-y-2">
                                        <p className="text-muted-foreground text-xs font-semibold tracking-wider uppercase">
                                            Recent Applied Migrations
                                        </p>
                                        <div className="max-h-64 space-y-1.5 overflow-y-auto pr-1">
                                            {migrations.recent_applied.map((row) => (
                                                <div
                                                    key={row.migration}
                                                    className="bg-muted/30 flex items-center justify-between rounded-lg border px-2.5 py-1.5 text-xs"
                                                >
                                                    <span className="truncate font-mono text-[11px]">{row.migration}</span>
                                                    <Badge variant="outline" className="ml-2 shrink-0 text-[10px]">
                                                        Batch #{row.batch}
                                                    </Badge>
                                                </div>
                                            ))}
                                        </div>
                                    </div>

                                    <div className="grid grid-cols-2 gap-2 pt-2">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            disabled={runningMode !== null}
                                            onClick={() => triggerPipeline('optimize_only')}
                                        >
                                            <RefreshCw className="mr-1.5 size-3.5" />
                                            Clear Caches
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            disabled={runningMode !== null}
                                            onClick={() => triggerPipeline('health_only')}
                                        >
                                            <ShieldCheck className="mr-1.5 size-3.5" />
                                            Health Check
                                        </Button>
                                    </div>
                                </CardContent>
                            </Card>
                        </div>

                        {/* Right column: Deployment Audit Logs */}
                        <div className="space-y-4 lg:col-span-2">
                            <Card>
                                <CardHeader className="flex flex-row items-center justify-between pb-3">
                                    <div>
                                        <CardTitle className="flex items-center gap-2 text-base">
                                            <Terminal className="size-4 text-sky-500" />
                                            CI/CD Deployment & Migration History
                                        </CardTitle>
                                        <CardDescription>
                                            Every GitHub Actions SSH deploy, webhook trigger, and manual pipeline run is recorded below.
                                        </CardDescription>
                                    </div>
                                    {logs.length > 0 && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={() =>
                                                router.delete(route('admin.deployments.logs.clear'), {
                                                    preserveScroll: true,
                                                })
                                            }
                                            className="text-muted-foreground hover:text-destructive"
                                        >
                                            <Trash2 className="mr-1.5 size-3.5" />
                                            Clear Logs
                                        </Button>
                                    )}
                                </CardHeader>
                                <CardContent className="space-y-3">
                                    {logs.length === 0 ? (
                                        <div className="rounded-xl border border-dashed p-8 text-center">
                                            <Rocket className="text-muted-foreground mx-auto mb-2 size-8" />
                                            <p className="text-sm font-medium">No deployment runs logged yet</p>
                                            <p className="text-muted-foreground mt-1 text-xs">
                                                Click "Run Full CI/CD Pipeline" above or push to GitHub to record your first deployment.
                                            </p>
                                        </div>
                                    ) : (
                                        logs.map((log) => {
                                            const isExpanded = expandedLogId === log.id;
                                            return (
                                                <div key={log.id} className="bg-card overflow-hidden rounded-xl border">
                                                    <div
                                                        role="button"
                                                        tabIndex={0}
                                                        onClick={() => setExpandedLogId(isExpanded ? null : log.id)}
                                                        onKeyDown={(e) => {
                                                            if (e.key === 'Enter' || e.key === ' ') {
                                                                setExpandedLogId(isExpanded ? null : log.id);
                                                            }
                                                        }}
                                                        className="hover:bg-muted/40 flex cursor-pointer flex-wrap items-center justify-between gap-3 p-4"
                                                    >
                                                        <div className="flex items-center gap-3">
                                                            {log.status === 'succeeded' ? (
                                                                <CheckCircle2 className="size-5 shrink-0 text-emerald-500" />
                                                            ) : log.status === 'failed' ? (
                                                                <XCircle className="size-5 shrink-0 text-rose-500" />
                                                            ) : (
                                                                <RefreshCw className="size-5 shrink-0 animate-spin text-sky-500" />
                                                            )}
                                                            <div>
                                                                <div className="flex flex-wrap items-center gap-2">
                                                                    <span className="text-sm font-semibold">
                                                                        #{log.id} · {log.commit_message || 'Deployment pipeline run'}
                                                                    </span>
                                                                    <Badge variant="outline" className="font-mono text-[10px]">
                                                                        {log.trigger_source}
                                                                    </Badge>
                                                                    {log.migrations_count > 0 && (
                                                                        <Badge className="bg-emerald-500/15 text-emerald-700 dark:text-emerald-300">
                                                                            +{log.migrations_count} migrated
                                                                        </Badge>
                                                                    )}
                                                                </div>
                                                                <div className="text-muted-foreground mt-1 flex flex-wrap items-center gap-3 text-xs">
                                                                    <span>
                                                                        Branch: <strong>{log.branch}</strong>
                                                                    </span>
                                                                    {log.commit_sha && (
                                                                        <span className="font-mono">Commit: {log.commit_sha.slice(0, 7)}</span>
                                                                    )}
                                                                    {log.actor && <span>By: {log.actor}</span>}
                                                                    <span className="flex items-center gap-1">
                                                                        <Clock className="size-3" />
                                                                        {log.duration_ms} ms
                                                                    </span>
                                                                </div>
                                                            </div>
                                                        </div>

                                                        <Badge
                                                            variant={
                                                                log.status === 'succeeded'
                                                                    ? 'default'
                                                                    : log.status === 'failed'
                                                                      ? 'destructive'
                                                                      : 'secondary'
                                                            }
                                                        >
                                                            {log.status.toUpperCase()}
                                                        </Badge>
                                                    </div>

                                                    {isExpanded && (
                                                        <div className="border-t bg-slate-950 p-4 text-xs text-slate-200">
                                                            {log.migrations_ran && log.migrations_ran.length > 0 && (
                                                                <div className="mb-3 rounded-lg border border-emerald-500/30 bg-emerald-950/40 p-2.5">
                                                                    <p className="font-semibold text-emerald-300">
                                                                        Newly Migrated Database Tables ({log.migrations_ran.length}):
                                                                    </p>
                                                                    <ul className="mt-1 list-inside list-disc font-mono text-[11px] text-emerald-200">
                                                                        {log.migrations_ran.map((m) => (
                                                                            <li key={m}>{m}</li>
                                                                        ))}
                                                                    </ul>
                                                                </div>
                                                            )}
                                                            <pre className="overflow-x-auto font-mono text-[11px] leading-relaxed whitespace-pre-wrap text-slate-300">
                                                                {log.output_log || 'No console output recorded.'}
                                                            </pre>
                                                        </div>
                                                    )}
                                                </div>
                                            );
                                        })
                                    )}
                                </CardContent>
                            </Card>
                        </div>
                    </div>
                )}

                {/* TAB 2: HOSTINGER SSH & AUTO-MIGRATE CONFIG */}
                {activeTab === 'config' && (
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.put(route('admin.deployments.settings.update'), {
                                preserveScroll: true,
                            });
                        }}
                        className="space-y-6"
                    >
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Server className="size-4 text-sky-500" />
                                    Hostinger SSH Connection & GitHub Repository Configuration
                                </CardTitle>
                                <CardDescription>
                                    Configure your Hostinger SSH details so the dashboard generates exact copy-paste secrets and commands for your
                                    server.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-5 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="github_repo">GitHub Repository (owner/repo)</Label>
                                    <Input
                                        id="github_repo"
                                        value={form.data.github_repo}
                                        onChange={(e) => form.setData('github_repo', e.target.value)}
                                        placeholder="aftekharrahman-spec/Production_mitlance_marketplace"
                                    />
                                    <InputError message={form.errors.github_repo} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="deploy_branch">Production Branch</Label>
                                    <Input
                                        id="deploy_branch"
                                        value={form.data.deploy_branch}
                                        onChange={(e) => form.setData('deploy_branch', e.target.value)}
                                        placeholder="main"
                                    />
                                    <InputError message={form.errors.deploy_branch} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="ssh_host">Hostinger SSH Host / IP Address</Label>
                                    <Input
                                        id="ssh_host"
                                        value={form.data.ssh_host}
                                        onChange={(e) => form.setData('ssh_host', e.target.value)}
                                        placeholder="e.g. 145.223.88.101 or srv1234.hstgr.io"
                                    />
                                    <p className="text-muted-foreground text-[11px]">Found in Hostinger hPanel → Advanced → SSH Access → SSH IP.</p>
                                    <InputError message={form.errors.ssh_host} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="ssh_port">Hostinger SSH Port</Label>
                                    <Input
                                        id="ssh_port"
                                        type="number"
                                        value={form.data.ssh_port}
                                        onChange={(e) => form.setData('ssh_port', Number(e.target.value))}
                                        placeholder="65002"
                                    />
                                    <p className="text-muted-foreground text-[11px]">
                                        Hostinger Shared/Cloud Hosting uses port <strong>65002</strong> (VPS uses <strong>22</strong>).
                                    </p>
                                    <InputError message={form.errors.ssh_port} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="ssh_username">Hostinger SSH Username</Label>
                                    <Input
                                        id="ssh_username"
                                        value={form.data.ssh_username}
                                        onChange={(e) => form.setData('ssh_username', e.target.value)}
                                        placeholder="e.g. u123456789"
                                    />
                                    <InputError message={form.errors.ssh_username} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="ssh_target_dir">Target Application Directory on Hostinger</Label>
                                    <Input
                                        id="ssh_target_dir"
                                        value={form.data.ssh_target_dir}
                                        onChange={(e) => form.setData('ssh_target_dir', e.target.value)}
                                        placeholder="/home/u123456789/domains/yourdomain.com/public_html"
                                    />
                                    <InputError message={form.errors.ssh_target_dir} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="php_binary">PHP CLI Binary Path</Label>
                                    <Input
                                        id="php_binary"
                                        value={form.data.php_binary}
                                        onChange={(e) => form.setData('php_binary', e.target.value)}
                                        placeholder="php"
                                    />
                                    <InputError message={form.errors.php_binary} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="composer_binary">Composer Binary Path</Label>
                                    <Input
                                        id="composer_binary"
                                        value={form.data.composer_binary}
                                        onChange={(e) => form.setData('composer_binary', e.target.value)}
                                        placeholder="composer"
                                    />
                                    <InputError message={form.errors.composer_binary} />
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Automated Deployment & Database Migration Behaviors</CardTitle>
                                <CardDescription>
                                    Control what happens automatically when GitHub Actions or the deployment webhook triggers on Hostinger.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="flex items-center justify-between rounded-xl border p-4">
                                    <div className="space-y-0.5">
                                        <Label className="text-sm font-semibold">
                                            Auto-Run Database Migrations (<code>php artisan migrate --force</code>)
                                        </Label>
                                        <p className="text-muted-foreground text-xs">
                                            Whenever you add a new database table or column locally and push to GitHub, automatically migrate it on
                                            Hostinger.
                                        </p>
                                    </div>
                                    <Switch checked={form.data.auto_migrate} onCheckedChange={(checked) => form.setData('auto_migrate', checked)} />
                                </div>

                                <div className="flex items-center justify-between rounded-xl border p-4">
                                    <div className="space-y-0.5">
                                        <Label className="text-sm font-semibold">Auto-Optimize Caches & Restart Queue Workers</Label>
                                        <p className="text-muted-foreground text-xs">
                                            Clear stale views/routes/config and restart background queue workers on every deployment.
                                        </p>
                                    </div>
                                    <Switch checked={form.data.auto_optimize} onCheckedChange={(checked) => form.setData('auto_optimize', checked)} />
                                </div>

                                <div className="flex items-center justify-between rounded-xl border p-4">
                                    <div className="space-y-0.5">
                                        <Label className="text-sm font-semibold">
                                            Auto-Verify Platform & Zero-Sum Financial Ledger Health (<code>app:health-check</code>)
                                        </Label>
                                        <p className="text-muted-foreground text-xs">
                                            Run post-deployment health checks to verify DB connectivity, RBAC roles, and double-entry ledger balance.
                                        </p>
                                    </div>
                                    <Switch
                                        checked={form.data.auto_health_check}
                                        onCheckedChange={(checked) => form.setData('auto_health_check', checked)}
                                    />
                                </div>

                                <div className="flex justify-end pt-2">
                                    <Button type="submit" disabled={form.processing}>
                                        <Save className="mr-1.5 size-4" />
                                        {form.processing ? 'Saving...' : 'Save Hostinger CI/CD Settings'}
                                    </Button>
                                </div>
                            </CardContent>
                        </Card>
                    </form>
                )}

                {/* TAB 3: SSH KEY GENERATOR & GITHUB SECRETS */}
                {activeTab === 'credentials' && (
                    <div className="space-y-6">
                        {/* Step 1: 1-Click SSH Key Generator */}
                        <Card className="border-emerald-500/30">
                            <CardHeader className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                                <div>
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <KeyRound className="size-4 text-emerald-500" />
                                        1. SSH Deploy Keypair Generator (Hostinger ↔ GitHub Actions)
                                    </CardTitle>
                                    <CardDescription>
                                        Generate a dedicated passwordless SSH keypair right here. Paste the <strong>Public Key</strong> in Hostinger
                                        and the <strong>Private Key</strong> in GitHub Actions Secrets.
                                    </CardDescription>
                                </div>
                                <Button type="button" onClick={handleGenerateSshKey} disabled={generatingKey}>
                                    <KeyRound className="mr-1.5 size-4" />
                                    {generatingKey ? 'Generating Keypair...' : 'Generate New SSH Keypair'}
                                </Button>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {/* Public Key */}
                                <div className="bg-muted/30 space-y-2 rounded-xl border p-4">
                                    <div className="flex items-center justify-between">
                                        <div>
                                            <p className="text-xs font-bold tracking-wider text-emerald-600 uppercase dark:text-emerald-400">
                                                Public Key → Paste in Hostinger hPanel (Advanced → SSH Access → Add SSH Key)
                                            </p>
                                        </div>
                                        {(generatedKeyPair?.public_key || settings.ssh_public_key) && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    copyText(generatedKeyPair?.public_key || settings.ssh_public_key || '', 'SSH Public Key')
                                                }
                                            >
                                                <Copy className="mr-1.5 size-3.5" />
                                                Copy Public Key
                                            </Button>
                                        )}
                                    </div>
                                    <pre className="overflow-x-auto rounded-lg bg-slate-950 p-3 font-mono text-xs text-emerald-300">
                                        {generatedKeyPair?.public_key ||
                                            settings.ssh_public_key ||
                                            'Click "Generate New SSH Keypair" above to create your Public & Private SSH keys.'}
                                    </pre>
                                </div>

                                {/* Private Key (shown when newly generated) */}
                                {generatedKeyPair?.private_key && (
                                    <div className="space-y-2 rounded-xl border border-amber-500/40 bg-amber-500/10 p-4">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div>
                                                <p className="text-xs font-bold tracking-wider text-amber-700 uppercase dark:text-amber-300">
                                                    Private Key → Paste in GitHub Secret: <code>HOSTINGER_SSH_PRIVATE_KEY</code>
                                                </p>
                                                <p className="text-muted-foreground text-[11px]">
                                                    For security, the Private Key is only shown once right after generation. Copy it now!
                                                </p>
                                            </div>
                                            <Button
                                                type="button"
                                                size="sm"
                                                onClick={() => copyText(generatedKeyPair.private_key, 'HOSTINGER_SSH_PRIVATE_KEY')}
                                            >
                                                <Copy className="mr-1.5 size-3.5" />
                                                Copy Private Key
                                            </Button>
                                        </div>
                                        <pre className="max-h-56 overflow-y-auto rounded-lg bg-slate-950 p-3 font-mono text-[11px] text-amber-200">
                                            {generatedKeyPair.private_key}
                                        </pre>
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        {/* Step 2: GitHub Actions Repository Secrets Table */}
                        <Card>
                            <CardHeader className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                                <div>
                                    <CardTitle className="text-base">2. GitHub Actions Repository Secrets (Where to Put Each Credential)</CardTitle>
                                    <CardDescription>
                                        Go to your GitHub Repository → <strong>Settings</strong> → <strong>Secrets and variables</strong> →{' '}
                                        <strong>Actions</strong> → <strong>New repository secret</strong> and add these 6 secrets:
                                    </CardDescription>
                                </div>
                                <Button variant="outline" size="sm" asChild>
                                    <a href={`https://github.com/${settings.github_repo}/settings/secrets/actions`} target="_blank" rel="noreferrer">
                                        <ExternalLink className="mr-1.5 size-3.5" />
                                        Open GitHub Actions Secrets
                                    </a>
                                </Button>
                            </CardHeader>
                            <CardContent>
                                <div className="overflow-x-auto rounded-xl border">
                                    <table className="w-full text-left text-xs">
                                        <thead className="bg-muted/50 text-muted-foreground border-b text-[11px] uppercase">
                                            <tr>
                                                <th className="px-4 py-3">GitHub Secret Name</th>
                                                <th className="px-4 py-3">Value to Enter</th>
                                                <th className="px-4 py-3">Where to Get It</th>
                                                <th className="px-4 py-3 text-right">Copy</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {githubSecretsList.map((secret) => (
                                                <tr key={secret.name} className="hover:bg-muted/20">
                                                    <td className="px-4 py-3 font-mono font-bold text-sky-600 dark:text-sky-400">{secret.name}</td>
                                                    <td className="max-w-xs truncate px-4 py-3 font-mono text-[11px]">{secret.value}</td>
                                                    <td className="text-muted-foreground px-4 py-3">{secret.desc}</td>
                                                    <td className="px-4 py-3 text-right">
                                                        <div className="flex justify-end gap-1.5">
                                                            <Button
                                                                type="button"
                                                                variant="ghost"
                                                                size="sm"
                                                                onClick={() => copyText(secret.name, `Secret name ${secret.name}`)}
                                                            >
                                                                <Copy className="mr-1 size-3" />
                                                                Name
                                                            </Button>
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="sm"
                                                                onClick={() => copyText(secret.value, `${secret.name} value`)}
                                                            >
                                                                <Copy className="mr-1 size-3" />
                                                                Value
                                                            </Button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Step 3: Webhook Endpoint */}
                        <Card>
                            <CardHeader className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                                <div>
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <Webhook className="size-4 text-violet-500" />
                                        3. Optional: Signed Deployment Webhook Endpoint
                                    </CardTitle>
                                    <CardDescription>
                                        Trigger database migrations and cache optimization remotely via HTTP POST using HMAC-SHA256 or{' '}
                                        <code>X-Deploy-Token</code>.
                                    </CardDescription>
                                </div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        router.post(
                                            route('admin.deployments.webhook-secret'),
                                            {},
                                            {
                                                preserveScroll: true,
                                            },
                                        )
                                    }
                                >
                                    <RefreshCw className="mr-1.5 size-3.5" />
                                    Rotate Webhook Secret
                                </Button>
                            </CardHeader>
                            <CardContent className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label>Webhook Payload URL</Label>
                                    <div className="flex gap-2">
                                        <Input readOnly value={environment.webhook_url} className="font-mono text-xs" />
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() => copyText(environment.webhook_url, 'Webhook URL')}
                                        >
                                            <Copy className="size-4" />
                                        </Button>
                                    </div>
                                </div>

                                <div className="space-y-1.5">
                                    <Label>Webhook Secret Token (X-Deploy-Token / GitHub Secret)</Label>
                                    <div className="flex gap-2">
                                        <Input readOnly value={settings.webhook_secret} className="font-mono text-xs" />
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() => copyText(settings.webhook_secret, 'Webhook Secret')}
                                        >
                                            <Copy className="size-4" />
                                        </Button>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                )}

                {/* TAB 4: STEP-BY-STEP HOSTINGER SETUP GUIDE */}
                {activeTab === 'guide' && (
                    <div className="space-y-6">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Complete A-to-Z Hostinger SSH & GitHub Auto-Deploy Setup Guide</CardTitle>
                                <CardDescription>
                                    Follow these 4 one-time steps to connect your GitHub repository to Hostinger so every future push automatically
                                    updates code, assets, and database tables.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-6 text-sm">
                                {/* Step 1 */}
                                <div className="space-y-2 rounded-xl border p-4">
                                    <h3 className="font-bold text-emerald-600 dark:text-emerald-400">
                                        Step 1: Enable SSH Access & Add Public Key in Hostinger hPanel
                                    </h3>
                                    <ol className="text-muted-foreground list-inside list-decimal space-y-1 text-xs">
                                        <li>
                                            Log in to <strong>Hostinger hPanel</strong> → select your hosting plan → go to{' '}
                                            <strong>Advanced → SSH Access</strong>.
                                        </li>
                                        <li>
                                            Click <strong>Enable</strong> on SSH status, and note your <strong>SSH IP</strong>,{' '}
                                            <strong>SSH Port (65002)</strong>, and <strong>SSH Username (e.g. u123456789)</strong>.
                                        </li>
                                        <li>
                                            Open the <strong>SSH Key Generator & GitHub Secrets</strong> tab here in Mitlance, click{' '}
                                            <strong>Generate New SSH Keypair</strong>, copy the <strong>Public Key</strong>, and paste it into
                                            Hostinger’s <strong>Add SSH Key</strong> box (or append it to <code>~/.ssh/authorized_keys</code>).
                                        </li>
                                    </ol>
                                </div>

                                {/* Step 2 */}
                                <div className="space-y-2 rounded-xl border p-4">
                                    <h3 className="font-bold text-sky-600 dark:text-sky-400">Step 2: Create MySQL Database in Hostinger hPanel</h3>
                                    <ol className="text-muted-foreground list-inside list-decimal space-y-1 text-xs">
                                        <li>
                                            In Hostinger hPanel → go to <strong>Databases → Management</strong>.
                                        </li>
                                        <li>
                                            Create a new MySQL database and user (save the <code>DB_DATABASE</code>, <code>DB_USERNAME</code>, and{' '}
                                            <code>DB_PASSWORD</code> for your <code>.env</code> file on Hostinger).
                                        </li>
                                    </ol>
                                </div>

                                {/* Step 3 */}
                                <div className="space-y-2 rounded-xl border p-4">
                                    <div className="flex items-center justify-between">
                                        <h3 className="font-bold text-violet-600 dark:text-violet-400">
                                            Step 3: One-Time Initial Clone & Setup on Hostinger SSH Terminal
                                        </h3>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() => copyText(firstTimeCloneCommands, 'Initial Hostinger Setup Commands')}
                                        >
                                            <Copy className="mr-1.5 size-3.5" />
                                            Copy Commands
                                        </Button>
                                    </div>
                                    <p className="text-muted-foreground text-xs">
                                        Connect to Hostinger via SSH (<code>{sshConnectCommand}</code>) and run this once to initialize the repository
                                        and `.env`:
                                    </p>
                                    <pre className="overflow-x-auto rounded-lg bg-slate-950 p-3 font-mono text-xs text-slate-200">
                                        {firstTimeCloneCommands}
                                    </pre>
                                </div>

                                {/* Step 4 */}
                                <div className="space-y-2 rounded-xl border p-4">
                                    <h3 className="font-bold text-amber-600 dark:text-amber-400">
                                        Step 4: Add the 6 Secrets in GitHub Actions (Automatic Push-to-Deploy!)
                                    </h3>
                                    <p className="text-muted-foreground text-xs">
                                        In your GitHub repo (<code>{settings.github_repo}</code>) → <strong>Settings</strong> →{' '}
                                        <strong>Secrets and variables</strong> → <strong>Actions</strong>, add:
                                    </p>
                                    <ul className="list-inside list-disc space-y-1 font-mono text-xs">
                                        <li>
                                            <strong>HOSTINGER_SSH_HOST</strong> = Your Hostinger SSH IP
                                        </li>
                                        <li>
                                            <strong>HOSTINGER_SSH_PORT</strong> = <code>65002</code> (or <code>22</code> for VPS)
                                        </li>
                                        <li>
                                            <strong>HOSTINGER_SSH_USER</strong> = Your Hostinger SSH Username (e.g. <code>u123456789</code>)
                                        </li>
                                        <li>
                                            <strong>HOSTINGER_SSH_PRIVATE_KEY</strong> = The Private Key generated in Tab 3
                                        </li>
                                        <li>
                                            <strong>HOSTINGER_TARGET_DIR</strong> = <code>{form.data.ssh_target_dir}</code>
                                        </li>
                                        <li>
                                            <strong>HOSTINGER_PHP_BIN</strong> = <code>{form.data.php_binary || 'php'}</code>
                                        </li>
                                    </ul>
                                    <p className="pt-1 text-xs text-emerald-600 dark:text-emerald-400">
                                        Done! From now on, every <code>git push origin main</code> will automatically build frontend assets, sync code
                                        to Hostinger via SSH, and run <code>php artisan migrate --force</code> so any new database table is created
                                        automatically.
                                    </p>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}

import { useCallback, useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';

type Schedule = { time: string; description: string };
type StatusCheck = {
    key: string;
    label: string;
    status: 'connected' | 'reachable' | 'not_configured' | 'auth_error' | 'error' | 'pending';
    message: string;
};
type StatusResponse = {
    ready: boolean;
    checks: StatusCheck[];
};
type LogItem = {
    id: number;
    started_at?: string | null;
    status?: string | null;
    found?: number | null;
    sent?: number | null;
    failed?: number | null;
    message?: string | null;
};
type ApiError = { message?: string; errors?: Record<string, string[]> };

const defaultSchedules: Schedule[] = [
    { time: '07:30', description: 'Sinkronisasi pertama' },
    { time: '15:30', description: 'Sinkronisasi kedua' },
    { time: '23:30', description: 'Sinkronisasi ketiga' },
];

async function request<T>(url: string, options?: RequestInit): Promise<T> {
    const response = await fetch(url, {
        ...options,
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content || '',
            ...(options?.body ? { 'Content-Type': 'application/json' } : {}),
            ...options?.headers,
        },
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        const error = data as ApiError;
        throw new Error(error.message || Object.values(error.errors || {}).flat().join(' ') || 'Permintaan gagal.');
    }
    return data as T;
}

function formatDate(value?: string | null) {
    if (!value) return '-';
    const date = new Date(value);
    return Number.isNaN(date.getTime())
        ? value
        : new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' }).format(date);
}

function StatusPill({ ready }: { ready: boolean }) {
    return (
        <span className={`inline-flex items-center rounded-full px-3 py-1.5 text-xs font-semibold ${ready ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'}`}>
            <span className={`mr-2 h-2 w-2 rounded-full ${ready ? 'bg-emerald-500' : 'bg-amber-500'}`} />
            {ready ? 'Konfigurasi siap' : 'Belum dikonfigurasi'}
        </span>
    );
}

function App() {
    const [status, setStatus] = useState<StatusResponse | null>(null);
    const [logs, setLogs] = useState<LogItem[]>([]);
    const [schedules, setSchedules] = useState<Schedule[]>(defaultSchedules);
    const [enabled, setEnabled] = useState(true);
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [syncing, setSyncing] = useState(false);
    const [message, setMessage] = useState('');
    const [error, setError] = useState('');

    const loadSchedule = useCallback(async () => {
        const data = await request<{ enabled: boolean; run_times: Schedule[] }>('/api/settings/schedule');
        setEnabled(data.enabled);
        setSchedules(data.run_times?.length ? data.run_times : defaultSchedules);
    }, []);

    const refresh = useCallback(async () => {
        setError('');
        const [statusResult, logsResult] = await Promise.allSettled([
            request<StatusResponse>('/api/status'),
            request<{ items: LogItem[] }>('/api/logs'),
        ]);

        const errors: string[] = [];
        if (statusResult.status === 'fulfilled') {
            setStatus(statusResult.value);
        } else {
            errors.push(statusResult.reason instanceof Error ? statusResult.reason.message : 'Gagal memeriksa konfigurasi.');
        }

        if (logsResult.status === 'fulfilled') {
            setLogs(logsResult.value.items || []);
        } else {
            errors.push('Riwayat sinkronisasi tidak dapat dimuat. Periksa koneksi database aplikasi.');
        }

        if (errors.length) setError(errors.join(' '));
        setLoading(false);
    }, []);

    useEffect(() => {
        void Promise.all([loadSchedule(), refresh()]).catch((e: unknown) => {
            setError(e instanceof Error ? e.message : 'Gagal memuat pengaturan.');
            setLoading(false);
        });
    }, [loadSchedule, refresh]);

    const updateSchedule = (index: number, field: keyof Schedule, value: string) => {
        setSchedules(current => current.map((item, i) => i === index ? { ...item, [field]: value } : item));
    };

    const saveSchedule = async () => {
        setSaving(true);
        setMessage('');
        setError('');
        try {
            const data = await request<{ message: string; run_times: Schedule[] }>('/api/settings/schedule', {
                method: 'PUT',
                body: JSON.stringify({ enabled, run_times: schedules }),
            });
            setSchedules(data.run_times || schedules);
            setMessage(data.message || 'Pengaturan jadwal berhasil disimpan.');
        } catch (e) {
            setError(e instanceof Error ? e.message : 'Gagal menyimpan pengaturan.');
        } finally {
            setSaving(false);
        }
    };

    const reloadSchedule = async () => {
        setMessage('');
        setError('');
        try {
            await loadSchedule();
            setMessage('Pengaturan berhasil dimuat ulang.');
        } catch (e) {
            setError(e instanceof Error ? e.message : 'Gagal memuat pengaturan.');
        }
    };

    const syncEngineReady = status?.ready === true;
    const isSchedulePage = window.location.pathname === '/settings/schedule';

    const runSync = async () => {
        setSyncing(true);
        setError('');
        setMessage('');
        try {
            const result = await request<{ message: string }>('/api/sync', { method: 'POST' });
            setMessage(result.message || 'Sinkronisasi selesai.');
            await refresh();
        } catch (e) {
            setError(e instanceof Error ? e.message : 'Sinkronisasi gagal.');
            await refresh();
        } finally {
            setSyncing(false);
        }
    };

    if (isSchedulePage) {
        return (
            <main className="mx-auto max-w-5xl px-4 py-8 sm:px-6 lg:px-8">
                <header className="mb-8 flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <p className="text-xs font-bold uppercase tracking-[0.18em] text-slate-500">Checklog Sync Manager</p>
                        <h1 className="mt-2 text-3xl font-bold tracking-tight text-slate-900">Pengaturan Jadwal Otomatis</h1>
                        <p className="mt-2 text-sm text-slate-500">Atur waktu sinkronisasi harian dan status otomatisasi.</p>
                    </div>
                    <nav className="flex flex-wrap gap-2">
                        <a href="/" className="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Dashboard</a>
                        <a href="/settings/schedule" aria-current="page" className="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white">Pengaturan Jadwal</a>
                    </nav>
                </header>
                {error && <div role="alert" className="mb-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">{error}</div>}
            <section className="mb-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div className="mb-5">
                    <h2 className="text-lg font-semibold">Pengaturan Jadwal Otomatis</h2>
                    <p className="mt-1 text-sm text-slate-500">Atur waktu dan keterangan setiap proses sinkronisasi. Zona waktu mengikuti Asia/Jakarta.</p>
                </div>
                <label className="mb-5 flex cursor-pointer items-center gap-3 text-sm font-medium text-slate-700">
                    <input type="checkbox" checked={enabled} onChange={e => setEnabled(e.target.checked)} className="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500" />
                    Aktifkan sinkronisasi otomatis
                </label>
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[620px] text-left text-sm">
                        <thead className="border-b border-slate-200 text-xs uppercase tracking-wide text-slate-500">
                            <tr><th className="w-16 px-3 py-3">No.</th><th className="w-56 px-3 py-3">Waktu</th><th className="px-3 py-3">Keterangan</th></tr>
                        </thead>
                        <tbody>
                            {schedules.map((item, index) => (
                                <tr key={index} className="border-b border-slate-100 last:border-0">
                                    <td className="px-3 py-3 text-slate-500">{index + 1}</td>
                                    <td className="px-3 py-3"><input type="time" value={item.time} onChange={e => updateSchedule(index, 'time', e.target.value)} className="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" /></td>
                                    <td className="px-3 py-3"><input type="text" maxLength={100} value={item.description} onChange={e => updateSchedule(index, 'description', e.target.value)} className="w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" /></td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <p className="mt-4 rounded-lg bg-blue-50 px-4 py-3 text-sm text-blue-800">Ketiga jadwal dijalankan setiap hari sesuai waktu yang tersimpan (WIB). Waktu harus berbeda satu sama lain.</p>
                <div className="mt-5 flex flex-wrap gap-3">
                    <button type="button" onClick={saveSchedule} disabled={saving || loading} className="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50">{saving ? 'Menyimpan...' : 'Simpan Jadwal'}</button>
                    <button type="button" onClick={reloadSchedule} disabled={loading} className="rounded-lg bg-slate-100 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-200 disabled:opacity-50">Muat Ulang</button>
                </div>
                {message && <p role="status" className="mt-3 text-sm text-emerald-700">{message}</p>}
                <div className="mt-6">
                    <h3 className="text-sm font-semibold text-slate-700">Jadwal tersimpan</h3>
                    <div className="mt-3 flex flex-wrap gap-3">
                        {schedules.map((item, index) => <div key={index} className="min-w-36 rounded-xl bg-slate-50 px-4 py-3"><strong className="block text-lg text-slate-900">{item.time || '--:--'}</strong><span className="text-xs text-slate-500">{item.description}</span></div>)}
                    </div>
                </div>
            </section>
                <footer className="py-6 text-center text-xs text-slate-400">Checklog Sync Manager · Zona waktu Asia/Jakarta</footer>
            </main>
        );
    }

    return (
        <main className="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
            <header className="mb-8 flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                <div>
                    <p className="text-xs font-bold uppercase tracking-[0.18em] text-slate-500">Local application</p>
                    <h1 className="mt-2 text-3xl font-bold tracking-tight text-slate-900">Checklog Sync Manager</h1>
                    <p className="mt-2 text-sm text-slate-500">Pemantauan sinkronisasi WDMS ke SecurityApp</p>
                </div>
                <div className="flex flex-wrap items-center gap-3">
                    <a href="/settings/schedule" className="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Pengaturan Jadwal</a>
                    <StatusPill ready={!!status?.ready} />
                </div>
            </header>

            {error && <div role="alert" className="mb-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">{error}</div>}

            <section className="mb-6 grid gap-5 lg:grid-cols-2">
                <article className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 className="text-lg font-semibold">Status konfigurasi</h2>
                    <p className="mt-2 text-sm text-slate-500">
                        Pemeriksaan koneksi database lokal, database WDMS, dan API SecurityApp.
                    </p>
                    <div className="mt-5 space-y-4">
                        {(status?.checks || []).map(check => {
                            const good = check.status === 'connected' || check.status === 'reachable';
                            const label = check.status === 'connected' ? 'Terhubung'
                                : check.status === 'reachable' ? 'Merespons'
                                : check.status === 'not_configured' ? 'Belum dikonfigurasi'
                                : check.status === 'auth_error' ? 'Token ditolak'
                                : check.status === 'pending' ? 'Belum terintegrasi'
                                : 'Gagal';
                            const tone = good ? 'text-emerald-700 bg-emerald-50'
                                : check.status === 'pending' || check.status === 'not_configured'
                                    ? 'text-amber-700 bg-amber-50'
                                    : 'text-rose-700 bg-rose-50';
                            return (
                                <div key={check.key} className="flex flex-col gap-1 border-b border-slate-100 pb-3 last:border-0 last:pb-0 sm:flex-row sm:items-start sm:justify-between">
                                    <div>
                                        <p className="text-sm font-medium text-slate-800">{check.label}</p>
                                        <p className="mt-1 text-xs leading-5 text-slate-500">{check.message}</p>
                                    </div>
                                    <span className={`w-fit shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold ${tone}`}>{label}</span>
                                </div>
                            );
                        })}
                        {!status && loading && <p className="text-sm text-slate-500">Memeriksa konfigurasi...</p>}
                    </div>
                </article>
                <article className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 className="text-lg font-semibold">Sinkronisasi manual</h2>
                    <p className="mt-2 text-sm text-slate-500">Jalankan proses sinkronisasi secara manual.</p>
                    <button
                        type="button"
                        onClick={() => void runSync()}
                        disabled={!syncEngineReady || syncing}
                        title={!syncEngineReady ? 'Pastikan semua koneksi siap.' : undefined}
                        className="mt-5 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:bg-slate-300"
                    >
                        {syncing ? 'Sedang Sinkronisasi...' : 'Jalankan Sinkronisasi'}
                    </button>
                    {!syncEngineReady && <p className="mt-3 text-xs text-amber-700">Tombol aktif setelah database lokal, WDMS, dan API SecurityApp berhasil terhubung.</p>}
                </article>
            </section>



            <section className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
                    <div><h2 className="text-lg font-semibold">Riwayat sinkronisasi</h2><p className="mt-1 text-sm text-slate-500">50 proses terakhir</p></div>
                    <button type="button" onClick={() => void refresh()} className="rounded-lg bg-slate-100 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-200">Muat ulang</button>
                </div>
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[760px] text-left text-sm">
                        <thead className="border-b border-slate-200 text-xs uppercase tracking-wide text-slate-500">
                            <tr>{['Mulai', 'Status', 'Ditemukan', 'Terkirim', 'Gagal', 'Keterangan'].map(label => <th key={label} className="px-3 py-3">{label}</th>)}</tr>
                        </thead>
                        <tbody>
                            {loading ? <tr><td colSpan={6} className="px-3 py-8 text-center text-slate-500">Memuat riwayat...</td></tr> :
                                logs.length === 0 ? <tr><td colSpan={6} className="px-3 py-8 text-center text-slate-500">Belum ada riwayat.</td></tr> :
                                    logs.map(item => <tr key={item.id} className="border-b border-slate-100 last:border-0">
                                        <td className="whitespace-nowrap px-3 py-3">{formatDate(item.started_at)}</td>
                                        <td className="px-3 py-3"><span className="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">{item.status || '-'}</span></td>
                                        <td className="px-3 py-3">{item.found ?? 0}</td><td className="px-3 py-3">{item.sent ?? 0}</td><td className="px-3 py-3">{item.failed ?? 0}</td><td className="max-w-xs px-3 py-3 text-slate-500">{item.message || '-'}</td>
                                    </tr>)}
                        </tbody>
                    </table>
                </div>
            </section>
            <footer className="py-6 text-center text-xs text-slate-400">Checklog Sync Manager · React + Laravel</footer>
        </main>
    );
}

const root = document.getElementById('app');
if (root) createRoot(root).render(<App />);

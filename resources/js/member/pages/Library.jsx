import { Link, router } from '@inertiajs/react';
import { Suspense, lazy, useState } from 'react';
import Shell from '../Shell';

const Cover = lazy(() => import('../PdfCover'));

const statusLabels = {
    passed: 'Lulus',
    failed: 'Belum lulus',
    untaken: 'Belum tes',
    overdue: 'Terlambat',
};

const statusFilters = [
    { value: 'all', label: 'Semua' },
    { value: 'untaken', label: 'Belum tes' },
    { value: 'failed', label: 'Belum lulus' },
    { value: 'passed', label: 'Lulus' },
    { value: 'overdue', label: 'Terlambat' },
];

export default function Library({ trainings, featuredId, cover, pagination, filters }) {
    const [query, setQuery] = useState('');
    const featured = trainings.find((batch) => batch.id === featuredId);
    const visible = trainings.filter((batch) =>
        batch.title.toLocaleLowerCase('id').includes(query.trim().toLocaleLowerCase('id')),
    );
    const filtered = filters.status !== 'all';
    const passedCount = trainings.filter((batch) => batch.status === 'passed').length;

    function changeFilter(name, value) {
        router.get('/member', { ...filters, [name]: value }, { preserveScroll: true, preserveState: true, replace: true });
    }

    return (
        <Shell title="Training Saya" className="library">
            <header className="library-heading">
                <div>
                    <h1>Training Saya</h1>
                    <p className="library-subtitle">Pelajari materi yang disetujui HR dan selesaikan post-test tepat waktu.</p>
                </div>
                <div className="library-stats">
                    <span className="stat-chip">
                        <strong>{pagination.total}</strong>
                        <span>{filtered ? 'sesuai filter' : 'ditugaskan'}</span>
                    </span>
                    {!filtered && trainings.length > 0 && (
                        <span className="stat-chip is-passed">
                            <strong>{passedCount}</strong>
                            <span>lulus di halaman ini</span>
                        </span>
                    )}
                </div>
            </header>

            {featured && (
                <section className="feature" aria-labelledby="feature-title">
                    <div className="feature-copy">
                        <span className="feature-pill">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                <path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z" />
                                <polyline points="14 2 14 8 20 8" />
                            </svg>
                            {featured.materialsCount} materi tersedia
                        </span>
                        <h2 id="feature-title">{featured.title}</h2>
                        {featured.description && <p className="feature-description">{featured.description}</p>}
                        <div className="feature-actions">
                            <Link href={featured.href} className="primary on-blue">Buka training</Link>
                        </div>
                    </div>
                    {cover && (
                        <div className="feature-material">
                            <Suspense fallback={<div className="preview-loading">Memuat pratinjau…</div>}>
                                <Cover url={cover} />
                            </Suspense>
                        </div>
                    )}
                </section>
            )}

            <section className="training-list" aria-labelledby="list-title">
                <header className="list-toolbar">
                    <h2 id="list-title">Daftar training</h2>

                    <div className="toolbar-controls">
                        <div className="status-pills" role="group" aria-label="Filter status training">
                            {statusFilters.map((item) => (
                                <button
                                    key={item.value}
                                    type="button"
                                    className="status-pill-btn"
                                    aria-pressed={filters.status === item.value}
                                    onClick={() => changeFilter('status', item.value)}
                                >
                                    {item.label}
                                </button>
                            ))}
                        </div>

                        <select
                            aria-label="Urutan daftar training"
                            className="sort-select"
                            value={filters.sort}
                            onChange={(event) => changeFilter('sort', event.target.value)}
                        >
                            <option value="newest">Terbaru</option>
                            <option value="oldest">Terlama</option>
                        </select>

                        {(trainings.length > 1 || query) && (
                            <div className="search-wrap">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                    <circle cx="11" cy="11" r="8" />
                                    <path d="m21 21-4.3-4.3" />
                                </svg>
                                <input
                                    aria-label="Cari training di halaman ini"
                                    className="search-input"
                                    type="search"
                                    placeholder="Cari training…"
                                    value={query}
                                    onChange={(event) => setQuery(event.target.value)}
                                />
                            </div>
                        )}
                    </div>
                </header>

                {visible.length ? (
                    <ul className="training-grid">
                        {visible.map((batch) => (
                            <li key={batch.id}>
                                <Link href={batch.href} className="training-card">
                                    <div>
                                        <div className="training-card-top">
                                            <strong className="training-card-title">{batch.title}</strong>
                                            <span className={'training-status ' + batch.status}>{statusLabels[batch.status]}</span>
                                        </div>

                                        <div className="training-meta">
                                            <span className="training-meta-row">
                                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                                    <rect width="18" height="18" x="3" y="4" rx="2" ry="2" />
                                                    <line x1="16" x2="16" y1="2" y2="6" />
                                                    <line x1="8" x2="8" y1="2" y2="6" />
                                                    <line x1="3" x2="21" y1="10" y2="10" />
                                                </svg>
                                                Jadwal SME {batch.scheduled}
                                            </span>
                                            <span className="training-meta-row">
                                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                                    <path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20" />
                                                </svg>
                                                {batch.materialsCount ? batch.materialsCount + ' materi tersedia' : 'Menunggu materi'}
                                            </span>
                                            {batch.postTestDue && batch.status !== 'passed' && (
                                                <span className="training-meta-row is-due">
                                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                                        <circle cx="12" cy="12" r="10" />
                                                        <polyline points="12 6 12 12 16 14" />
                                                    </svg>
                                                    Tenggat tes {batch.postTestDue} WIB
                                                </span>
                                            )}
                                        </div>
                                    </div>

                                    <div className="training-card-foot">
                                        <span>Buka materi</span>
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                            <path d="M5 12h14" />
                                            <path d="m12 5 7 7-7 7" />
                                        </svg>
                                    </div>
                                </Link>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className="empty">
                        {query
                            ? 'Tidak ada training yang cocok dengan pencarian.'
                            : filtered
                                ? 'Tidak ada training dengan status ini.'
                                : 'Belum ada training yang ditugaskan kepadamu.'}
                    </p>
                )}

                {pagination.last > 1 && (
                    <nav className="pagination" aria-label="Halaman daftar training">
                        {pagination.previous && <Link href={pagination.previous}>Sebelumnya</Link>}
                        <span>{pagination.current} / {pagination.last}</span>
                        {pagination.next && <Link href={pagination.next}>Berikutnya</Link>}
                    </nav>
                )}
            </section>
        </Shell>
    );
}

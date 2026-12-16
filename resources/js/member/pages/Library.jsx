import { Link } from '@inertiajs/react';
import { Suspense, lazy, useEffect, useRef, useState } from 'react';
import Shell from '../Shell';

const Cover = lazy(() => import('../PdfCover'));

const statusLabels = {
    passed: 'Lulus',
    failed: 'Belum lulus',
    untaken: 'Belum tes',
    overdue: 'Terlambat',
};

const statusOptions = [
    { value: 'untaken', label: 'Belum tes' },
    { value: 'failed', label: 'Belum lulus' },
    { value: 'passed', label: 'Lulus' },
    { value: 'overdue', label: 'Terlambat' },
];

const sortOptions = [
    { value: 'newest', label: 'Terbaru' },
    { value: 'oldest', label: 'Terlama' },
];

export default function Library({ trainings, featuredId, cover, pagination, filters }) {
    const [query, setQuery] = useState('');
    const [selectedStatuses, setSelectedStatuses] = useState(() =>
        filters.status && filters.status !== 'all' ? [filters.status] : [],
    );
    const [sort, setSort] = useState(() => (filters.sort === 'oldest' ? 'oldest' : 'newest'));
    const [menuOpen, setMenuOpen] = useState(false);
    const dropdownRef = useRef(null);

    useEffect(() => {
        if (!menuOpen) return;

        function handlePointerDown(event) {
            if (dropdownRef.current && !dropdownRef.current.contains(event.target)) {
                setMenuOpen(false);
            }
        }

        function handleKeyDown(event) {
            if (event.key === 'Escape') {
                setMenuOpen(false);
            }
        }

        document.addEventListener('pointerdown', handlePointerDown);
        document.addEventListener('keydown', handleKeyDown);
        return () => {
            document.removeEventListener('pointerdown', handlePointerDown);
            document.removeEventListener('keydown', handleKeyDown);
        };
    }, [menuOpen]);

    function toggleStatus(value) {
        setSelectedStatuses((prev) =>
            prev.includes(value) ? prev.filter((item) => item !== value) : [...prev, value],
        );
    }

    function resetFilters() {
        setSelectedStatuses([]);
        setSort('newest');
    }

    const featured = trainings.find((batch) => batch.id === featuredId);
    const normalizedQuery = query.trim().toLocaleLowerCase('id');
    const visible = trainings
        .filter((batch) => {
            if (selectedStatuses.length > 0 && !selectedStatuses.includes(batch.status)) {
                return false;
            }
            if (normalizedQuery && !batch.title.toLocaleLowerCase('id').includes(normalizedQuery)) {
                return false;
            }
            return true;
        })
        .sort((a, b) => {
            const dateCompare = (a.scheduledDate || '').localeCompare(b.scheduledDate || '');
            const diff = dateCompare !== 0 ? dateCompare : a.id - b.id;
            return sort === 'oldest' ? diff : -diff;
        });

    const filtered = selectedStatuses.length > 0;
    const activeFilterCount = selectedStatuses.length + (sort === 'oldest' ? 1 : 0);
    const passedCount = trainings.filter((batch) => batch.status === 'passed').length;

    return (
        <Shell title="Training Saya" className="library">
            <header className="library-heading">
                <div>
                    <h1>Training Saya</h1>
                    <p className="library-subtitle">Pelajari materi yang disetujui HR dan selesaikan post-test tepat waktu.</p>
                </div>
                <div className="library-stats">
                    <span className="stat-chip">
                        <strong>{filtered || normalizedQuery ? visible.length : pagination.total}</strong>
                        <span>{filtered || normalizedQuery ? 'sesuai filter' : 'ditugaskan'}</span>
                    </span>
                    {!filtered && trainings.length > 0 && (
                        <span className="stat-chip is-passed">
                            <strong>{passedCount}</strong>
                            <span>materi sudah lulus</span>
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
                        <div className="filter-dropdown" ref={dropdownRef}>
                            <button
                                type="button"
                                className={'filter-trigger' + (activeFilterCount > 0 ? ' has-active' : '')}
                                aria-expanded={menuOpen}
                                aria-haspopup="dialog"
                                onClick={() => setMenuOpen((open) => !open)}
                            >
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                    <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3" />
                                </svg>
                                <span>Filter &amp; Urutan</span>
                                {activeFilterCount > 0 && <span className="filter-badge">{activeFilterCount}</span>}
                                <svg className={'filter-chevron' + (menuOpen ? ' is-open' : '')} width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                    <path d="m6 9 6 6 6-6" />
                                </svg>
                            </button>

                            {menuOpen && (
                                <div className="filter-panel" role="dialog" aria-label="Filter status dan urutan">
                                    <div className="filter-group">
                                        <p className="filter-group-title">Status training</p>
                                        {statusOptions.map((item) => (
                                            <label key={item.value} className="filter-check">
                                                <input
                                                    type="checkbox"
                                                    checked={selectedStatuses.includes(item.value)}
                                                    onChange={() => toggleStatus(item.value)}
                                                />
                                                <span>{item.label}</span>
                                            </label>
                                        ))}
                                    </div>

                                    <div className="filter-group">
                                        <p className="filter-group-title">Urutan</p>
                                        {sortOptions.map((item) => (
                                            <label key={item.value} className="filter-check">
                                                <input
                                                    type="radio"
                                                    name="training-sort"
                                                    checked={sort === item.value}
                                                    onChange={() => setSort(item.value)}
                                                />
                                                <span>{item.label}</span>
                                            </label>
                                        ))}
                                    </div>

                                    {activeFilterCount > 0 && (
                                        <div className="filter-panel-foot">
                                            <button type="button" className="filter-reset" onClick={resetFilters}>
                                                Reset filter
                                            </button>
                                        </div>
                                    )}
                                </div>
                            )}
                        </div>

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

                {activeFilterCount > 0 && (
                    <div className="active-filters" aria-label="Filter aktif">
                        {selectedStatuses.map((status) => (
                            <button
                                key={status}
                                type="button"
                                className="filter-chip"
                                onClick={() => toggleStatus(status)}
                            >
                                <span>{statusLabels[status]}</span>
                                <span aria-hidden="true">×</span>
                            </button>
                        ))}
                        {sort === 'oldest' && (
                            <button
                                type="button"
                                className="filter-chip"
                                onClick={() => setSort('newest')}
                            >
                                <span>Terlama</span>
                                <span aria-hidden="true">×</span>
                            </button>
                        )}
                        <button type="button" className="filter-clear-link" onClick={resetFilters}>
                            Hapus semua
                        </button>
                    </div>
                )}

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
                        {normalizedQuery
                            ? 'Tidak ada training yang cocok dengan pencarian.'
                            : filtered
                                ? 'Tidak ada training yang sesuai dengan filter.'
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

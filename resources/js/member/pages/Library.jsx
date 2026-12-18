import { Link, router } from '@inertiajs/react';
import { Suspense, lazy, useEffect, useRef, useState } from 'react';
import Shell from '../Shell';
import PreviewLoading from '../PreviewLoading';

const Cover = lazy(() => import('../PdfCover'));

const statusLabels = {
    scheduled: 'Terjadwal',
    passed: 'Lulus',
    failed: 'Belum lulus',
    untaken: 'Belum tes',
    overdue: 'Terlambat',
};

const statusOptions = [
    { value: 'scheduled', label: 'Terjadwal' },
    { value: 'untaken', label: 'Belum tes' },
    { value: 'failed', label: 'Belum lulus' },
    { value: 'passed', label: 'Lulus' },
    { value: 'overdue', label: 'Terlambat' },
];

const sortOptions = [
    { value: 'newest', label: 'Terbaru' },
    { value: 'oldest', label: 'Terlama' },
];

function FeaturedTrainings({ trainings }) {
    const track = useRef(null);
    const [index, setIndex] = useState(0);
    const [rotating] = useState(() => !window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    const [hovered, setHovered] = useState(false);
    const [focused, setFocused] = useState(false);
    const [dragging, setDragging] = useState(false);
    const current = Math.min(index, trainings.length - 1);

    const autoAdvance = rotating && !hovered && !focused && !dragging && trainings.length > 1;

    useEffect(() => {
        if (!autoAdvance) return;

        const timer = window.setInterval(() => {
            if (document.hidden || !track.current) return;

            const next = (current + 1) % trainings.length;
            track.current.scrollTo({
                left: next * track.current.clientWidth,
                behavior: next === 0 ? 'instant' : 'auto',
            });
        }, 3000);

        return () => window.clearInterval(timer);
    }, [autoAdvance, current, trainings.length]);

    function navigateSlides(event) {
        if (event.target !== event.currentTarget || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;

        event.preventDefault();
        const next = current + (event.key === 'ArrowRight' ? 1 : -1);
        if (next < 0 || next >= trainings.length) return;
        track.current.scrollTo({ left: next * track.current.clientWidth });
    }

    function syncPosition(event) {
        const { scrollLeft, clientWidth } = event.currentTarget;
        if (clientWidth) setIndex(Math.max(0, Math.round(scrollLeft / clientWidth)));
    }

    return (
        <section className="feature-carousel" aria-label="Training yang bisa dilanjutkan"
            onMouseEnter={() => setHovered(true)} onMouseLeave={() => setHovered(false)}
            onFocus={() => setFocused(true)}
            onBlur={(event) => {
                if (!event.currentTarget.contains(event.relatedTarget)) setFocused(false);
            }}>
            <div className="feature-track" ref={track} onScroll={syncPosition} onKeyDown={navigateSlides}
                tabIndex={trainings.length > 1 ? 0 : undefined}
                onPointerDown={() => setDragging(true)} onPointerUp={() => setDragging(false)}
                onPointerLeave={() => setDragging(false)} onPointerCancel={() => setDragging(false)}>
                {trainings.map((training, position) => (
                    <article className="feature" key={training.id} aria-labelledby={'feature-' + training.id}
                        inert={position !== current}>
                        <div className="feature-copy">
                            <span className="feature-pill">{training.resume && training.moduleProgress
                                ? training.moduleProgress.passed + ' dari ' + training.moduleProgress.total + ' modul lulus'
                                : training.materialsCount + ' materi tersedia'}</span>
                            <h2 id={'feature-' + training.id}>{training.title}</h2>
                            {training.resume && training.nextModuleTitle ? (
                                <p className="feature-description">Modul berikutnya · {training.nextModuleTitle}</p>
                            ) : training.description && <p className="feature-description">{training.description}</p>}
                            <div className="feature-actions">
                                <Link href={training.href} className="primary on-blue">{training.resume ? 'Lanjutkan training' : 'Buka training'}</Link>
                            </div>
                        </div>
                        <div className="feature-material">
                            {position === current ? (
                                <Suspense fallback={<div className="preview-loading"><PreviewLoading /></div>}>
                                    <Cover key={training.cover} url={training.cover} />
                                </Suspense>
                            ) : <div className="preview-loading" aria-hidden="true" />}
                        </div>
                    </article>
                ))}
            </div>

        </section>
    );
}

export default function Library({ trainings, featuredTrainings, pagination, filters, passedCount }) {
    const [query, setQuery] = useState(filters.search);
    const selectedStatuses = filters.statuses;
    const sort = filters.sort;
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

    function applyFilters(statuses = selectedStatuses, order = sort, search = query) {
        router.get('/member', {
            ...(statuses.length ? { status: statuses.join(',') } : {}),
            ...(order === 'oldest' ? { sort: order } : {}),
            ...(search.trim() ? { q: search.trim() } : {}),
        }, { preserveScroll: true, preserveState: true });
    }

    useEffect(() => setQuery(filters.search), [filters.search]);

    function toggleStatus(value) {
        applyFilters(selectedStatuses.includes(value)
            ? selectedStatuses.filter((item) => item !== value) : [...selectedStatuses, value]);
    }

    function resetFilters() {
        applyFilters([], 'newest');
    }

    const visible = trainings;
    const normalizedQuery = filters.search;
    const filtered = selectedStatuses.length > 0;
    const activeFilterCount = selectedStatuses.length + (sort === 'oldest' ? 1 : 0);

    return (
        <Shell title="Training Saya" className="library">
            <header className="library-heading">
                <div>
                    <h1>Training Saya</h1>
                    <p className="library-subtitle">Pelajari materi dan selesaikan post-test tepat waktu.</p>
                </div>
                <div className="library-stats">
                    <span className="stat-chip">
                        <strong>{pagination.total}</strong>
                        <span>{filtered || normalizedQuery ? 'sesuai filter' : 'ditugaskan'}</span>
                    </span>
                    {!filtered && !normalizedQuery && pagination.total > 0 && (
                        <span className="stat-chip is-passed">
                            <strong>{passedCount}</strong>
                            <span>training lulus</span>
                        </span>
                    )}
                </div>
            </header>

            {featuredTrainings.length > 0 && <FeaturedTrainings trainings={featuredTrainings} />}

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
                                                    onChange={() => applyFilters(selectedStatuses, item.value)}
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

                        <form className="search-wrap" role="search" onSubmit={(event) => {
                            event.preventDefault();
                            applyFilters();
                        }}>
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                    <circle cx="11" cy="11" r="8" />
                                    <path d="m21 21-4.3-4.3" />
                                </svg>
                                <input
                                    aria-label="Cari judul training"
                                    className="search-input"
                                    type="search"
                                    placeholder="Cari training…"
                                    value={query}
                                    onChange={(event) => setQuery(event.target.value)}
                                />
                            <button className="search-submit" type="submit">Cari</button>
                        </form>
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
                                onClick={() => applyFilters(selectedStatuses, 'newest')}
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
                                                {batch.upcoming ? 'Tanggal buka materi' : 'Training dibuka'} {batch.scheduled}
                                            </span>
                                            <span className="training-meta-row">
                                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                                    <path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20" />
                                                </svg>
                                                {batch.upcoming ? 'Materi dibuka pukul 00.00 WIB' :
                                                    batch.materialsCount ? batch.materialsCount + ' materi tersedia' : 'Menunggu materi'}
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
                                        <span>{batch.upcoming ? 'Lihat jadwal' : 'Buka materi'}</span>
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

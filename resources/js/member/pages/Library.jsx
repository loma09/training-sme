import { Link, router } from '@inertiajs/react';
import { Suspense, lazy, useState } from 'react';
import Shell from '../Shell';

const Cover = lazy(() => import('../PdfCover'));
const statusLabels = { passed: 'Lulus', failed: 'Belum lulus', untaken: 'Belum tes' };

export default function Library({ trainings, featuredId, cover, pagination, filters }) {
    const [query, setQuery] = useState('');
    const featured = trainings.find((batch) => batch.id === featuredId);
    const visible = trainings.filter((batch) => batch.title.toLocaleLowerCase('id').includes(query.trim().toLocaleLowerCase('id')));
    const filtered = filters.status !== 'all';

    function changeFilter(name, value) {
        router.get('/member', { ...filters, [name]: value }, { preserveScroll: true, preserveState: true, replace: true });
    }

    return (
        <Shell title="Training Saya" className="library">
            <header className="library-heading">
                <h1>Training Saya</h1>
                <span>{pagination.total} training {filtered ? 'sesuai filter' : 'ditugaskan'}</span>
            </header>

            {featured && (
                <section className="feature" aria-labelledby="feature-title">
                    <div className="feature-copy">
                        <p>{featured.materialsCount} materi tersedia</p>
                        <h2 id="feature-title">{featured.title}</h2>
                        {featured.description && <p className="feature-description">{featured.description}</p>}
                        <Link href={featured.href} className="primary on-blue">Buka training</Link>
                    </div>
                    {cover && <div className="feature-material">
                        <Suspense fallback={<div className="preview-loading">Memuat pratinjau…</div>}>
                            <Cover url={cover} />
                        </Suspense>
                    </div>}
                </section>
            )}

            <section className="training-list" aria-labelledby="list-title">
                <header className="list-heading">
                    <h2 id="list-title">Daftar training</h2>
                    <div className="library-filters">
                        <label>Status
                            <select value={filters.status} onChange={(event) => changeFilter('status', event.target.value)}>
                                <option value="all">Semua status</option>
                                <option value="passed">Lulus</option>
                                <option value="failed">Belum lulus</option>
                                <option value="untaken">Belum tes</option>
                            </select>
                        </label>
                        <label>Urutan
                            <select value={filters.sort} onChange={(event) => changeFilter('sort', event.target.value)}>
                                <option value="newest">Terbaru</option>
                                <option value="oldest">Terlama</option>
                            </select>
                        </label>
                    </div>
                    {(trainings.length > 1 || query) && (
                        <input aria-label="Cari training di halaman ini" type="search" placeholder="Cari training" value={query} onChange={(event) => setQuery(event.target.value)} />
                    )}
                </header>

                {visible.length ? (
                    <ul>
                        {visible.map((batch) => (
                            <li key={batch.id}>
                                <Link href={batch.href} className="training-row">
                                    <div className="training-identity">
                                        <strong>{batch.title}</strong>
                                        <span>{batch.scheduled} · {batch.materialsCount ? batch.materialsCount + ' materi' : 'Menunggu materi'}</span>
                                    </div>
                                    <span className={'training-status ' + batch.status}>{statusLabels[batch.status]}</span>
                                    <span className="open-training" aria-hidden="true">Buka</span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                ) : <p className="empty">{query ? 'Tidak ada training yang cocok dengan pencarian.' : filtered ? 'Tidak ada training dengan status ini.' : 'Belum ada training yang ditugaskan kepadamu.'}</p>}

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

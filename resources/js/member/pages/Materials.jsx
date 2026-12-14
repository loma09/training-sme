import { Link } from '@inertiajs/react';
import { Suspense, lazy } from 'react';
import Shell, { CourseTabs } from '../Shell';

const PdfReader = lazy(() => import('../PdfReader'));

export default function Materials({ batch, materials, selectedId, hasTest, latestAttempt }) {
    const selected = materials.find((item) => item.id === selectedId);

    return (
        <Shell title={batch.title} className="course">
            <Link href="/member" className="crumb">Kembali ke Training Saya</Link>
            <header className="course-heading">
                <h1>{batch.title}</h1>
            </header>
            <CourseTabs batch={batch} active="materials" hasTest={hasTest} />

            {selected ? (
                <div className="learning-layout">
                    <div className="learning-main">
                        <div className="player-heading">
                            <h2>{selected.title}</h2>
                            <span>{selected.original ? 'PowerPoint' : 'PDF'}</span>
                        </div>
                        <Suspense fallback={<div className="reader-loading">Memuat pemutar materi…</div>}>
                            <PdfReader key={selected.id} url={selected.pdf} title={selected.title} />
                        </Suspense>
                        <div className="file-links">
                            <a href={selected.pdf} target="_blank" rel="noreferrer">Buka PDF di tab baru</a>
                            {selected.original && <a href={selected.original}>Unduh PowerPoint</a>}
                        </div>
                    </div>

                    <aside className="outline" aria-labelledby="outline-title">
                        <h2 id="outline-title">Materi training <span>{materials.length}</span></h2>
                        <ol>
                            {materials.map((item, index) => (
                                <li key={item.id}>
                                    <Link href={item.href} aria-current={item.id === selectedId ? 'page' : undefined}>
                                        <span className="outline-number">{index + 1}</span>
                                        <span>{item.title}<small>{item.original ? 'PowerPoint' : 'PDF'}</small></span>
                                    </Link>
                                </li>
                            ))}
                        </ol>
                        {hasTest && <Link href={batch.testHref} className="outline-test">
                            {latestAttempt ? 'Lihat hasil post-test' : 'Mulai post-test'}
                        </Link>}
                    </aside>
                </div>
            ) : <p className="empty">Materi training belum tersedia.</p>}
        </Shell>
    );
}

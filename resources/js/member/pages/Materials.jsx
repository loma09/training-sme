import { Link } from '@inertiajs/react';
import { Suspense, lazy } from 'react';
import Shell, { CourseTabs } from '../Shell';

const PdfReader = lazy(() => import('../PdfReader'));

export default function Materials({ batch, modules, selectedId, hasTest, latestAttempt, postTestDue, moduleProgress, testLocked, testClosed, briefing }) {
    const activeModule = modules.find((module) => module.materials.some((item) => item.id === selectedId));
    const selected = activeModule?.materials.find((item) => item.id === selectedId);

    return (
        <Shell title={batch.title} className="course">
            <Link href="/member" className="crumb">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                    <path d="m15 18-6-6 6-6" />
                </svg>
                Kembali ke Training Saya
            </Link>
            <header className="course-heading">
                <h1>{batch.title}</h1>
            </header>
            {briefing && <section className="schedule-notice">
                <strong>{briefing.label}</strong>
                <p>{briefing.schedule || 'Hubungi SME untuk jadwal sesi.'} Kehadiran diperlukan untuk membuka post-test.</p>
            </section>}
            {batch.upcoming ? (
                <section className="schedule-notice" aria-label="Jadwal training">
                    <strong>Terjadwal</strong>
                    <p>Materi dibuka pada {batch.scheduled}, pukul 00.00 WIB.</p>
                    {postTestDue && <p>Tenggat post-test {postTestDue}, 23.59 WIB.</p>}
                </section>
            ) : (
                <>
                    <CourseTabs batch={batch} active="materials" hasTest={hasTest && ((!testLocked && !testClosed) || Boolean(latestAttempt))} />

                    {moduleProgress?.total > 0 && (
                        <p className="module-progress">
                            <strong>{moduleProgress.passed} dari {moduleProgress.total} modul lulus</strong>
                            {postTestDue && <span>Tenggat tes {postTestDue}, 23.59 WIB</span>}
                        </p>
                    )}

                    <div className="learning-layout">
                        {selected ? (
                            <div className="learning-main">
                                <div className="module-context">
                                    <span>{activeModule.title}</span>
                                    <a href="#outline-title" className="module-jump">Daftar modul</a>
                                </div>
                                <div className="player-heading">
                                    <h2>{selected.title}</h2>
                                    <span className="format-badge">{selected.original ? 'PowerPoint' : 'PDF'}</span>
                                </div>
                                {(activeModule.testClosed || testClosed) && (
                                    <p className="outline-deadline" role="status">Tes ditutup. Hubungi HR jika perlu perpanjangan.</p>
                                )}
                                {activeModule.testHref && (
                                    <p className="module-test-entry">
                                        <Link href={activeModule.testHref} className="outline-test">
                                            {activeModule.result?.attempts ? 'Lihat hasil post-test modul ini' : 'Mulai post-test modul ini'}
                                        </Link>
                                    </p>
                                )}
                                <Suspense fallback={<div className="reader-loading">Memuat pemutar materi…</div>}>
                                    <PdfReader key={selected.id + ':' + selected.version} url={selected.pdf} title={selected.title}
                                        read={selected.read} version={selected.version} completeHref={selected.completeHref} />
                                </Suspense>
                                {selected.original && (
                                    <div className="file-links">
                                        <a href={selected.original}>
                                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                                                <polyline points="7 10 12 15 17 10" />
                                                <line x1="12" x2="12" y1="15" y2="3" />
                                            </svg>
                                            Unduh PowerPoint
                                        </a>
                                    </div>
                                )}
                            </div>
                        ) : <p className="empty">Materi training belum tersedia.</p>}

                        {modules.length > 0 && (
                            <aside className="outline" aria-labelledby="outline-title">
                                <h2 id="outline-title" tabIndex={-1}>Modul training</h2>
                                <div key={activeModule?.id ?? 'general'}>
                                    {modules.map((module) => (
                                        <details
                                            className="outline-module"
                                            key={module.id ?? 'general'}
                                            open={module.id === activeModule?.id}
                                            data-active={module.id === activeModule?.id}
                                        >
                                            <summary className="outline-module-toggle">
                                                <span className="outline-module-title">{module.title}</span>
                                                {module.lockedBy ? <span className="outline-module-status">Terkunci</span> :
                                                    module.result?.status === 'passed' && <span className="outline-module-status">Lulus</span>}
                                            </summary>
                                            {module.lockedBy && <p className="outline-deadline">Lulus {module.lockedBy} untuk membuka modul ini.</p>}
                                            {module.materials.length > 0 && <ul>
                                                {module.materials.map((item) => (
                                                    <li key={item.id}>
                                                        <Link href={item.href} aria-current={item.id === selectedId ? 'page' : undefined}>
                                                            <span>
                                                                {item.title}
                                                                <small>{item.read ? 'Selesai dibaca' : item.original ? 'PowerPoint' : 'PDF'}</small>
                                                            </span>
                                                        </Link>
                                                    </li>
                                                ))}
                                            </ul>}
                                            {module.testHref && (
                                                <div className="outline-test-wrap">
                                                    <Link href={module.testHref} className="outline-test">
                                                        {module.result?.status === 'passed' ? 'Lulus · Lihat hasil' :
                                                            module.result?.attempts ? 'Lihat hasil post-test modul' : 'Mulai post-test modul'}
                                                    </Link>
                                                </div>
                                            )}
                                            {!module.lockedBy && module.result && !module.testHref && (
                                                <p className="outline-deadline">{module.testClosed ? 'Tes ditutup. Hubungi HR jika perlu perpanjangan.' : briefing ? 'Menunggu kehadiran sosialisasi.' : module.needsReading ? 'Selesaikan semua materi untuk membuka post-test.' :
                                                    module.materials.length === 0 ? 'Materi belum tersedia.' : 'Post-test modul belum tersedia.'}</p>
                                            )}
                                        </details>
                                    ))}
                                </div>
                                {hasTest && (
                                    <div className="outline-test-wrap">
                                        {testClosed && !latestAttempt ? <p className="outline-deadline">Tes ditutup.</p> : (testLocked && !latestAttempt) ? <p className="outline-deadline">{briefing ? 'Menunggu kehadiran sosialisasi.' : 'Selesaikan semua materi untuk membuka post-test akhir.'}</p> : (
                                            <Link href={batch.testHref} className="outline-test">
                                                {latestAttempt ? 'Lihat hasil post-test' : 'Mulai post-test akhir'}
                                            </Link>
                                        )}
                                        {postTestDue && <p className="outline-deadline">Tenggat tes {postTestDue}, 23.59 WIB</p>}
                                    </div>
                                )}
                            </aside>
                        )}
                    </div>
                </>
            )}
        </Shell>
    );
}

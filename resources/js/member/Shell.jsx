import { Head, Link, usePage } from '@inertiajs/react';

export function Brand() {
    return (
        <Link href="/member" className="brand">
            <img src="/images/brand/otsuka.png" alt="Otsuka" width="76" height="33" />
            <span>Training SME</span>
        </Link>
    );
}

export default function Shell({ title, children, className = '', home = '/member', homeLabel = 'Training Saya' }) {
    const { url, props: { insidePanel, trainingWorkspace, portalRole, trainingNotice } } = usePage();
    if (portalRole === 'manager') { home = '/member/tim'; homeLabel = 'Tim Saya'; }
    if (insidePanel) {
        return <section className={'panel-workflow ' + className}>
            <Head title={title} />
            {trainingNotice && <p className="schedule-notice" role="status">{trainingNotice}</p>}
            {children}
        </section>;
    }
    const isHome = url === home || url.startsWith(home + '?');

    return (
        <>
            <Head title={title} />
            <a href="#main" className="skip-link">Lewati ke isi</a>
            <header className="portal-header">
                <div className={'portal-bar' + (trainingWorkspace ? ' has-workspace' : ' has-portal-links')}>
                    <Brand />
                    <nav aria-label="Navigasi utama">
                        <div className="portal-links">
                        {portalRole === 'super_admin' ? <a className="nav-pill" href="/admin">Dasbor admin</a> : <Link href={home} aria-current={isHome ? 'page' : undefined} className={'nav-pill' + (isHome ? ' is-active' : '')}>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z" />
                                <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z" />
                            </svg>
                            {homeLabel}
                        </Link>}
                        {['member', 'manager'].includes(portalRole) && <>
                            <Link href="/member/akun" className="nav-pill" aria-current={url.startsWith('/member/akun') ? 'page' : undefined}>
                                Akun Saya
                            </Link>
                            <Link href="/member/kepatuhan" className="nav-pill" aria-current={url.startsWith('/member/kepatuhan') ? 'page' : undefined}>
                                Kepatuhan & evaluasi
                            </Link>
                            <Link href="/member/notifikasi" className="nav-pill" aria-current={url.startsWith('/member/notifikasi') ? 'page' : undefined}>
                                Notifikasi
                            </Link>
                        </>}
                        {trainingWorkspace && <a href={trainingWorkspace} className="nav-pill workspace-link">Kelola Training</a>}
                        </div>
                        <Link href="/member/logout" method="post" as="button" className="logout-btn" aria-label="Keluar"
                            onSuccess={() => {
                                try {
                                    for (const key of Object.keys(sessionStorage)) {
                                        if (key.startsWith('training-quiz:')) sessionStorage.removeItem(key);
                                    }
                                } catch {}
                            }}>
                            <span className="logout-sign" aria-hidden="true">
                                <svg viewBox="0 0 512 512">
                                    <path d="M377.9 105.9L500.7 228.7c7.2 7.2 11.3 17.1 11.3 27.3s-4.1 20.1-11.3 27.3L377.9 406.1c-6.4 6.4-15 9.9-24 9.9c-18.7 0-33.9-15.2-33.9-33.9l0-62.1-128 0c-17.7 0-32-14.3-32-32l0-64c0-17.7 14.3-32 32-32l128 0 0-62.1c0-18.7 15.2-33.9 33.9-33.9c9 0 17.6 3.6 24 9.9zM160 96L96 96c-17.7 0-32 14.3-32 32l0 256c0 17.7 14.3 32 32 32l64 0c17.7 0 32 14.3 32 32s-14.3 32-32 32l-64 0c-53 0-96-43-96-96L0 128C0 75 43 32 96 32l64 0c17.7 0 32 14.3 32 32s-14.3 32-32 32z" />
                                </svg>
                            </span>
                            <span className="logout-text">Keluar</span>
                        </Link>
                    </nav>
                </div>
            </header>
            <main id="main" tabIndex={-1} className={'portal-main ' + className}>

                {trainingNotice && <p className="schedule-notice" role="status">{trainingNotice}</p>}
                {children}
            </main>
        </>
    );
}

export function CourseTabs({ batch, active, hasTest = true }) {
    return (
        <nav className="course-tabs" aria-label="Isi training">
            <Link href={batch.href} aria-current={active === 'materials' ? 'page' : undefined}>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                    <path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z" />
                    <polyline points="14 2 14 8 20 8" />
                </svg>
                Materi
            </Link>
            {hasTest && (
                <Link href={batch.testHref} aria-current={active === 'test' ? 'page' : undefined}>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                        <path d="M9 11l3 3L22 4" />
                        <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11" />
                    </svg>
                    Post-test
                </Link>
            )}
        </nav>
    );
}

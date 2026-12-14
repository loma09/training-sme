import { Head, Link } from '@inertiajs/react';

export function Brand() {
    return (
        <Link href="/member" className="brand">
            <img src="/images/brand/otsuka.png" alt="Otsuka" width="75" height="33" />
            <span>Training SME</span>
        </Link>
    );
}

export default function Shell({ title, children, className = '' }) {
    return (
        <>
            <Head title={title} />
            <a href="#main" className="skip-link">Lewati ke isi</a>
            <header className="portal-header">
                <div className="portal-bar">
                    <Brand />
                    <nav aria-label="Navigasi utama">
                        <Link href="/member">Training Saya</Link>
                        <Link href="/member/logout" method="post" as="button" className="exit-link">Keluar</Link>
                    </nav>
                </div>
            </header>
            <main id="main" tabIndex={-1} className={'portal-main ' + className}>{children}</main>
        </>
    );
}

export function CourseTabs({ batch, active, hasTest = true }) {
    return (
        <nav className="course-tabs" aria-label="Isi training">
            <Link href={batch.href} aria-current={active === 'materials' ? 'page' : undefined}>Materi</Link>
            {hasTest && <Link href={batch.testHref} aria-current={active === 'test' ? 'page' : undefined}>Post-test</Link>}
        </nav>
    );
}

import { useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { drawPdfPage, loadPdf } from './pdf';

export default function PdfReader({ url, title, read, version, completeHref }) {
    const stage = useRef(null);
    const target = useRef(null);
    const fullscreenButton = useRef(null);
    const viewed = useRef(new Set());
    const [viewedCount, setViewedCount] = useState(0);
    const form = useForm({ version });
    const [pdf, setPdf] = useState(null);
    const [page, setPage] = useState(1);
    const [width, setWidth] = useState(0);
    const [expanded, setExpanded] = useState(false);
    const [state, setState] = useState('loading');

    useEffect(() => {
        const loading = loadPdf(url);
        let active = true;
        loading.promise.then((value) => { if (active) setPdf(value); }).catch(() => { if (active) setState('error'); });
        return () => {
            active = false;
            void loading.destroy().catch(() => {});
        };
    }, [url]);

    useEffect(() => {
        const node = stage.current;
        const resize = () => {
            const padding = parseFloat(getComputedStyle(node).paddingInlineStart) * 2;
            setWidth(Math.max(0, node.clientWidth - padding));
        };
        const observer = new ResizeObserver(resize);
        observer.observe(node);
        resize();
        return () => observer.disconnect();
    }, []);

    useEffect(() => {
        if (!pdf || width < 1) return;
        let active = true;
        let render;
        (async () => {
            try {
                const current = await pdf.getPage(page);
                if (!active) return;
                render = drawPdfPage(current, width, Math.min(devicePixelRatio || 1, 2));
                await render.task.promise;
                if (!active) return;
                const canvas = target.current;
                canvas.width = render.canvas.width;
                canvas.height = render.canvas.height;
                canvas.style.width = render.viewport.width + 'px';
                canvas.style.height = render.viewport.height + 'px';
                canvas.getContext('2d').drawImage(render.canvas, 0, 0);
                canvas.setAttribute('aria-label', 'Halaman ' + page + ' dari ' + pdf.numPages);
                viewed.current.add(page);
                setViewedCount(viewed.current.size);
                setState('ready');
            } catch {
                if (active) setState('error');
            }
        })();

        return () => {
            active = false;
            render?.task.cancel();
        };
    }, [pdf, width, page]);

    useEffect(() => {
        if (!expanded) return;
        const close = (event) => {
            if (event.key === 'Escape') {
                setExpanded(false);
                fullscreenButton.current?.focus();
            }
        };
        document.body.classList.add('reader-open');
        window.addEventListener('keydown', close);
        return () => {
            window.removeEventListener('keydown', close);
            document.body.classList.remove('reader-open');
        };
    }, [expanded]);

    function move(delta) {
        const next = page + delta;
        if (next < 1 || next > pdf.numPages) return;
        stage.current.scrollTo(0, 0);
        setPage(next);
    }

    return (
        <section className={'pdf-reader' + (expanded ? ' expanded' : '')} aria-label={title}>
            <div className="pdf-stage" ref={stage}>
                {state === 'loading' && <p role="status">Memuat materi…</p>}
                {state === 'error' && <p role="status">PDF gagal dimuat. Muat ulang halaman untuk mencoba lagi.</p>}
                <canvas ref={target} hidden={state !== 'ready'} data-page />
            </div>
            <div className="reader-toolbar">
                <div>
                    <button type="button" onClick={() => move(-1)} disabled={!pdf || page <= 1} aria-label="Halaman sebelumnya">Sebelumnya</button>
                    <output aria-live="polite">{pdf ? page + ' / ' + pdf.numPages : '—'}</output>
                    <button type="button" onClick={() => move(1)} disabled={!pdf || page >= pdf.numPages} aria-label="Halaman berikutnya">Berikutnya</button>
                </div>
                <div>
                    <button type="button" ref={fullscreenButton} onClick={() => setExpanded(!expanded)} aria-pressed={expanded}>{expanded ? 'Tutup layar penuh' : 'Layar penuh'}</button>
                </div>
            </div>
            <div className="reader-completion">
                {read ? <span>Selesai dibaca</span> : (
                    <>
                        <span>{pdf && viewedCount === pdf.numPages
                            ? 'Konfirmasi jika sudah selesai membaca.'
                            : 'Buka semua halaman untuk menandai materi selesai.'}</span>
                        <button type="button" className="outline-test"
                            disabled={!pdf || viewedCount !== pdf.numPages || form.processing}
                            onClick={() => form.post(completeHref, { preserveScroll: true })}>
                            Tandai selesai dibaca
                        </button>
                    </>
                )}
                {form.errors.version && <span role="alert">{form.errors.version}</span>}
            </div>
        </section>
    );
}

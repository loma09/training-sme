import { useEffect, useRef, useState } from 'react';
import { drawPdfPage, loadPdf } from './pdf';
import PreviewLoading from './PreviewLoading';

export default function PdfCover({ url }) {
    const target = useRef(null);
    const [state, setState] = useState('loading');

    useEffect(() => {
        const loading = loadPdf(url);
        let active = true;
        let render;
        (async () => {
            try {
                const pdf = await loading.promise;
                const page = await pdf.getPage(1);
                if (!active) return;
                render = drawPdfPage(page, 900, 1);
                await render.task.promise;
                if (!active) return;
                const canvas = target.current;
                canvas.width = render.canvas.width;
                canvas.height = render.canvas.height;
                canvas.getContext('2d').drawImage(render.canvas, 0, 0);
                setState('ready');
            } catch {
                if (active) setState('error');
            }
        })();

        return () => {
            active = false;
            render?.task.cancel();
            void loading.destroy().catch(() => {});
        };
    }, [url]);

    return (
        <div className="course-cover">
            <canvas ref={target} hidden={state !== 'ready'} role="img" aria-label="Pratinjau halaman pertama materi" />
            {state === 'loading' && <PreviewLoading />}
            {state === 'error' && <p role="status">Pratinjau tidak tersedia.</p>}
        </div>
    );
}

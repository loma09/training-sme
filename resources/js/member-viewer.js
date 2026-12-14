import * as pdfjs from 'pdfjs-dist';
import workerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url';

pdfjs.GlobalWorkerOptions.workerSrc = workerUrl;

const reader = document.querySelector('[data-reader]');
if (reader) openViewer(reader);

const cover = document.querySelector('[data-course-cover]');
if (cover) drawCover(cover);

async function drawCover(cover) {
    const loading = pdfjs.getDocument({ url: cover.dataset.courseCover });
    try {
        const pdf = await loading.promise;
        const page = await pdf.getPage(1);
        const base = page.getViewport({ scale: 1 });
        const viewport = page.getViewport({ scale: 900 / base.width });
        const canvas = cover.querySelector('canvas');
        canvas.width = Math.ceil(viewport.width);
        canvas.height = Math.ceil(viewport.height);
        await page.render({ canvas, viewport }).promise;
        cover.querySelector('[data-cover-fallback]').hidden = true;
        canvas.hidden = false;
    } catch (error) {
        console.warn('Pratinjau materi:', error.message);
    } finally {
        await loading.destroy();
    }
}

async function openViewer(reader) {
    const canvas = reader.querySelector('[data-page]');
    const stage = reader.querySelector('.reader-stage');
    const tools = reader.querySelector('.reader-tools');
    const message = reader.querySelector('[data-message]');
    const previous = reader.querySelector('[data-prev]');
    const next = reader.querySelector('[data-next]');
    const zoom = reader.querySelector('[data-zoom]');
    const full = reader.querySelector('[data-full]');
    const count = reader.querySelector('[data-count]');

    let number = 1;
    let enlarged = false;
    let renderRevision = 0;
    let task;
    let documentPdf;
    let lastWidth = stage.clientWidth;

    try {
        documentPdf = await pdfjs.getDocument({ url: reader.dataset.reader }).promise;
    } catch (error) {
        console.warn('PDF.js:', error.message);
        message.textContent = 'Materi belum bisa dimuat. Coba buka PDF di tab baru.';
        return;
    }

    async function draw() {
        const revision = ++renderRevision;
        task?.cancel();
        count.value = number + ' / ' + documentPdf.numPages;
        previous.disabled = number === 1;
        next.disabled = number === documentPdf.numPages;

        try {
            const page = await documentPdf.getPage(number);
            if (revision !== renderRevision) return;
            const base = page.getViewport({ scale: 1 });
            const gutter = parseFloat(getComputedStyle(stage).paddingInlineStart) * 2 + 2;
            const width = Math.max(1, stage.clientWidth - gutter);
            const ratio = Math.min(window.devicePixelRatio || 1, 2);
            const viewport = page.getViewport({ scale: (width / base.width) * (enlarged ? 1.6 : 1) });
            const buffer = document.createElement('canvas');
            buffer.width = Math.ceil(viewport.width * ratio);
            buffer.height = Math.ceil(viewport.height * ratio);
            task = page.render({ canvas: buffer, viewport, transform: [ratio, 0, 0, ratio, 0, 0] });
            await task.promise;
            if (revision !== renderRevision) return;

            canvas.width = buffer.width;
            canvas.height = buffer.height;
            canvas.style.width = viewport.width + 'px';
            canvas.style.height = viewport.height + 'px';
            canvas.getContext('2d').drawImage(buffer, 0, 0);
            canvas.setAttribute('aria-label', 'Halaman ' + number + ' dari ' + documentPdf.numPages);
            canvas.hidden = false;
            message.hidden = true;
            tools.hidden = false;
        } catch (error) {
            if (revision !== renderRevision || error.name === 'RenderingCancelledException') return;
            canvas.hidden = true;
            message.textContent = 'Halaman belum bisa ditampilkan. Coba buka PDF di tab baru.';
            message.hidden = false;
        }
    }

    function move(step) {
        const target = number + step;
        if (target < 1 || target > documentPdf.numPages) return;
        number = target;
        stage.scrollTo(0, 0);
        draw();
    }

    previous.addEventListener('click', () => move(-1));
    next.addEventListener('click', () => move(1));
    zoom.addEventListener('click', () => {
        enlarged = !enlarged;
        stage.classList.toggle('zoomed', enlarged);
        zoom.setAttribute('aria-pressed', String(enlarged));
        zoom.textContent = enlarged ? 'Pas lebar' : 'Perbesar';
        draw();
    });

    function expanded(value) {
        reader.classList.toggle('expanded', value);
        document.body.classList.toggle('reader-open', value);
        full.setAttribute('aria-pressed', String(value));
        full.textContent = value ? 'Tutup layar penuh' : 'Layar penuh';
        draw();
    }

    full.addEventListener('click', () => expanded(!reader.classList.contains('expanded')));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && reader.classList.contains('expanded')) expanded(false);
    });

    new ResizeObserver(() => {
        if (stage.clientWidth === lastWidth) return;
        lastWidth = stage.clientWidth;
        draw();
    }).observe(stage);

    await draw();
}

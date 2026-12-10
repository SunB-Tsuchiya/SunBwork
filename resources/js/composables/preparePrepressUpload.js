import workerUrl from 'pdfjs-dist/build/pdf.worker.mjs?url';

const pdfImages = new WeakMap();
const maxFileSize = 20 * 1024 * 1024;

export class PrepressPdfError extends Error {}

export async function preparePrepressUpload(file) {
    if (!file || (file.type !== 'application/pdf' && !file.name.toLowerCase().endsWith('.pdf'))) {
        return file;
    }

    if (file.size > maxFileSize) {
        throw new PrepressPdfError('PDFは20MB以下のファイルを選んでください。');
    }

    if (!pdfImages.has(file)) {
        pdfImages.set(file, renderFirstPage(file).catch(() => {
            pdfImages.delete(file);
            throw new PrepressPdfError('PDFの1ページ目を画像に変換できませんでした。');
        }));
    }

    return pdfImages.get(file);
}

async function renderFirstPage(file) {
    const pdfjs = await import('pdfjs-dist');
    pdfjs.GlobalWorkerOptions.workerSrc = workerUrl;

    const documentTask = pdfjs.getDocument({
        data: await file.arrayBuffer(),
        isEvalSupported: false,
    });
    let canvas;
    try {
        const pdf = await documentTask.promise;
        const page = await pdf.getPage(1);
        const { width, height } = page.getViewport({ scale: 1 });
        const viewport = page.getViewport({
            scale: Math.min(200 / 72, 1800 / width, 2800 / height),
        });

        canvas = document.createElement('canvas');
        canvas.width = Math.ceil(viewport.width);
        canvas.height = Math.ceil(viewport.height);
        await page.render({
            canvas,
            canvasContext: canvas.getContext('2d', { alpha: false }),
            viewport,
            background: '#ffffff',
        }).promise;

        const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
        if (!blob || blob.size > maxFileSize) {
            throw new Error('Could not create an uploadable PNG.');
        }

        return new File([blob], file.name, { type: 'image/png', lastModified: file.lastModified });
    } finally {
        if (canvas) {
            canvas.width = 0;
            canvas.height = 0;
        }
        await documentTask.destroy();
    }
}

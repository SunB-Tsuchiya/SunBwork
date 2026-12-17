import workerUrl from 'pdfjs-dist/legacy/build/pdf.worker.min.mjs?url';
import { route } from 'ziggy-js';

const pdfImages = new WeakMap();
const maxFileSize = 20 * 1024 * 1024;

export class PrepressPdfError extends Error {}

const isPdf = file => file && (file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf'));

function diagnosticReason(error, status) {
    if (status >= 400) return 'http-error';
    const message = error?.message ?? '';
    if (/withResolvers/.test(message)) return 'promise-with-resolvers';
    if (/getOrInsertComputed|getOrInsert/.test(message)) return 'map-get-or-insert';
    if (/fake worker|worker script|worker version/i.test(message)) return 'worker';
    if (/out of memory|canvas.*(?:limit|memory)/i.test(message)) return 'memory';
    if (error?.name === 'PasswordException') return 'password';
    if (error?.name === 'InvalidPDFException') return 'invalid-pdf';
    if (error?.name === 'NotReadableError') return 'file-unreadable';
    if (error?.name === 'EncodingError') return 'encoding';
    if (error?.name === 'SyntaxError') return 'syntax';
    if (error?.code === 'ERR_NETWORK') return 'network';
    if (error?.name === 'TypeError') return 'type-error';
    return 'unknown';
}

export function reportPrepressPdfFailure(file, stage, error, status = null) {
    if (!isPdf(file)) return '';
    const id = 'PDF-' + Array.from(crypto.getRandomValues(new Uint8Array(6)), byte => byte.toString(16).padStart(2, '0')).join('');
    try {
        // The diagnostic contains codes only, so it can be sent even before an upload starts.
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
        fetch(route('prepress.ocr.analyze'), {
            method: 'POST',
            credentials: 'same-origin',
            keepalive: true,
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify({
                pdf_diagnostic: {
                    id, stage, reason: diagnosticReason(error, status), status,
                    promise_with_resolvers: typeof Promise.withResolvers === 'function',
                    map_get_or_insert: typeof Map.prototype.getOrInsertComputed === 'function',
                },
            }),
        }).catch(() => {});
    } catch {
        // Still show the reference when the browser cannot send the diagnostic.
    }

    return `（問い合わせ番号 ${id}）\nこの番号を担当者に送ってください。`;
}

export async function preparePrepressUpload(file) {
    if (!isPdf(file)) return file;

    if (!pdfImages.has(file)) {
        pdfImages.set(file, renderFirstPage(file).catch(error => {
            pdfImages.delete(file);
            throw error;
        }));
    }

    return pdfImages.get(file);
}

async function renderFirstPage(file) {
    let stage = 'file-size';
    let documentTask;
    let canvas;
    try {
        if (file.size > maxFileSize) throw new Error('PDF exceeds the upload limit');
        stage = 'read-file';
        const data = await file.arrayBuffer();
        stage = 'load-module';
        // Keep the library and worker on the same legacy build for browsers missing newer JS APIs.
        const pdfjs = await import('pdfjs-dist/legacy/build/pdf.min.mjs');
        pdfjs.GlobalWorkerOptions.workerSrc = workerUrl;

        stage = 'open-pdf';
        documentTask = pdfjs.getDocument({ data, isEvalSupported: false });
        const pdf = await documentTask.promise;

        stage = 'first-page';
        const page = await pdf.getPage(1);
        const { width, height } = page.getViewport({ scale: 1 });
        const viewport = page.getViewport({
            scale: Math.min(200 / 72, 1800 / width, 2800 / height),
        });

        stage = 'render';
        canvas = document.createElement('canvas');
        canvas.width = Math.ceil(viewport.width);
        canvas.height = Math.ceil(viewport.height);
        await page.render({
            canvas,
            canvasContext: canvas.getContext('2d', { alpha: false }),
            viewport,
            background: '#ffffff',
        }).promise;

        stage = 'encode';
        const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
        if (!blob || blob.size > maxFileSize) throw new Error('Could not create an uploadable PNG');

        stage = 'package';
        return new File([blob], file.name, { type: 'image/png', lastModified: file.lastModified });
    } catch (error) {
        const message = stage === 'file-size'
            ? 'PDFは20MB以下のファイルを選んでください。'
            : 'PDFの1ページ目を画像に変換できませんでした。';
        throw new PrepressPdfError(message + reportPrepressPdfFailure(file, stage, error));
    } finally {
        if (canvas) {
            canvas.width = 0;
            canvas.height = 0;
        }
        await documentTask?.destroy().catch(() => {});
    }
}

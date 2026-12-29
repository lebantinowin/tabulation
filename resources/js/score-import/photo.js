import model from './handwriting.bin?url';
import { features, predict } from './digits';

let weights;
async function classifier() {
    if (!weights) {
        const response = await fetch(model);
        if (!response.ok) throw new Error('The handwriting reader did not load. Check your connection.');
        weights = new Float32Array(await response.arrayBuffer());
    }
    return weights;
}

// Project PDF coordinates into the photo using the four registration squares.
function project([a, b, c, d], marks) {
    const dx = a.x - b.x + c.x - d.x, dy = a.y - b.y + c.y - d.y;
    const det = (b.x - c.x) * (d.y - c.y) - (d.x - c.x) * (b.y - c.y);
    const g = (dx * (d.y - c.y) - dy * (d.x - c.x)) / det;
    const h = (dy * (b.x - c.x) - dx * (b.y - c.y)) / det;
    return (x, y) => {
        const u = (x - marks[0][0]) / (marks[1][0] - marks[0][0]);
        const v = (y - marks[0][1]) / (marks[2][1] - marks[0][1]);
        const f = 1 + g * u + h * v;
        return [
            Math.round((a.x * (1 - u - v) + b.x * (1 + g) * u + d.x * (1 + h) * v) / f),
            Math.round((a.y * (1 - u - v) + b.y * (1 + g) * u + d.y * (1 + h) * v) / f),
        ];
    };
}

// Find isolated, solid black squares. Ignore text, the smaller page code and grid lines.
function squares(gray, w, h) {
    const dark = new Uint8Array(w * h);
    const span = Math.max(w, h);
    const radius = Math.round(span / 36);
    for (let y = 1; y < h - 1; y++) {
        const above = Math.max(0, y - radius) * w, below = Math.min(h - 1, y + radius) * w;
        for (let x = 1; x < w - 1; x++) {
            const index = y * w + x;
            const ref = Math.max(gray[above + x], gray[below + x],
                gray[y * w + Math.max(0, x - radius)], gray[y * w + Math.min(w - 1, x + radius)]);
            if (gray[index] < Math.min(145, ref * .64)) dark[index] = 1;
        }
    }
    const found = [], queue = new Int32Array(dark.length);
    const offsets = [-1, 1, -w, w];
    for (let start = 0; start < dark.length; start++) {
        if (!dark[start]) continue;
        let x1 = w, x2 = 0, y1 = h, y2 = 0, count = 1;
        queue[0] = start;
        dark[start] = 0;
        for (let j = 0; j < count; j++) {
            const i = queue[j], x = i % w, y = Math.floor(i / w);
            x1 = Math.min(x1, x); x2 = Math.max(x2, x);
            y1 = Math.min(y1, y); y2 = Math.max(y2, y);
            for (const delta of offsets) {
                if (dark[i + delta]) {
                    dark[i + delta] = 0;
                    queue[count++] = i + delta;
                }
            }
        }
        const width = x2 - x1 + 1, height = y2 - y1 + 1;
        if (width < span * .008 || width > span * .034 || width / height < .62 || width / height > 1.65) continue;
        const fill = count / (width * height);
        if (fill >= .58) found.push({ x: (x1 + x2) / 2, y: (y1 + y2) / 2, rank: count * fill });
    }
    return found.sort((a, b) => b.rank - a.rank).slice(0, 14);
}

function align(gray, w, h, sheet) {
    const candidates = squares(gray, w, h);
    const at = (x, y) => gray[y * w + x] ?? 255;
    let readable = false;
    const distance = (a, b) => Math.hypot(a.x - b.x, a.y - b.y);
    for (const a of candidates) {
        for (const b of candidates) {
            const width = distance(a, b);
            if (width < .44 * Math.max(w, h)) continue;
            for (const d of candidates) {
                const height = distance(a, d);
                if (height < .34 * width || height > .84 * width) continue;
                if ((b.x-a.x)*(d.y-a.y) - (b.y-a.y)*(d.x-a.x) < .78 * height * width) continue;
                for (const c of candidates) {
                    if (distance(c, { x: b.x + d.x - a.x, y: b.y + d.y - a.y }) > .29 * width) continue;
                    const position = project([a, b, c, d], sheet.marks);
                    const pixel = (x, y) => at(...position(x, y));
                    let bits = '';
                    for (let i = 0; i < sheet.pages[0].bits.length; i++) {
                        const x = sheet.tagX + i * sheet.tagPitch;
                        const white = Math.max(pixel(x, sheet.tagY - 7), pixel(x, sheet.tagY + 7));
                        const samples = [-1, 0, 1].map(dx => pixel(x + dx, sheet.tagY));
                        bits += samples.filter(v => v < white * .60).length >= 2 ? '1' : '0';
                    }
                    const page = sheet.pages.find(p => p.bits === bits);
                    if (page) return { page, pixel };
                    if (bits.startsWith('11010') && bits.endsWith('10011')) readable = true;
                }
            }
        }
    }
    throw new Error(readable
        ? 'This sheet does not match the selected judge, event or current template. Check the printed code.'
        : 'Could not read the page. Photograph the entire printed sheet in good light with all four black corners visible.');
}

function readDigit(pixel, x, y, sheet, network) {
    const w = (sheet.boxWidth - 4) * 2, h = (sheet.boxHeight - 4) * 2;
    const samples = new Uint8Array(w * h);
    for (let i = 0; i < samples.length; i++) {
        samples[i] = pixel(x + (i % w - w / 2) / 2, y + (Math.floor(i / w) - h / 2) / 2);
    }
    const white = samples.slice().sort()[Math.floor(samples.length * .84)];
    const ink = samples.map(v => v < white * .74 ? 1 : 0);
    const count = ink.reduce((a, b) => a + b);
    if (count < 7) return { value: '', unsure: count > 1 };
    const { digit, confidence } = predict(network, features(ink, w, h));
    return { value: String(digit), unsure: confidence < .93 || count < 32 || count > samples.length * .65 };
}

function readScore(sheet, page, pixel, network, row, col) {
    const x = sheet.startX + (col + .5) * page.width;
    const y = sheet.startY + (row + .5) * sheet.rowHeight;
    const span = (sheet.digits + 1) * sheet.pitch + sheet.dotGap;
    const digits = Array.from({ length: sheet.digits + 2 }, (_, i) =>
        readDigit(pixel, x - span / 2 + i * sheet.pitch + (i >= sheet.digits ? sheet.dotGap : 0), y, sheet, network));
    const whole = digits.slice(0, sheet.digits).map(d => d.value || ' ').join('').trimStart();
    const fraction = digits.slice(sheet.digits).map(d => d.value || ' ').join('').trimEnd();
    const gap = whole.includes(' ') || fraction.includes(' ') || (!whole && !!fraction);
    const value = gap ? '' : whole + (fraction ? '.' + fraction : '');
    const preview = document.createElement('canvas');
    preview.width = (span + sheet.boxWidth + 4) * 2;
    preview.height = 58;
    const ctx = preview.getContext('2d');
    const image = ctx.createImageData(preview.width, preview.height);
    for (let i = 0; i < preview.width * preview.height; i++) {
        const v = pixel(x + (i % preview.width - preview.width / 2) / 2, y + (Math.floor(i / preview.width) - 29) / 2);
        image.data.fill(v, 4 * i, 4 * i + 3);
        image.data[4 * i + 3] = 255;
    }
    ctx.putImageData(image, 0, 0);
    return { value, unsure: gap || digits.some(d => d.unsure), preview };
}

export async function photoCells(file, sheet) {
    const bitmap = await createImageBitmap(file);
    const scale = Math.min(1, 2300 / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement('canvas');
    const w = canvas.width = Math.round(bitmap.width * scale);
    const h = canvas.height = Math.round(bitmap.height * scale);
    const ctx = canvas.getContext('2d');
    ctx.drawImage(bitmap, 0, 0, w, h);
    bitmap.close();
    if (Math.max(w, h) < 900) throw new Error('Use a clearer photo with at least 900 pixels on its long edge.');
    const rgba = ctx.getImageData(0, 0, w, h).data;
    const gray = new Uint8Array(w * h);
    for (let i = 0; i < gray.length; i++) gray[i] = (rgba[4*i] + 2*rgba[4*i+1] + rgba[4*i+2]) / 4;
    const { page, pixel } = align(gray, w, h, sheet);
    const network = await classifier();
    const cells = [];
    page.rows.forEach((row, i) => page.columns.forEach((column, j) => {
        cells.push({ row, column, ...readScore(sheet, page, pixel, network, i, j) });
    }));
    return { cells, page: page.number };
}

// Normalize ink to the same 14 by 14 frame for both training and scoring.
const size = 14;
export const inputs = size * size + 1;
export const hidden = 64;

export function features(pixels, width, height, slant = 0) {
    let left = width, right = -1, top = height, bottom = -1;
    const ink = [];
    for (let i = 0; i < pixels.length; i++) {
        if (pixels[i] < .42) continue;
        const x = i % width, y = Math.floor(i / width);
        left = Math.min(left, x);
        right = Math.max(right, x);
        top = Math.min(top, y);
        bottom = Math.max(bottom, y);
        ink.push(i);
    }
    if (right < left) return null;
    const vector = new Float32Array(inputs);
    const scale = (size - 3) / Math.max(1, right - left, bottom - top);
    for (const index of ink) {
        const dy = Math.floor(index / width) - (top + bottom) / 2;
        const x = (index % width - (left + right) / 2 + slant * dy) * scale + (size - 1) / 2;
        const y = dy * scale + (size - 1) / 2;
        const px = Math.floor(x), py = Math.floor(y);
        for (let a = 0; a <= 1; a++) {
            for (let b = 0; b <= 1; b++) {
                const weight = (1 - Math.abs(x - px - a)) * (1 - Math.abs(y - py - b));
                const j = (py + b) * size + px + a;
                vector[j] = Math.min(1, vector[j] + weight * scale * scale);
            }
        }
    }
    vector[inputs - 1] = 1;
    return vector;
}

export function predict(weights, vector) {
    const activation = new Float32Array(hidden);
    for (let i = 0; i < inputs; i++) {
        if (!vector[i]) continue;
        for (let h = 0; h < hidden; h++) activation[h] += weights[i * hidden + h] * vector[i];
    }
    const logits = new Float32Array(10);
    for (let h = 0; h < hidden; h++) {
        activation[h] = Math.max(0, activation[h]);
        for (let k = 0; k < 10; k++) logits[k] += activation[h] * weights[(inputs + k) * hidden + h];
    }
    const best = Math.max(...logits);
    const digit = logits.indexOf(best);
    const probabilities = logits.map(x => Math.exp(x - best));
    const sum = probabilities.reduce((a, b) => a + b);
    for (let k = 0; k < 10; k++) probabilities[k] /= sum;
    return { digit, confidence: probabilities[digit], probabilities, activation };
}

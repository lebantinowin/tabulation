// Rebuild with node scripts/train-score-digits.mjs. Hold out the final tenth of each digit.
import mnist from 'mnist';
import { writeFileSync } from 'node:fs';
import { features, hidden, inputs, predict } from '../resources/js/score-import/digits.js';

let seed = 2841;
const random = () => (seed = Math.imul(1664525, seed) + 1013904223 >>> 0) / 4294967296;
const weights = Float32Array.from({ length: (inputs + 10) * hidden }, () => (random() - .5) * .24);
const train = [], test = [];
for (let digit = 0; digit < 10; digit++) {
    const samples = mnist[digit];
    for (let i = 0; i < samples.length; i++) {
        const pixels = samples.get(i);
        const vector = features(pixels, 28, 28);
        if (i < Math.floor(samples.length * .9)) train.push({ pixels, vector, digit });
        else test.push({ vector, digit });
    }
}
for (let epoch = 0; epoch < 24; epoch++) {
    const rate = .023 * Math.pow(.905, epoch);
    for (let i = train.length - 1; i >= 0; i--) {
        const j = Math.floor(random() * (i + 1));
        [train[i], train[j]] = [train[j], train[i]];
        const sample = train[i];
        const x = random() < .5 ? sample.vector : features(sample.pixels, 28, 28, (random() - .5) * .36);
        const { probabilities, activation } = predict(weights, x);
        probabilities[sample.digit] -= 1;
        for (let h = 0; h < hidden; h++) {
            if (!activation[h]) continue;
            let gradient = 0;
            for (let k = 0; k < 10; k++) {
                const index = (inputs + k) * hidden + h;
                gradient += probabilities[k] * weights[index];
                weights[index] -= rate * probabilities[k] * activation[h];
            }
            activation[h] = gradient * rate;
        }
        for (let p = 0; p < inputs; p++) {
            if (!x[p]) continue;
            for (let h = 0; h < hidden; h++) weights[p * hidden + h] -= x[p] * activation[h];
        }
    }
}
const correct = test.filter(t => predict(weights, t.vector).digit === t.digit).length;
console.log('Held-out MNIST digits correct:', correct, '/', test.length);
if (correct / test.length < .93) throw new Error('Check digit normalization and training.');
writeFileSync(new URL('../resources/js/score-import/handwriting.bin', import.meta.url), weights);

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import mnist from 'mnist';
import { utils, write } from '@e965/xlsx';
import { features, predict } from '../../resources/js/score-import/digits.js';
import { spreadsheetCells, template } from '../../resources/js/score-import/spreadsheet.js';

const sheet = {
    code: 'A8BB90CF8110', eventName: 'Talent', judgeName: 'Judge',
    rows: [{ number: '1', name: 'Ñora, Jane', id: 3 }, { number: '2', name: 'Joy', id: 6 }],
    columns: [{ name: 'Beauty, poise', id: 1, max: 10 }, { name: 'Skill', id: 8, max: 50 }],
};
const parse = text => spreadsheetCells(new TextEncoder().encode(text), sheet);

test('CSV handles commas, reordered columns, blanks and zero scores', () => {
    const cells = parse('Number,Contestant,Skill,"Beauty, poise"\n1,"Ñora, Jane",0,9.5\n2,Joy,22,\n');
    assert.deepEqual(cells.map(c => [c.row.id, c.column.id, c.value]), [[3, 8, '0'], [3, 1, '9.5'], [6, 8, '22']]);
    const csv = new TextDecoder().decode(template(sheet, 'csv'));
    assert.equal(parse(csv.replace('Joy,,', 'Joy,9,')).at(-1).value, '9');
    assert.throws(() => parse(csv.replace(sheet.code, 'OTHER')), /sheet code/);
});

test('read Excel and OpenDocument workbooks and reject formulas', () => {
    const workbook = utils.book_new();
    const tab = utils.aoa_to_sheet([['Number', 'Skill'], [1, 42.75]]);
    utils.book_append_sheet(workbook, tab, 'Scores');
    for (const bookType of ['xlsx', 'xls', 'xlsb', 'ods']) {
        assert.equal(spreadsheetCells(write(workbook, { type: 'array', bookType }), sheet)[0].value, '42.75');
    }
    tab.B2.f = '5+1';
    assert.throws(() => spreadsheetCells(write(workbook, { type: 'array', bookType: 'xlsx' }), sheet), /formulas/);
});

test('reject unknown contestants, repeated numbers, names and criteria that do not match', () => {
    for (const csv of ['Number,Skill\n9,2','Number,Skill\n1,3\n1,2', 'Number,Contestant,Skill\n1,Joy,5',
        'Number,Unknown\n1,5','Number,Skill,Skill\n1,5,6']) assert.throws(() => parse(csv));
});

test('local model recognizes held-out handwriting and leaves white boxes empty', () => {
    const file = readFileSync(new URL('../../resources/js/score-import/handwriting.bin', import.meta.url));
    const network = new Float32Array(file.buffer, file.byteOffset, file.byteLength / 4);
    let correct = 0;
    for (let digit = 0; digit < 10; digit++) {
        for (let i = 1; i <= 30; i++) {
            const vector = features(mnist[digit].get(mnist[digit].length - i), 28, 28);
            if (predict(network, vector).digit === digit) correct++;
        }
    }
    assert.ok(correct >= 270);
    assert.equal(features(new Uint8Array(784), 28, 28), null);
});

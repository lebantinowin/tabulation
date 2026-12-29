import { read, utils, write } from '@e965/xlsx';

const clean = value => String(value ?? '').trim().normalize('NFC').replace(/\s+/g, ' ').toLowerCase();
const title = column => 'C' + column.id + ' - ' + column.name + ' (max ' + column.max + ')';
// A contestant name must remain text even in spreadsheet programs that evaluate CSV formulas.
const literal = value => /^[\s]*[=+\-@]/.test(value) ? "'" + value : value;

export function template(sheet, format) {
    const rows = [
        ['Score sheet', sheet.code, 'Event', literal(sheet.eventName), 'Judge', literal(sheet.judgeName)],
        ['Number', 'Contestant', ...sheet.columns.map(title)],
        ...sheet.rows.map(row => [row.number, literal(row.name), ...sheet.columns.map(() => '')]),
    ];
    const tab = utils.aoa_to_sheet(rows);
    tab['!cols'] = [{ wch: 16 }, { wch: 34 }, ...sheet.columns.map(col => ({ wch: Math.max(22, title(col).length + 3) }))];
    if (format === 'csv') return new TextEncoder().encode('\uFEFF' + utils.sheet_to_csv(tab));
    const workbook = utils.book_new();
    utils.book_append_sheet(workbook, tab, 'Scores');
    return write(workbook, { type: 'array', bookType: 'xlsx' });
}

function parseTable(rows, sheet, cells) {
    if (clean(rows[0]?.[0]) === 'score sheet') {
        if (clean(rows[0][1]) !== clean(sheet.code)) throw new Error('The sheet code does not match this judge or round.');
        rows.shift();
    }
    const header = rows.shift()?.map(clean) || [];
    const number = header.findIndex(key => ['number', 'no.', 'no', '#', 'contestant number'].includes(key));
    const name = header.findIndex(key => ['contestant', 'name', 'contestant name'].includes(key));
    if (number < 0) throw new Error('Include a Number column. Download the blank template to check the format.');
    const mapped = new Map();
    header.forEach((label, index) => {
        if (index === number || index === name || !label) return;
        const matches = sheet.columns.filter(c => [clean(c.name), clean(title(c))].includes(label));
        if (matches.length !== 1 || [...mapped.values()].includes(matches[0])) {
            throw new Error('Unknown or duplicate criterion “' + label.slice(0, 80) + '”. Use the template headings.');
        }
        mapped.set(index, matches[0]);
    });
    if (!mapped.size) throw new Error('No criterion columns were found.');
    const seen = new Set();
    for (const values of rows) {
        if (values.every(value => !clean(value))) continue;
        const id = clean(values[number]).replace(/^#/, '');
        const matches = sheet.rows.filter(row => clean(row.number) === id);
        if (!id || matches.length !== 1 || seen.has(id)) throw new Error('Missing, unknown or repeated contestant number “' + id.slice(0, 40) + '”.');
        seen.add(id);
        const row = matches[0];
        if (name >= 0 && clean(values[name]) && ![clean(row.name), clean(literal(row.name))].includes(clean(values[name]))) {
            throw new Error('The name does not match contestant #' + id + '.');
        }
        values.forEach((value, index) => {
            if (index === number || index === name || !clean(value)) return;
            const column = mapped.get(index);
            if (!column) throw new Error('A score has no criterion heading. Check contestant #' + id + '.');
            cells.push({ row, column, value: String(value).trim() });
        });
    }
}

export function spreadsheetCells(bytes, sheet) {
    const workbook = read(bytes, { type: 'array', raw: true, codepage: 65001, sheetRows: 2505, cellFormula: true });
    const cells = [];
    if (workbook.SheetNames.length > 30) throw new Error('Split the workbook into fewer tabs.');
    for (const [i, name] of workbook.SheetNames.entries()) {
        if (workbook.Workbook?.Sheets?.[i]?.Hidden) continue;
        const tab = workbook.Sheets[name];
        if (!tab?.['!ref']) continue;
        const end = utils.decode_range(tab['!ref']).e;
        if (tab['!fullref'] || end.r > 2502 || end.c > 255 || (end.r + 1) * (end.c + 1) > 50000) {
            throw new Error('Use a smaller sheet with only the score columns.');
        }
        if (Object.values(tab).some(cell => cell?.f || cell?.t === 'e')) {
            throw new Error('Use score values only. Remove formulas and spreadsheet errors.');
        }
        const rows = utils.sheet_to_json(tab, { header: 1, blankrows: false, raw: true, defval: '' });
        if (rows.length) parseTable(rows, sheet, cells);
    }
    return cells;
}

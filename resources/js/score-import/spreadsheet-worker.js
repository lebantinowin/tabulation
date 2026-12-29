import { spreadsheetCells, template } from './spreadsheet';

self.onmessage = ({ data: { sheet, format, bytes } }) => {
    try {
        self.postMessage({ result: format ? template(sheet, format) : spreadsheetCells(bytes, sheet) });
    } catch (error) {
        self.postMessage({ error: error.message || 'Unable to read this spreadsheet.' });
    }
};

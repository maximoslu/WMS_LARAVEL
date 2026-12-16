import { decodeBarcode } from '../scan/scanner.js';

const aiFields = {
    '01': 'articleCode', '02': 'articleCode', '10': 'lot',
    '15': 'bestBeforeLabel', '17': 'expiryLabel', '21': 'serial',
    '30': 'quantity', '37': 'quantity',
};

function isoDate(value) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
    const date = new Date(value + 'T00:00:00Z');
    return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value;
}

function quantityFrom(value) {
    if (typeof value !== 'string' || !/^\d+$/.test(value.trim())) return null;
    const count = Number(value.trim());
    return Number.isSafeInteger(count) && count > 0 ? count : null;
}

export function receiptScan(raw) {
    const decoded = decodeBarcode(raw);
    if (decoded.status !== 'accepted') return { accepted: false, error: 'Etiqueta inválida. Escanea de nuevo o escribe el código.' };
    const { reading } = decoded;
    if (reading.kind !== 'gs1') {
        return { accepted: true, fields: { articleCode: reading.value }, raw: reading.raw };
    }

    const fields = {};
    for (const { ai, value } of reading.elements) {
        const field = aiFields[ai];
        if (!field) continue;
        const observed = field === 'quantity' ? quantityFrom(value) : value;
        if (observed === null || (fields[field] !== undefined && fields[field] !== observed)) {
            return { accepted: false, error: 'La etiqueta tiene datos contradictorios o una cantidad inválida.' };
        }
        fields[field] = observed;
    }
    if (Object.keys(fields).length === 0) {
        return { accepted: false, error: 'La etiqueta no aporta datos para la recepción.' };
    }
    return { accepted: true, fields, raw: reading.raw };
}

export function validateReceiptDraft(draft, line) {
    const requirements = line.requirements ?? {};
    const errors = {};
    const data = {
        articleCode: draft.articleCode.trim(),
        quantity: quantityFrom(draft.quantity),
        lot: draft.lot.trim(),
        expiry: draft.expiry,
        bestBefore: draft.bestBefore,
        serials: draft.serials.split(/\r?\n/).map(serial => serial.trim()).filter(Boolean),
    };

    if (!line.articleCodes.includes(data.articleCode)) errors.articleCode = 'Lee un código de esta línea.';
    if (data.quantity === null) errors.quantity = 'Introduce una cantidad entera mayor que cero.';
    else if (Number.isSafeInteger(line.pendingUnits) && data.quantity > line.pendingUnits && !line.excessApproved) {
        errors.quantity = 'El exceso requiere autorización de Administración antes de admitirlo.';
    }
    if (requirements.lot && !data.lot) errors.lot = 'Introduce el lote que figura en la mercancía.';

    for (const [field, label] of [['expiry', 'caducidad'], ['bestBefore', 'consumo preferente']]) {
        if ((data[field] || requirements[field]) && !isoDate(data[field])) {
            errors[field] = 'Introduce una fecha de ' + label + ' válida.';
        }
    }

    if (data.serials.length && requirements.serial === 'off') {
        errors.serials = 'Este artículo se recibe sin números de serie.';
    } else if (data.serials.length !== new Set(data.serials).size) {
        errors.serials = 'Hay números de serie repetidos.';
    } else if ((requirements.serial === 'required' || data.serials.length) && data.serials.length !== data.quantity) {
        errors.serials = 'Introduce un número de serie distinto por cada unidad recibida.';
    }

    return { data, errors, valid: Object.keys(errors).length === 0 };
}

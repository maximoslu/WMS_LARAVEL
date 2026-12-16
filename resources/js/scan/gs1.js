export const groupSeparator = '\u001d';

const fixed = (length, checksum = false) => ({ length, predefined: true, numeric: true, checksum });
const variable = (length, numeric = false) => ({ length, numeric });

const identifiers = {
    '00': fixed(18, true), // SSCC
    '01': fixed(14, true), // GTIN
    '02': fixed(14, true), // GTIN del contenido
    '10': variable(20), // lote
    '11': fixed(6), // fabricación
    '12': fixed(6), // vencimiento de pago
    '13': fixed(6), // envasado
    '15': fixed(6), // consumo preferente
    '16': fixed(6), // fecha límite de venta
    '17': fixed(6), // caducidad
    '20': fixed(2), // variante interna
    '21': variable(20), // serie
    '22': variable(20), // variante para consumidor
    '30': variable(8, true), // cantidad variable
    '37': variable(8, true), // cantidad contenida
    '240': variable(30), // identificación adicional
    '241': variable(30), // referencia del cliente
    '250': variable(30), // serie secundaria
    '251': variable(30), // referencia de origen
    '400': variable(30), // pedido
    '410': fixed(13, true), // GLN destino
    '411': fixed(13, true), // GLN facturación
    '412': fixed(13, true), // GLN proveedor
    '413': fixed(13, true), // GLN destino final
    '414': fixed(13, true), // GLN ubicación física
    '415': fixed(13, true), // GLN facturador
    '416': fixed(13, true), // GLN origen
    '417': fixed(13, true), // GLN de la parte
    '420': variable(20), // código postal
    '422': { length: 3, numeric: true, exact: true }, // país de origen, requiere separador si le sigue otro AI
};

for (let precision = 0; precision <= 5; precision++) {
    identifiers[`310${precision}`] = fixed(6); // peso neto en kg
    identifiers[`330${precision}`] = fixed(6); // peso logístico en kg
}

export class Gs1Error extends Error {
    constructor(code, ai = null) {
        super(code);
        this.code = code;
        this.ai = ai;
    }
}

function hasValidCheckDigit(value) {
    let sum = 0;
    for (let offset = 1; offset <= value.length; offset++) {
        sum += Number(value.at(-offset)) * (offset % 2 === 0 ? 3 : 1);
    }
    return sum % 10 === 0;
}

function readValue(ai, value, rule) {
    const alphabet = rule.numeric ? /^[0-9]+$/ : /^[!"%&'()*+,./0-9:;<=>?A-Z_a-z-]+$/;
    const validLength = rule.predefined || rule.exact
        ? value.length === rule.length
        : value.length <= rule.length;

    if (!validLength || !alphabet.test(value)) {
        throw new Gs1Error('gs1-invalid-value', ai);
    }
    if (rule.checksum && !hasValidCheckDigit(value)) {
        throw new Gs1Error('gs1-invalid-check-digit', ai);
    }
    return { ai, value };
}

function readBracketed(text) {
    const markers = [...text.matchAll(/\((\d{2,4})\)/g)];
    return markers.map((marker, index) => {
        const ai = marker[1];
        const rule = identifiers[ai];
        if (!rule) {
            throw new Gs1Error('gs1-unsupported-ai', ai);
        }
        const start = marker.index + marker[0].length;
        const end = markers[index + 1]?.index ?? text.length;
        return readValue(ai, text.slice(start, end), rule);
    });
}

function readElementString(text) {
    const elements = [];
    let offset = 0;

    while (offset < text.length) {
        const ai = [4, 3, 2]
            .map(length => text.slice(offset, offset + length))
            .find(candidate => identifiers[candidate]);
        if (!ai) {
            throw new Gs1Error('gs1-unsupported-ai');
        }

        const rule = identifiers[ai];
        const start = offset + ai.length;
        const separatorAt = text.indexOf(groupSeparator, start);
        const end = rule.predefined ? start + rule.length : (separatorAt === -1 ? text.length : separatorAt);
        elements.push(readValue(ai, text.slice(start, end), rule));

        offset = end;
        if (text[offset] === groupSeparator) {
            offset++;
            if (offset === text.length || text[offset] === groupSeparator) {
                throw new Gs1Error('gs1-invalid-separator');
            }
        }
    }

    return elements;
}

export function decodeGs1(value) {
    let text = value.replace(/<(?:GS|FNC1)>/gi, groupSeparator);
    if (text.startsWith(groupSeparator)) {
        text = text.slice(1);
    }
    if (!text) {
        throw new Gs1Error('gs1-empty');
    }
    return /^\(\d{2,4}\)/.test(text) ? readBracketed(text) : readElementString(text);
}

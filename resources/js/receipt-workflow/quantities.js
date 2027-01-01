export function wholeNumber(value) {
    const number = Number(value);
    return Number.isSafeInteger(number) && number > 0 ? number : 0;
}

export function proposeReceiptBreakdown(total, unitsPerPallet) {
    if (!unitsPerPallet || !total) return { full: 0, peaks: [] };
    const remainder = total % unitsPerPallet;
    return { full: Math.floor(total / unitsPerPallet), peaks: remainder ? [remainder] : [] };
}

export function sumReceiptBreakdown(full, unitsPerPallet, peaks) {
    return full * unitsPerPallet + peaks.reduce((total, units) => total + units, 0);
}

export function receiptQuantityChanges({ total, full, unitsPerPallet, peaks }, mode, reason, manualBreakdown = false) {
    const needsBreakdown = total && unitsPerPallet && !full && !peaks.length;
    if (mode === 'total' && !manualBreakdown
        && (['quantity', 'units', 'catalog'].includes(reason) || (reason === undefined && needsBreakdown))) {
        return proposeReceiptBreakdown(total, unitsPerPallet);
    }

    if (mode === 'breakdown') {
        if (!manualBreakdown && needsBreakdown && ['mode', 'units', 'catalog'].includes(reason)) {
            return proposeReceiptBreakdown(total, unitsPerPallet);
        }
        if (['units', 'breakdown', 'catalog'].includes(reason) && (unitsPerPallet || (!full && (peaks.length || reason === 'breakdown')))) {
            return { total: sumReceiptBreakdown(full, unitsPerPallet, peaks) };
        }
    }

    return {};
}

export function receiptCountCompatible({ total, full, unitsPerPallet, peaks }, count) {
    return count > 0 && total > 0 && unitsPerPallet > 0 && total === sumReceiptBreakdown(full, unitsPerPallet, peaks)
        && (peaks.length ? count > full : count === full);
}

export function attestReceiptCount(line, count, confirmed) {
    return confirmed && receiptCountCompatible(line, count) ? { accredited: count, observed: 0 } : { accredited: 0, observed: count };
}

export function partitionReceiptLine(source, { fullOrUnits, peakIndexes, serials }) {
    const { total, full, unitsPerPallet, peaks, accredited, serials: originalSerials } = source;
    const indexes = new Set(peakIndexes);
    const hasBreakdown = unitsPerPallet > 0 || peaks.length > 0;
    const available = unitsPerPallet ? full : (hasBreakdown ? 0 : total);
    if (!Number.isSafeInteger(fullOrUnits) || fullOrUnits < 0 || fullOrUnits > available
        || indexes.size !== peakIndexes.length || peakIndexes.some(index => !Number.isInteger(index) || index < 0 || index >= peaks.length)) {
        throw new Error('Selecciona cantidades y picos de esta línea.');
    }
    if (hasBreakdown && total !== sumReceiptBreakdown(full, unitsPerPallet, peaks)) {
        throw new Error('Concilia primero el total con los palés y picos de la línea.');
    }

    const movedPeaks = peaks.filter((_, index) => indexes.has(index));
    const movedUnits = hasBreakdown ? sumReceiptBreakdown(fullOrUnits, unitsPerPallet, movedPeaks) : fullOrUnits;
    if (movedUnits <= 0 || movedUnits >= total) throw new Error('Elige una parte de la cantidad. Para mover todo, cambia el destino.');

    const key = value => value.toLocaleUpperCase('es');
    const originals = new Map(originalSerials.map(serial => [key(serial), serial]));
    const movedKeys = new Set(serials.map(key));
    if (originalSerials.length && (serials.length !== movedUnits || originals.size !== total || movedKeys.size !== movedUnits
        || [...movedKeys].some(serial => !originals.has(serial)))) {
        throw new Error('Indica exactamente las series de las unidades que se trasladan.');
    }

    const movedFull = unitsPerPallet ? fullOrUnits : 0;
    const countCanSplit = accredited > 0 && accredited === full && peaks.length === 0;
    return {
        remaining: { total: total - movedUnits, full: full - movedFull, peaks: peaks.filter((_, index) => !indexes.has(index)),
            accredited: countCanSplit ? accredited - movedFull : 0, serials: originalSerials.filter(serial => !movedKeys.has(key(serial))) },
        moved: { total: movedUnits, full: movedFull, peaks: movedPeaks, accredited: countCanSplit ? movedFull : 0,
            serials: originalSerials.filter(serial => movedKeys.has(key(serial))) },
    };
}

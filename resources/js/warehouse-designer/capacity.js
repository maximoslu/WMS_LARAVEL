import { metric } from './layout.js';

export function palletColor(capacity) {
    if (!capacity || capacity.max == null) return '#738997';
    if ((capacity.occupied ?? capacity.identified) >= capacity.max) return '#f47c83';
    if (!capacity.occupied) return '#738997';
    if (capacity.percent >= 90) return '#f6ab62';
    if (capacity.percent >= 75) return '#ecd365';
    return '#50cdb9';
}

export function palletFacts(capacity, configured, linked) {
    if (!linked) {
        return {
            occupied: 'Pendiente de publicar',
            committed: '—',
            available: '—',
            state: configured == null ? 'Capacidad sin definir' : metric(configured) + ' palés al publicar',
        };
    }

    const occupied = capacity?.occupied;
    const maximum = capacity?.max ?? null;
    const identified = capacity?.identified ?? 0;
    const reported = occupied == null
        ? (identified > 0 ? metric(identified) + ' identificados · total sin acreditar' : 'Pendiente de acreditar')
        : metric(occupied) + ' palés' + (capacity.percent == null ? '' : ' · ' + metric(capacity.percent) + ' %');
    let state = maximum == null ? 'Capacidad sin definir' : 'Capacidad vigente · ' + metric(maximum) + ' palés';
    if (maximum != null) {
        const minimum = occupied ?? identified;
        if (minimum > maximum) state += ' · Sobreocupada';
        else if (minimum === maximum) state += occupied == null ? ' · Al menos completa' : ' · Completa';
        else if (occupied === 0) state += ' · Vacía';
        else if (occupied != null && capacity.percent >= 90) state += ' · Próxima al límite';
        if (capacity.available === 0 && minimum < maximum) state += ' · Sin plazas disponibles';
    }
    if (maximum !== configured) state += ' · Cambio por confirmar';

    return {
        occupied: reported,
        committed: capacity?.committed == null ? 'Sin dato acreditado' : metric(capacity.committed),
        available: capacity?.available == null ? 'Por determinar' : metric(capacity.available) + ' plazas',
        state,
    };
}

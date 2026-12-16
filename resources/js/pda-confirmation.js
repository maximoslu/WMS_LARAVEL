export async function readPdaResponse(response) {
    if (!response.headers.get('content-type')?.includes('application/json')) {
        // An intermediate server can replace the response after the action commits.
        throw new Error('El terminal recibió una respuesta inesperada.');
    }
    const data = await response.json();
    if (!response.ok) {
        const error = new Error(Object.values(data?.errors ?? {}).flat()[0] ?? data?.message ?? 'El terminal no pudo completar la petición.');
        error.status = response.status;
        error.fields = data?.errors;
        throw error;
    }
    return data;
}

export function mayHaveCommitted(error) {
    return !error.status || error.status === 408 || error.status >= 500;
}

export function matchesStepReceipt(receipt, {task, body}) {
    const status = body.action === 'confirm_step' ? 'confirmed' : 'in_progress';
    const operation = receipt?.confirmation?.operation_key ?? (body.action === 'review_receipt' ? null : body.operation_key);
    return receipt?.task_id === task
        && receipt.step_id === body.step_id
        && receipt.version === body.version + 1
        && receipt.step_status === status
        && operation === body.operation_key;
}

export function confirmationInput(code, decode) {
    if (!code || !decode) return {code: code || null};
    const result = decode(code);
    if (result.status !== 'accepted') throw new Error('Código no válido. Revisa la etiqueta o escribe el código del paso.');
    const {reading} = result;
    if (reading.kind === 'logistic-unit') return {observations: {logistic_unit: reading.value}};
    if (reading.kind !== 'gs1') return {code: reading.value};

    const fields = {'00': 'logistic_unit', '01': 'article', '02': 'article', '10': 'lot', '30': 'quantity_units', '37': 'quantity_units', '414': 'location'};
    const observations = {};
    for (const {ai, value} of reading.elements) {
        const field = fields[ai];
        if (!field) continue;
        const observed = field === 'quantity_units' ? Number(value) : value;
        if (field === 'quantity_units' && (!Number.isSafeInteger(observed) || observed < 1 || observed > 4294967294)) {
            throw new Error('La etiqueta indica una cantidad fuera del rango admitido.');
        }
        const previous = observations[field];
        if (previous !== undefined && previous !== observed) throw new Error('La etiqueta indica dos valores distintos para el mismo dato.');
        observations[field] = observed;
    }
    if (Object.keys(observations).length === 0) throw new Error('La etiqueta carece de datos que permitan identificar el paso.');
    return {observations};
}

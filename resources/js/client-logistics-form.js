const form = document.querySelector('[data-client-logistics-form]');

if (form) {
    const field = (name) => form.querySelector(`[name="${name}"]`);
    const summary = (name) => form.querySelector(`[data-client-summary="${name}"]`);
    const mode = field('merchandise_management_mode');
    const rotation = field('stock_rotation_policy');
    const rule = field('logistics_preparation[rule]');
    const tolerance = field('logistics_preparation[max_difference_units]');
    const warnings = form.querySelectorAll('[data-client-preparation-warning]');
    const ruleDescription = rule.getAttribute('aria-describedby');
    const fractioning = form.querySelector('input[type="checkbox"][name="logistics_preparation[allow_fractioning]"]');

    let fractioningPreference = fractioning.checked;
    fractioning.addEventListener('change', () => {
        fractioningPreference = fractioning.checked;
    });

    const updateFields = () => {
        const usesWholePallets = ['whole_pallets', 'round_up', 'round_down'].includes(rule.value);
        const allowsFractioning = rule.value !== 'legacy' && !usesWholePallets;
        tolerance.required = ['round_up', 'round_down', 'manual'].includes(rule.value);
        fractioning.disabled = !allowsFractioning;
        fractioning.checked = allowsFractioning && fractioningPreference;
        const incompatible = usesWholePallets && mode.value === 'units';
        for (const warning of warnings) {
            warning.hidden = !incompatible;
        }
        rule.setAttribute('aria-describedby', incompatible ? `${ruleDescription} client-preparation-warning` : ruleDescription);

        let detail = '';
        if (usesWholePallets) {
            detail = 'Requiere palés completos y equivalencia configurada por artículo.';
        } else if (allowsFractioning) {
            detail = fractioning.checked ? 'Admite fraccionamiento.' : 'Fraccionamiento desactivado.';
        }
        if (tolerance.required) {
            detail += tolerance.value !== '' && tolerance.validity.valid
                ? ` Diferencia máxima: ${tolerance.value} ud.`
                : ' Indica la diferencia máxima en unidades.';
        }

        summary('mode').textContent = mode.selectedOptions[0].textContent;
        summary('rotation').textContent = rotation.selectedOptions[0].textContent;
        summary('rule').textContent = rule.selectedOptions[0].textContent;
        summary('preparation-detail').textContent = detail;
    };

    for (const control of [mode, rotation, rule, fractioning]) {
        control.addEventListener('change', updateFields);
    }
    tolerance.addEventListener('input', updateFields);

    for (const output of form.querySelectorAll('[data-client-option]')) {
        const checkbox = form.querySelector(`input[type="checkbox"][name="${output.dataset.clientOption}"]`);
        checkbox.addEventListener('change', () => {
            output.textContent = checkbox.checked ? output.dataset.enabled : output.dataset.disabled;
        });
    }

    updateFields();
}

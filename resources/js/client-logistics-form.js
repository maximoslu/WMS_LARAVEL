const preparation = document.querySelector('[data-client-preparation]');

if (preparation) {
    const rule = preparation.querySelector('[name="logistics_preparation[rule]"]');
    const tolerance = preparation.querySelector('[name="logistics_preparation[max_difference_units]"]');
    const fractioning = preparation.querySelector('input[type="checkbox"][name="logistics_preparation[allow_fractioning]"]');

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
    };

    rule.addEventListener('change', updateFields);
    updateFields();
}

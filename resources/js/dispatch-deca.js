document.querySelectorAll('[data-transport-mode-fields]').forEach((panel) => {
    const form = panel.closest('form');
    const mode = panel.querySelector('[data-transport-mode]');
    const vehicle = form.querySelector('[name="vehicle_type"]');
    const update = () => {
        const monge = mode.value === 'monge';
        const plate = panel.querySelector('[data-transport-plate]');
        const option = Array.from(panel.querySelectorAll('datalist option')).find((candidate) => candidate.value === plate.value.trim().toUpperCase());
        const fleetType = monge ? option?.dataset.type : null;
        if (fleetType && vehicle && !vehicle.disabled) vehicle.value = fleetType;
        const articulated = form.querySelector('[data-deca-articulated]');
        if (fleetType && articulated) articulated.checked = fleetType === 'trailer';
        panel.querySelector('[data-transport-external]').hidden = monge;
        panel.querySelector('[data-transport-monge]').hidden = !monge;
        panel.querySelector('[data-transport-trailer]').hidden = !(vehicle && !vehicle.disabled ? vehicle.value === 'trailer' : articulated?.checked);
        panel.querySelector('[data-transport-plate]').setAttribute('list', monge ? 'monge-vehicles' : '');
    };
    form.addEventListener('change', update);
    update();
});

document.querySelectorAll('[data-manifest-service]').forEach((service) => {
    const form = service.closest('form');
    const plate = form.querySelector('[name="vehicle_plate"]');
    const type = form.querySelector('[name="vehicle_type"]');
    const fleet = Array.from(form.querySelectorAll('#manifest-monge-vehicles option'));
    const sync = () => {
        const monge = service.selectedOptions[0]?.dataset.mode === 'monge';
        if (monge) {
            plate.setAttribute('list', 'manifest-monge-vehicles');
            const vehicle = fleet.find((option) => option.value === plate.value.trim().toUpperCase());
            if (vehicle) type.value = vehicle.dataset.type;
        } else {
            plate.removeAttribute('list');
        }
    };
    service.addEventListener('change', sync);
    plate.addEventListener('change', sync);
    sync();
});

document.querySelectorAll('[data-deca-transport]').forEach((panel) => {
    const update = () => {
        const carrier = panel.querySelector('[data-deca-carrier]');
        if (carrier) panel.querySelector('[data-deca-external]').hidden = carrier.value !== 'external';
        const trailer = panel.querySelector('[data-deca-trailer]');
        if (trailer) trailer.hidden = !panel.querySelector('[data-deca-articulated]').checked;
        panel.querySelector('[data-deca-authorization]').hidden = !panel.querySelector('[data-deca-special]').checked;
    };
    panel.closest('form').addEventListener('change', update);
    update();
});

document.querySelectorAll('[data-goods-receipt-form]').forEach((form) => {
    const client = form.querySelector('[data-receipt-client]');
    const field = form.querySelector('[data-receipt-vehicle-type]');
    if (!client || !field) return;
    const update = () => {
        const ti = client.selectedOptions[0]?.dataset.requiresVehicleType === '1';
        field.hidden = !ti;
        field.querySelector('select').disabled = !ti;

    };
    client.addEventListener('change', update);
    update();
});

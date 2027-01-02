export function dispatchBlockingRows(dispatches) {
    return dispatches.map((dispatch) => {
        const row = document.createElement('li');
        const link = document.createElement('a');
        link.href = dispatch.url;
        link.textContent = dispatch.number + ' · ' + dispatch.status;
        const locations = dispatch.locations.map(({ code, id }) => code + ' (#' + id + ')');
        row.append(link, ' · ' + dispatch.reason + '. Ubicaciones: ' + locations.join(', ') + '. ' + dispatch.action);
        return row;
    });
}

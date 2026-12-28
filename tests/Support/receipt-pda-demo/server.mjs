import { readFile } from 'node:fs/promises';
import { createServer } from 'node:http';

const port = Number(process.argv[2] ?? 18552);
if (!Number.isInteger(port) || port < 1024 || port > 65535) throw new Error('Puerto local inválido.');

const assets = new Map([
    ['/', ['./index.html', 'text/html']],
    ['/demo.css', ['./demo.css', 'text/css']],
    ['/demo.js', ['./demo.js', 'text/javascript']],
]);

for (const path of [
    'resources/css/pda-terminal.css', 'resources/css/operational-colors.css', 'resources/js/pda-confirmation.js',
    'resources/js/scan/gs1.js', 'resources/js/scan/scanner.js', 'resources/js/scan/pda-adapter.js',
    'resources/js/receipt-pda/draft.js', 'resources/js/receipt-pda/flow.js', 'resources/js/receipt-pda/step.js',
]) {
    assets.set('/' + path, ['../../../' + path, path.endsWith('.css') ? 'text/css' : 'text/javascript']);
}

createServer(async (request, response) => {
    const asset = assets.get(request.url);
    if (!asset || !['GET', 'HEAD'].includes(request.method)) {
        response.writeHead(404).end();
        return;
    }
    const [file, type] = asset;
    try {
        const body = await readFile(new URL(file, import.meta.url));
        response.writeHead(200, {
            'Content-Type': type + '; charset=utf-8',
            'Content-Security-Policy': "default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'none'; form-action 'none'; frame-ancestors 'none'",
            'Cache-Control': 'no-store',
            'X-Content-Type-Options': 'nosniff',
        });
        response.end(request.method === 'HEAD' ? undefined : body);
    } catch {
        response.writeHead(500).end();
    }
}).listen(port, '127.0.0.1', () => console.log('Recepción PDA ficticia en http://127.0.0.1:' + port + '/'));

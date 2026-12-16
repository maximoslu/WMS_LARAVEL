import { readFile } from 'node:fs/promises';
import { createServer } from 'node:http';

const port = Number(process.argv[2] ?? 18444);
if (!Number.isInteger(port) || port < 1024 || port > 65535) {
    throw new Error('Indica un puerto local entre 1024 y 65535.');
}

const routes = new Map([
    ['/', ['./index.html', 'text/html']],
    ['/demo.css', ['./demo.css', 'text/css']],
    ['/demo.js', ['./demo.js', 'text/javascript']],
    ['/scan/camera.js', ['../../../resources/js/scan/camera.js', 'text/javascript']],
    ['/scan/gs1.js', ['../../../resources/js/scan/gs1.js', 'text/javascript']],
    ['/scan/scanner.js', ['../../../resources/js/scan/scanner.js', 'text/javascript']],
]);

createServer(async (request, response) => {
    const route = routes.get(request.url);
    if (!route || (request.method !== 'GET' && request.method !== 'HEAD')) {
        response.writeHead(404).end();
        return;
    }

    const [file, contentType] = route;
    try {
        const body = await readFile(new URL(file, import.meta.url));
        response.writeHead(200, {
            'Content-Type': `${contentType}; charset=utf-8`,
            'Content-Security-Policy': "default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'none'; media-src blob:; form-action 'none'; frame-ancestors 'none'",
            'Permissions-Policy': 'camera=(self), microphone=()',
            'Cache-Control': 'no-store',
            'X-Content-Type-Options': 'nosniff',
        });
        response.end(request.method === 'HEAD' ? undefined : body);
    } catch {
        response.writeHead(500).end();
    }
}).listen(port, '127.0.0.1', () => {
    console.log(`Demostración U04.4: http://127.0.0.1:${port}/`);
});

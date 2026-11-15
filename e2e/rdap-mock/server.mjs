// The fake registry for the end-to-end run: answers the same way every time,
// failure cases included, so the suite never reaches a real registry.
import { readFileSync, readdirSync } from 'node:fs';
import { createServer } from 'node:http';

const HOST = '127.0.0.1';
const PORT = 8099;
const RDAP_JSON = 'application/rdap+json';

const directory = new URL('./', import.meta.url);
const bootstrap = readFileSync(new URL('dns.json', directory));

// A requested name is only ever a key into this map, never part of a path.
const domains = new Map(
    readdirSync(new URL('domain/', directory))
        .filter((file) => file.endsWith('.json'))
        .map((file) => [
            file.slice(0, -'.json'.length),
            readFileSync(new URL(`domain/${file}`, directory)),
        ]),
);

const failures = new Map([
    [
        'ratelimited-e2e-test.com',
        { status: 429, headers: { 'Retry-After': '60' } },
    ],
    ['error-e2e-test.net', { status: 500, headers: {} }],
    [
        'redirect-e2e-test.com',
        { status: 302, headers: { Location: 'http://169.254.169.254/' } },
    ],
]);

function domainNameFrom(rawPath) {
    const match = /^\/domain\/([^/]{1,253})$/.exec(rawPath);
    if (match === null) {
        return null;
    }
    try {
        return decodeURIComponent(match[1]);
    } catch {
        return null;
    }
}

function answer(rawPath) {
    if (rawPath === '/dns.json') {
        return {
            status: 200,
            headers: { 'Content-Type': 'application/json' },
            body: bootstrap,
        };
    }
    const name = domainNameFrom(rawPath);
    if (name === null) {
        return { status: 404, headers: {}, body: '' };
    }
    if (failures.has(name)) {
        return { ...failures.get(name), body: '' };
    }
    if (domains.has(name)) {
        return {
            status: 200,
            headers: { 'Content-Type': RDAP_JSON },
            body: domains.get(name),
        };
    }
    // As a real registry does (validation.md V6): 404, RDAP content type, empty body.
    return { status: 404, headers: { 'Content-Type': RDAP_JSON }, body: '' };
}

const server = createServer((request, response) => {
    // The raw path, not a parsed URL: parsing would resolve "../" segments.
    const rawPath = (request.url ?? '').split('?')[0];
    const { status, headers, body } = answer(rawPath);
    response.writeHead(status, headers);
    response.end(body);
});

server.listen(PORT, HOST, () => {
    console.log(`Fake registry listening on http://${HOST}:${PORT}/`);
});

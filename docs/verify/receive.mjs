// A receiver for Hooks. HOOKS_KEY is the key you saw once when you added the address.
import { createHmac, timingSafeEqual } from 'node:crypto';
import { createServer } from 'node:http';

const key = process.env.HOOKS_KEY;
if (!key) throw new Error('HOOKS_KEY is missing');

function fits(time, body, header) {
    if (!/^\d+$/.test(time) || Math.abs(Date.now() / 1000 - Number(time)) > 300) return false;
    const ours = Buffer.from('sha256=' + createHmac('sha256', key).update(`${time}.`).update(body).digest('hex'));
    return header.split(',').map((one) => Buffer.from(one.trim())).some((theirs) => theirs.length === ours.length && timingSafeEqual(theirs, ours));
}

createServer(async (request, response) => {
    // The bytes as they came, not a parsed copy of them.
    const parts = [];
    try {
        for await (const part of request) parts.push(part);
    } catch {
        return; // The other side hung up in the middle. Without this line that would end the whole program.
    }
    const body = Buffer.concat(parts);
    if (!fits(request.headers['x-hooks-time'] ?? '', body, request.headers['x-hooks-signature'] ?? '')) return response.writeHead(401).end();
    const message = JSON.parse(body);
    // Remember message.id for a day and stop here when you know it already: a message can come twice.
    console.log(message.id, message.kind);
    response.writeHead(204).end();
}).listen(8080);

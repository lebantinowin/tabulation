import { spawn, spawnSync } from 'node:child_process';
import { mkdirSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import net from 'node:net';

export default async function setup() {
if (process.env.E2E_EXTERNAL_SERVER) return;
const root = fileURLToPath(new URL('../', import.meta.url));
const php = process.env.PHP_BINARY || 'php';
const port = Number(process.env.E2E_PORT || 8010);
if (!Number.isInteger(port) || port < 1024 || port > 65535) throw new Error('Invalid E2E_PORT');
const occupied = await new Promise(resolve => {
    const socket = net.connect({ host: '127.0.0.1', port });
    socket.once('connect', () => { socket.destroy(); resolve(true); });
    socket.once('error', () => resolve(false));
    socket.setTimeout(1000, () => { socket.destroy(); resolve(false); });
});
if (occupied) throw new Error(`Port ${port} is already in use; choose another E2E_PORT.`);
const folder = path.join(root, 'storage/framework/testing');
mkdirSync(folder, { recursive: true });
const database = path.join(folder, `browser-tests-${port}.sqlite`);
// Only this dedicated fixture database is reset. The application's configured database is never used.
writeFileSync(database, '');
// Upload tests must never write contestant photos into the application's public storage.
const storage = path.join(folder, 'browser-storage-' + port);
for (const dir of ['app/public', 'framework/views', 'framework/sessions', 'framework/cache/data', 'logs']) {
    mkdirSync(path.join(storage, dir), { recursive: true });
}
const env = {
    ...process.env, APP_ENV: 'e2e', APP_URL: `http://127.0.0.1:${port}`, APP_DEBUG: 'true',
    APP_KEY: `base64:${Buffer.alloc(32, 't').toString('base64')}`,
    LARAVEL_STORAGE_PATH: storage,
    DB_URL: '', DB_CONNECTION: 'sqlite', DB_DATABASE: database,
    SESSION_DRIVER: 'file', CACHE_STORE: 'array', QUEUE_CONNECTION: 'sync',
};
for (const args of [['artisan', 'migrate', '--force', '--no-ansi'], ['artisan', 'db:seed', '--class=BrowserTestSeeder', '--force', '--no-ansi']]) {
    const result = spawnSync(php, args, { cwd: root, env, stdio: 'inherit', windowsHide: true });
    if (result.error) throw result.error;
    if (result.status !== 0) process.exit(result.status || 1);
}
const router = path.join(root, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php');
const server = spawn(php, ['-S', `127.0.0.1:${port}`, router], { cwd: path.join(root, 'public'), env, stdio: ['ignore', 'ignore', 'pipe'], windowsHide: true });
let diagnostics = '';
server.stderr.on('data', chunk => { diagnostics = (diagnostics + chunk).slice(-4000); });
let launchError;
server.on('error', error => { launchError = error; });
const stop = async () => {
    if (server.exitCode !== null) return;
    const exited = new Promise(resolve => server.once('exit', resolve));
    server.kill();
    await Promise.race([exited, new Promise((_, reject) => { const timer = setTimeout(() => reject(new Error('Browser test server did not stop')), 5000); timer.unref(); })]);
};
for (let attempt = 0; attempt < 100; attempt++) {
    if (launchError) throw launchError;
    if (server.exitCode !== null) throw new Error(`Browser test server exited: ${diagnostics}`);
    try {
        const response = await fetch(`http://127.0.0.1:${port}`, { signal: AbortSignal.timeout(1000) });
        if (response.ok) return stop;
    } catch { /* Wait for PHP to accept the first connection. */ }
    await new Promise(resolve => setTimeout(resolve, 100));
}
await stop();
throw new Error(`Browser test server did not become ready: ${diagnostics}`);
}

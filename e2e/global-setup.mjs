import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { startMockAiServer, stopMockAiServer } from './mock-ai-server.mjs';

export default async function globalSetup() {
    const __dirname = path.dirname(fileURLToPath(import.meta.url));
    const root = path.resolve(__dirname, '..');
    const dbPath = path.join(__dirname, 'e2e.sqlite');

    const mockAiServer = await startMockAiServer();

    try {
        if (fs.existsSync(dbPath)) {
            fs.rmSync(dbPath);
        }
        fs.writeFileSync(dbPath, '');

        execFileSync('php', [path.join(__dirname, 'prepare-db.php')], {
            cwd: root,
            env: {
                ...process.env,
                DB_DATABASE: dbPath.replace(/\\/g, '/'),
                CACHE_STORE: 'array',
                SESSION_DRIVER: 'array',
            },
            stdio: 'inherit',
        });
    } catch (error) {
        await stopMockAiServer(mockAiServer);
        throw error;
    }

    return async () => {
        await stopMockAiServer(mockAiServer);
    };
}

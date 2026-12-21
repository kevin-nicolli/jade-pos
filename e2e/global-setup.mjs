import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

export default async function globalSetup() {
    const __dirname = path.dirname(fileURLToPath(import.meta.url));
    const root = path.resolve(__dirname, '..');
    const dbPath = path.join(__dirname, 'e2e.sqlite');

    if (fs.existsSync(dbPath)) {
        fs.rmSync(dbPath);
    }
    fs.writeFileSync(dbPath, '');

    execFileSync('php', [path.join(__dirname, 'prepare-db.php')], {
        cwd: root,
        env: { ...process.env, DB_DATABASE: dbPath.replace(/\\/g, '/') },
        stdio: 'inherit',
    });
}

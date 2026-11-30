import { execSync } from 'node:child_process';
import { writeFileSync } from 'node:fs';

// Clean database + deterministic demo data + production asset build before every run.
export default function globalSetup() {
    if (!process.env.E2E_SKIP_BUILD) execSync('npm run build', { stdio: 'inherit' });
    execSync('php artisan migrate:fresh --seed --force', { stdio: 'inherit' });
    writeFileSync('storage/logs/laravel.log', '');
}

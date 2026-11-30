import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync, rmSync } from 'node:fs';

/** Recrée la base E2E et charge les données de démonstration. */
export default function globalSetup(): void {
    if (!existsSync('.env.e2e')) throw new Error('Fichier .env.e2e manquant (voir docs/INSTALLATION.md).');
    // Garde-fou : migrate:fresh détruit la base visée. Seule une base « _e2e » est acceptée.
    const base = /^DB_DATABASE=(.+)$/m.exec(readFileSync('.env.e2e', 'utf8'))?.[1]?.trim() ?? '';
    if (!base.endsWith('_e2e')) throw new Error(`Base E2E refusée : « ${base} ».`);
    if (existsSync('bootstrap/cache/config.php')) rmSync('bootstrap/cache/config.php');

    const php = process.env.PHP_BIN ?? 'C:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe';
    const artisan = (...args: string[]) => execFileSync(php, ['artisan', ...args, '--env=e2e', '--force'], { stdio: 'inherit', env: { ...process.env, APP_ENV: 'e2e' } });
    artisan('migrate:fresh');
    artisan('db:seed', '--class=DemoSeeder');
    // Les compteurs de tentatives de connexion repartent de zéro.
    execFileSync(php, ['artisan', 'cache:clear', '--env=e2e'], { stdio: 'inherit' });
}

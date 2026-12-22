import { execFileSync } from 'node:child_process';
import { rmSync } from 'node:fs';

import { e2eDatabaseUrl } from '../../playwright.config';

export const e2eUser = {
    email: 'e2e@example.test',
    password: 'e2e-password-123',
};

// Builds the schema from the migrations (the way production does) and creates the one user the
// browser tests sign in with. The user's workspace is created through the UI by the tests, so
// the onboarding flow is exercised too.
export default function globalSetup(): void {
    const env = { ...process.env, APP_ENV: 'dev', APP_DEBUG: '0', DATABASE_URL: e2eDatabaseUrl };
    const console_ = (...args: string[]) => execFileSync('php', ['bin/console', ...args, '--no-interaction'], { env, stdio: 'inherit' });

    rmSync('var/e2e.db', { force: true });

    console_('doctrine:migrations:migrate');
    console_('app:create-user', e2eUser.email, e2eUser.password);
}

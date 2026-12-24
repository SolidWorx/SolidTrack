// Runs the browser's duration parser against the vectors PHPUnit also checks the server's
// parser with: `node --test tests/js/`.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { parseDuration } from '../../assets/lib/duration_parser.ts';

interface Cases {
    valid: { input: string; seconds: number }[];
    invalid: string[];
}

const cases = JSON.parse(readFileSync(new URL('../fixtures/duration-cases.json', import.meta.url), 'utf8')) as Cases;

for (const { input, seconds } of cases.valid) {
    test(`reads ${JSON.stringify(input)} as ${seconds} seconds`, () => {
        assert.equal(parseDuration(input), seconds);
    });
}

for (const input of cases.invalid) {
    test(`refuses ${JSON.stringify(input)}`, () => {
        assert.equal(parseDuration(input), null);
    });
}

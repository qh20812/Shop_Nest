#!/usr/bin/env node

/*
 * Guardrail for the mobile viewport contract:
 * - persistent page layouts use stable `svh`, never dynamic `dvh`;
 * - no `background-attachment: fixed` (it janks on iOS Safari).
 *
 * Overlay and chat surfaces are allowed to use `dvh` because they are fixed
 * layers that already read the live visual viewport.
 */

import { promises as fs } from 'node:fs';
import path from 'node:path';

const ROOT = process.cwd();
const LAYOUT_ROOTS = ['resources/css/layouts', 'resources/css/base'];
const CSS_ROOTS = ['resources/css', 'resources/js'];

async function walk(directory) {
    const entries = await fs.readdir(path.join(ROOT, directory), { withFileTypes: true });
    const files = [];

    for (const entry of entries) {
        const relative = path.posix.join(directory, entry.name);

        if (entry.isDirectory()) {
            files.push(...(await walk(relative)));
        } else if (entry.isFile() && entry.name.endsWith('.css')) {
            files.push(relative);
        }
    }

    return files;
}

function stripComments(source) {
    return source.replace(/\/\*[\s\S]*?\*\//g, '');
}

const violations = [];
const layoutFiles = new Set((await Promise.all(LAYOUT_ROOTS.map((root) => walk(root)))).flat());
const allFiles = (await Promise.all(CSS_ROOTS.map((root) => walk(root)))).flat();

for (const file of allFiles) {
    const source = stripComments(await fs.readFile(path.join(ROOT, file), 'utf8'));

    if (/background-attachment\s*:\s*fixed/i.test(source)) {
        violations.push(`${file}: background-attachment: fixed is not allowed on iOS`);
    }

    if (layoutFiles.has(file) && /\b100dvh\b/i.test(source)) {
        violations.push(`${file}: persistent layouts must use 100svh instead of 100dvh`);
    }
}

if (violations.length > 0) {
    console.error(`Responsive check failed: ${violations.length} violation(s).`);

    for (const violation of violations) {
        console.error(`- ${violation}`);
    }

    process.exit(1);
}

console.log(`Responsive check passed: ${allFiles.length} CSS file(s) checked.`);

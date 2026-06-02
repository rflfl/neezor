#!/usr/bin/env node
/**
 * Verifies @/ imports match on-disk path casing (required on Linux).
 */
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(__dirname, '..');
const jsRoot = path.join(root, 'resources/js');

const IMPORT_RE = /from\s+['"]@\/([^'"]+)['"]/g;
const EXTENSIONS = ['', '.vue', '.ts', '.js', '/index.ts', '/index.js'];

function walk(dir, files = []) {
    for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
        const full = path.join(dir, entry.name);
        if (entry.isDirectory()) {
            walk(full, files);
        } else if (/\.(vue|ts|js)$/.test(entry.name)) {
            files.push(full);
        }
    }
    return files;
}

function existsCaseSensitive(baseDir, relativePath) {
    const parts = relativePath.split('/').filter(Boolean);

    let current = baseDir;
    for (const part of parts) {
        const entries = fs.readdirSync(current);
        const match = entries.find((name) => name === part);
        if (!match) {
            return false;
        }
        current = path.join(current, match);
    }

    return fs.existsSync(current);
}

function resolveImport(importPath) {
    for (const ext of EXTENSIONS) {
        const candidate = importPath.endsWith(ext) ? importPath : `${importPath}${ext}`;
        if (existsCaseSensitive(jsRoot, candidate)) {
            return candidate;
        }
    }
    return null;
}

const files = walk(jsRoot);
const errors = [];

for (const file of files) {
    const content = fs.readFileSync(file, 'utf8');
    const relFile = path.relative(root, file);

    for (const match of content.matchAll(IMPORT_RE)) {
        const importPath = match[1];
        if (!resolveImport(importPath)) {
            errors.push({
                file: relFile,
                import: `@/${importPath}`,
            });
        }
    }
}

if (errors.length > 0) {
    console.error('Import path casing errors (Linux will fail to resolve these):\n');
    for (const { file, import: imp } of errors) {
        console.error(`  ${file}\n    ${imp}\n`);
    }
    process.exit(1);
}

console.log(`OK: ${files.length} files checked, all @/ imports match on-disk casing.`);

import { copyFile, readFile } from 'node:fs/promises';

// Open tabs can still request a previous deployment's stylesheet hash.
// Keep a fallback generated from this build, without hard-coding a Vite hash.
const build = new URL('../public/build/', import.meta.url);
const manifest = JSON.parse(await readFile(new URL('manifest.json', build), 'utf8'));
const stylesheet = manifest['resources/css/app.css']?.file;

if (!stylesheet || !/^assets\/app-[\w-]+\.css$/.test(stylesheet)) {
    throw new Error('The Vite manifest is missing the application stylesheet.');
}

await copyFile(new URL(stylesheet, build), new URL('assets/current.css', build));

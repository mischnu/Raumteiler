import fs from 'node:fs';
import path from 'node:path';
import type { Plugin } from 'vite';

interface Package {
    name: string;
    kind: 'font' | 'js' | 'php';
    license: string;
    url: string | null;
    text: string;
}

const FONTS = ['@fontsource-variable/inter', '@fontsource-variable/bricolage-grotesque'];
// Generate CSS, so they don't show up as imported modules
const CSS_TOOLS = ['tailwindcss', 'tailwindcss-animate'];

const readJson = (file: string) => JSON.parse(fs.readFileSync(file, 'utf8'));

function licenseText(dir: string, license: string, name: string, authors: string): string {
    const file =
        fs.readdirSync(dir).find((f) => /^(licen[sc]e|copying)(\.(md|txt))?$/i.test(f)) ?? fs.readdirSync(dir).find((f) => /^licen[sc]e/i.test(f));
    if (file) return fs.readFileSync(path.join(dir, file), 'utf8').trim();
    if (license === 'MIT') {
        return `MIT License\n\nCopyright (c) ${authors || `${name} contributors`}\n\n${MIT}`;
    }
    return `License: ${license}`;
}

/** Of several licenses to choose from, use the permissive one (nette: BSD or GPL). */
const pick = (licenses: string[]) => licenses.find((l) => !l.startsWith('GPL')) ?? licenses.join(', ');

const cleanUrl = (url?: string | null) =>
    url
        ?.replace(/^git\+/, '')
        .replace(/^git:/, 'https:')
        .replace(/\.git$/, '') ?? null;

function npmPackage(root: string, name: string): Package {
    const dir = path.join(root, 'node_modules', name);
    const p = readJson(path.join(dir, 'package.json'));
    const license = typeof p.license === 'string' ? p.license : (p.license?.type ?? 'unknown');
    const author = typeof p.author === 'string' ? p.author : (p.author?.name ?? '');
    const repository = typeof p.repository === 'string' ? p.repository : p.repository?.url;
    const url = cleanUrl(p.homepage ?? (repository?.includes('://') ? repository : null));

    return { name, kind: FONTS.includes(name) ? 'font' : 'js', license, url, text: licenseText(dir, license, name, author) };
}

function composerPackages(root: string): Package[] {
    const base = path.join(root, 'vendor/composer');
    const installed = readJson(path.join(base, 'installed.json'));
    const dev = new Set<string>(installed['dev-package-names']);

    return installed.packages
        .filter((p: { name: string; 'install-path'?: string }) => !dev.has(p.name) && p['install-path'])
        .map(
            (p: {
                name: string;
                license?: string[];
                homepage?: string;
                source?: { url?: string };
                authors?: { name: string }[];
                'install-path': string;
            }) => {
                const license = pick(p.license ?? ['unknown']);
                const authors = (p.authors ?? []).map((a) => a.name).join(', ');
                return {
                    name: p.name,
                    kind: 'php',
                    license,
                    url: cleanUrl(p.homepage || p.source?.url),
                    text: licenseText(path.join(base, p['install-path']), license, p.name, authors),
                };
            },
        );
}

/**
 * Writes resources/licenses.json on every build: all npm packages that end up in the bundle
 * and all Composer packages except development tools. Shown on the page "Über Raumteiler".
 */
export default function licenses(): Plugin {
    const root = process.cwd();

    return {
        name: 'raumteiler-licenses',
        apply: 'build',
        generateBundle() {
            const names = new Set([...FONTS, ...CSS_TOOLS]);
            for (const id of this.getModuleIds()) {
                const match = id.replaceAll('\\', '/').match(/.*\/node_modules\/((?:@[^/]+\/)?[^/?]+)/);
                if (match) names.add(match[1]);
            }
            const npm = [...names].filter((n) => fs.existsSync(path.join(root, 'node_modules', n, 'package.json'))).map((n) => npmPackage(root, n));
            const all = [...npm, ...composerPackages(root)].sort((a, b) => a.name.replace('@', '').localeCompare(b.name.replace('@', '')));
            fs.writeFileSync(path.join(root, 'resources/licenses.json'), JSON.stringify(all, null, 1));
        },
    };
}

const MIT = `Permission is hereby granted, free of charge, to any person obtaining a copy of this software and associated documentation files (the "Software"), to deal in the Software without restriction, including without limitation the rights to use, copy, modify, merge, publish, distribute, sublicense, and/or sell copies of the Software, and to permit persons to whom the Software is furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY, FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM, OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE SOFTWARE.`;

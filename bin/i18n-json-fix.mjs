// WP-CLI 2.12's make-json cuts some script paths (build/fluentcart-admin.js became build/fluentcart-a.js), so
// WordPress, which looks up md5(script path), never loads that file. Rename each such JSON to the one shipped
// script its cut path is a prefix of, and fix its "source".
import { createHash } from 'node:crypto';
import { existsSync, readdirSync, readFileSync, renameSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';

const dir = 'languages';
let failed = false;

for (const name of readdirSync(dir)) {
	const m = name.match(/^(3d-viewer-[A-Za-z_]+)-([0-9a-f]{32})\.json$/);
	if (!m) continue;

	const file = join(dir, name);
	const data = JSON.parse(readFileSync(file, 'utf8'));
	const source = data.source || '';
	if (existsSync(source)) continue;

	const stem = source.replace(/\.js$/, '');
	const folder = dirname(source);
	const matches = existsSync(folder)
		? readdirSync(folder).map((f) => `${folder}/${f}`).filter((f) => f.endsWith('.js') && f.startsWith(stem))
		: [];
	if (matches.length !== 1) {
		console.error(`::error file=${file}::source ${source} matches ${matches.length} shipped scripts`);
		failed = true;
		continue;
	}

	const fixed = matches[0];
	data.source = fixed;
	const target = join(dir, `${m[1]}-${createHash('md5').update(fixed).digest('hex')}.json`);
	writeFileSync(file, JSON.stringify(data));
	renameSync(file, target);
	console.log(`${name} -> ${target} (${fixed})`);
}

process.exit(failed ? 1 : 0);

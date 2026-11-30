/*
 * The admin slug generator (resources/js/admin/jquery.slug.js) against tests/js/slug-cases.json.
 * No dependencies: run with plain Node (e.g. the throwaway node:14 build container):
 *     node tests/js/slug.test.js [titles.json]
 * With a titles file ([{"title": ..., "server": ...}]), it lists where the generator and the
 * server's Str::slug() differ instead.
 */
'use strict';

const fs = require('fs');
const path = require('path');

// The plugin only needs these jQuery helpers to define its methods.
const jQuery = function () { return { slug: function () {} }; };
jQuery.fn = {};
jQuery.extend = (a, b) => Object.assign(a, b);
jQuery.trim = (s) => String(s).trim();
jQuery.error = (message) => { throw new Error(message); };
new Function('jQuery', fs.readFileSync(path.join(__dirname, '../../resources/js/admin/jquery.slug.js'), 'utf8'))(jQuery);
const slug = (text) => jQuery.fn.slug('convertToSlug', text);

const titlesFile = process.argv[2];
if (titlesFile) {
    const differ = JSON.parse(fs.readFileSync(titlesFile, 'utf8')).filter((row) => slug(row.title) !== row.server);
    differ.forEach((row) => console.log(JSON.stringify({ title: row.title, admin: slug(row.title), server: row.server })));
    console.log(`${differ.length} differ`);
    process.exit(0);
}

const cases = JSON.parse(fs.readFileSync(path.join(__dirname, 'slug-cases.json'), 'utf8'));
let failures = 0;
for (const [title, expected] of Object.entries(cases.same_as_server).concat(Object.entries(cases.admin_only))) {
    const actual = slug(title);
    if (actual !== expected) {
        failures++;
        console.log(`FAIL ${JSON.stringify(title)}: expected ${expected}, got ${actual}`);
    }
}
const total = Object.keys(cases.same_as_server).length + Object.keys(cases.admin_only).length;
console.log(failures ? `${failures} of ${total} failed` : `OK (${total} cases)`);
process.exit(failures ? 1 : 0);

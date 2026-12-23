/*
 * The admin list (resources/js/components/ItemList.vue): which page a request asks for.
 * Typing in the search box must start again at page 1 of the filtered results, as search(),
 * a per-page change and a sort already do; otherwise a search made on page N asks for page N
 * of the results and the list shows the count but no rows.
 * No dependencies: run with plain Node (e.g. the throwaway node:14 build container):
 *     node tests/js/item-list.test.js
 * The component's <script> runs with stubs for its imports, axios, alertify and the timers,
 * on a plain object standing in for the Vue instance (data, props, computed, methods).
 */
'use strict';

const assert = require('assert');
const fs = require('fs');
const path = require('path');

const source = fs.readFileSync(path.join(__dirname, '../../resources/js/components/ItemList.vue'), 'utf8');
const script = source
    .split('<script>')[1]
    .split('</script>')[0]
    .replace(/^import .*$/gm, '')
    .replace('export default', 'return');

const requests = [];
const axios = {
    get: (url) => {
        requests.push(url);
        return { then: () => ({ catch: () => {} }) };
    },
};
const timers = [];
const setTimeout = (callback) => timers.push(callback) && timers.length;
const clearTimeout = () => {};
const runTimers = () => timers.splice(0).forEach((callback) => callback());

const component = new Function(
    'ItemListSelector', 'ItemListActions', 'ItemListPerPage', 'ItemListStatusButton', 'ItemListPagination',
    'axios', 'alertify', 'window', 'setTimeout', 'clearTimeout',
    script
)({}, {}, {}, {}, {}, axios, {}, { TypiCMS: { locales: [] } }, setTimeout, clearTimeout);

function makeList(props) {
    const vm = {};
    for (const [name, definition] of Object.entries(component.props)) {
        const fallback = typeof definition.default === 'function' ? definition.default() : definition.default;
        vm[name] = name in props ? props[name] : fallback;
    }
    Object.assign(vm, component.data.call(vm));
    for (const [name, getter] of Object.entries(component.computed)) {
        Object.defineProperty(vm, name, { get: getter.bind(vm) });
    }
    for (const [name, method] of Object.entries(component.methods)) {
        vm[name] = method.bind(vm);
    }
    return vm;
}

const page = (url) => new URL(url, 'http://test').searchParams.get('page');
const filter = (url) => new URL(url, 'http://test').searchParams.get('filter[title]');

function typeSearch(list, text) {
    list.searchString = text;
    requests.length = 0;
    list.onSearchStringChanged();
    runTimers();
    assert.strictEqual(requests.length, 1, 'one request after typing');
    return requests[0];
}

const props = {
    urlBase: '/api/news',
    fields: 'id,title',
    table: 'news',
    searchable: ['title'],
    sorting: ['-date'],
    pagination: true,
};
const cases = [];

// After a page change: page 3, then typing "izlozba".
cases.push(['page change, then typing', () => {
    const list = makeList(props);
    list.changePage(3);
    assert.strictEqual(page(requests[requests.length - 1]), '3');
    const url = typeSearch(list, 'izlozba');
    assert.strictEqual(filter(url), 'izlozba');
    assert.strictEqual(page(url), '1', 'typing must ask for page 1, asked: ' + url);
}]);

// After a per-page change and a page change: 100 per page, page 2, then typing.
cases.push(['per-page change, page change, then typing', () => {
    const list = makeList(props);
    list.changeNumberOfItemsPerPage(100);
    list.changePage(2);
    const url = typeSearch(list, 'konkurs');
    assert.strictEqual(new URL(url, 'http://test').searchParams.get('per_page'), '100');
    assert.strictEqual(page(url), '1', 'typing must ask for page 1, asked: ' + url);
}]);

// Clearing the search on page N also starts again at page 1.
cases.push(['typing, page change, then clearing the search', () => {
    const list = makeList(props);
    typeSearch(list, 'a');
    list.changePage(4);
    const url = typeSearch(list, '');
    assert.strictEqual(page(url), '1', 'clearing must ask for page 1, asked: ' + url);
}]);

// Unchanged: search() and a page change on their own.
cases.push(['search() and changePage() unchanged', () => {
    const list = makeList(props);
    list.changePage(2);
    list.search('x');
    assert.strictEqual(page(requests[requests.length - 1]), '1');
    list.changePage(5);
    assert.strictEqual(page(requests[requests.length - 1]), '5');
}]);

let failed = 0;
for (const [name, test] of cases) {
    try {
        requests.length = 0;
        test();
        console.log('ok     ' + name);
    } catch (error) {
        failed++;
        console.log('FAILED ' + name + ': ' + error.message);
    }
}
console.log(`${cases.length - failed} / ${cases.length} passed`);
process.exit(failed ? 1 : 0);

const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { test } = require('node:test');

const build = '../../../public/build';

test('the compiled sprite preserves every externally referenced Feather symbol', () => {
    const symbols = path => Array.from(
        readFileSync(path, 'utf8').matchAll(/<symbol\b[^>]*\bid="([^"]+)"/g),
        match => match[1]
    ).sort();

    const source = symbols('images/feather-sprite.svg');
    assert.ok(source.length > 0);
    assert.deepEqual(symbols(build + '/images/feather-sprite.svg'), source);
});

test('versioned CSS and JS match the files served by Blade', () => {
    const manifest = JSON.parse(readFileSync(build + '/rev-manifest.json', 'utf8'));

    for (const asset of ['css/main.min.css', 'js/main.min.js']) {
        const contents = readFileSync(build + '/' + asset);
        assert.ok(contents.length > 0);
        assert.deepEqual(readFileSync(build + '/' + manifest[asset]), contents);
    }
});

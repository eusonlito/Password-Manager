const js = require('@eslint/js');
const globals = require('globals');

module.exports = [{
    files: ['js/**/*.js'],
    languageOptions: {
        globals: {
            ...globals.browser,
            WWW: 'readonly',
            ajax: 'readonly',
            byId: 'readonly',
            byQuery: 'readonly',
            cash: 'readonly',
            charts: 'readonly',
            clipboard: 'readonly'
        }
    },
    rules: js.configs.recommended.rules
}];

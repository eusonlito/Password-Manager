'use strict';

const { src, dest, series, parallel, watch } = require('gulp');
const { rm } = require('node:fs/promises');
const { ESLint } = require('eslint');
const { losslessCompressPng, compressJpeg } = require('@napi-rs/image');
const { optimize } = require('svgo');
const { pipeline } = require('node:stream/promises');

const
    autoprefixer = require('autoprefixer'),
    cleancss = require('gulp-clean-css'),
    concat = require('gulp-concat'),
    mode = require('gulp-mode')({ default: 'production' }),
    postcss = require('gulp-postcss'),
    purgecss = require('gulp-purgecss'),
    rev = require('gulp-rev'),
    sass = require('gulp-sass')(require('sass')),
    tailwindcss = require('tailwindcss'),
    uglify = require('gulp-uglify'),
    webpack = require('webpack-stream'),
    manifest = {};

const loadManifest = function(name) {
    if (manifest[name]) {
        return manifest[name];
    }

    let files = require(paths.from.manifest + name + '.json'),
        file = '';

    for (let key in files) {
        file = files[key].split('|');
        files[key] = paths.from[file[0]] + '' + file[1];
    }

    return manifest[name] = files;
};

const target = './../../../public/build';

let paths = {
    from: {
        app: './../../../app/',
        view: './../',
        html: './html/',
        scss: './scss/',
        js: './js/',
        images: './images/',
        theme: './theme/',
        manifest: './manifest/',
        vendor: './node_modules/'
    },

    to: {
        build: target + '/',
        css: target + '/css/',
        js: target + '/js/',
        images: target + '/images/'
    }
};

const clean = function() {
    return rm(paths.to.build, { recursive: true, force: true });
};

const directories = function() {
    return src('./theme/{fonts,images}/**/*', { base: './theme', encoding: false })
        .pipe(dest(paths.to.build));
};

const css = function(cb) {
    return src(loadManifest('scss'))
        .pipe(sass())
        .pipe(postcss([ tailwindcss('./tailwind.config.js') ]))
        .pipe(mode.production(cleancss({
            specialComments: 0,
            level: 2,
            inline: ['all']
        })))
        .pipe(mode.production(purgecss({
            defaultExtractor: content => content.match(/[\w\.\-\/:]+(?<!:)/g) || [],
            content: [
                paths.from.html + '/**/*.html',
                paths.from.app + '/Services/Html/**/*.php',
                paths.from.app + '/View/**/*.php',
                paths.from.js + '**/*.js',
                paths.from.view + 'components/**/*.php',
                paths.from.view + 'domains/**/*.php',
                paths.from.view + 'layouts/**/*.php'
            ]
        })))
        .pipe(postcss([ autoprefixer() ]))
        .pipe(concat('main.min.css'))
        .pipe(dest(paths.to.css));
};

const jsLint = async function() {
    const eslint = new ESLint();
    const results = await eslint.lintFiles(['js/**/*.js']);
    const formatter = await eslint.loadFormatter('stylish');
    const report = formatter.format(results);

    if (results.some(result => result.errorCount)) {
        throw new Error(report);
    }

    if (report) {
        console.warn(report);
    }
};

const js = series(jsLint, function() {
    return src(loadManifest('js'))
        .pipe(webpack({
            mode: mode.production() ? 'production' : 'development',
            module: {
                    rules: [{
                    test: /\.svg$/,
                    use: [{
                        loader: 'html-loader',
                        options: { minimize: mode.production() ? true : false }
                    }]
                }]
            }
        }))
        .pipe(concat('main.min.js'))
        .pipe(mode.production(uglify()))
        .pipe(dest(paths.to.js));
});

const svgOptions = {
    multipass: true,
    plugins: [{
        name: 'preset-default',
        params: {
            overrides: {
                // Feather symbols are referenced by ID from the HTML, outside this SVG.
                cleanupIds: false,
                removeHiddenElems: false,
                removeEmptyAttrs: false,
                removeUnknownsAndDefaults: false,
                removeUselessStrokeAndFill: false,
                mergeStyles: false,
                mergePaths: false
            }
        }
    }]
};

async function* optimizeImages(files) {
    for await (const file of files) {
        if (mode.production() && file.isBuffer()) {
            if (file.extname === '.png') {
                file.contents = await losslessCompressPng(file.contents);
            } else if (/^\.jpe?g$/i.test(file.extname)) {
                file.contents = await compressJpeg(file.contents);
            } else if (file.extname === '.svg') {
                // apple-app-store.svg contains PNG data.
                const svg = file.contents.toString();
                if (svg.trimStart().startsWith('<')) {
                    file.contents = Buffer.from(optimize(svg, svgOptions).data);
                }
            }
        }

        yield file;
    }
}

const images = function() {
    return pipeline(
        src(paths.from.images + '**/*', { encoding: false }),
        optimizeImages,
        dest(paths.to.images)
    );
};

const version = function() {
    return src([
            paths.to.css + 'main.min.css',
            paths.to.js + 'main.min.js'
        ], { base: paths.to.build })
        .pipe(dest(paths.to.build))
        .pipe(rev())
        .pipe(dest(paths.to.build))
        .pipe(rev.manifest())
        .pipe(dest(paths.to.build));
};

const taskWatch = function() {
    watch(paths.from.scss + '**/*.scss', css);
    watch(paths.from.js + '**/*.js', js);
    watch(paths.from.images + '**', images);
};

exports.build = series(clean, directories, parallel(css, js, images), version);
exports.watch = series(clean, directories, parallel(css, js, images), version, taskWatch);

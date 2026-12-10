const {watch, series} = require('gulp');
const {buildStyles} = require('./scripts/style-build.cjs');

function styles() {
  return buildStyles({
    sourceMaps: process.argv.includes('--sourcemaps'),
    minify: process.argv.includes('--minify'),
  });
}

function watchFiles() {
  return watch('assets/sass/**/*.scss', styles);
}

exports.styles = styles;
exports.watch = series(styles, watchFiles);
exports.default = styles;

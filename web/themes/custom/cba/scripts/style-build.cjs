const fs = require('node:fs/promises');
const path = require('node:path');
const sass = require('sass');
const postcss = require('postcss');
const autoprefixer = require('autoprefixer');
const CleanCSS = require('clean-css');

const theme = path.resolve(__dirname, '..');
const sourceDirectory = path.join(theme, 'assets/sass');
const cssDirectory = path.join(theme, 'assets/css');

/** Compile every library before writing, so Sass errors preserve shipped CSS. */
async function compileStyles({sourceMaps = false, minify = false} = {}) {
  const entries = (await fs.readdir(sourceDirectory))
    .filter(file => file.endsWith('.scss') && !file.startsWith('_')).sort();
  return Promise.all(entries.map(async entry => {
    const source = path.join(sourceDirectory, entry);
    // Keep the Events module's existing library URL and attachment behavior.
    const target = entry === 'cba-events.scss'
      ? path.resolve(theme, '../../../modules/custom/cba_training_events/css/events.css')
      : path.join(cssDirectory, entry.replace(/\.scss$/, '.css'));
    const result = await sass.compileAsync(source, {style: 'expanded', sourceMap: sourceMaps});
    const prefixed = await postcss([autoprefixer()]).process(result.css, {
      from: source, to: target,
      map: sourceMaps ? {prev: result.sourceMap, inline: false, annotation: false} : false,
    });
    let css = prefixed.css;
    if (minify) {
      const optimized = new CleanCSS({level: 1}).minify(css);
      if (optimized.errors.length) throw new Error(optimized.errors.join('\n'));
      css = optimized.styles;
    }
    css = `/* Generated from CBA assets/sass/${entry}. Edit Sass; run npm run build. */\n${css.trim()}\n`;
    if (sourceMaps && prefixed.map) css += `/*# sourceMappingURL=${path.basename(target)}.map */\n`;
    return {entry, target, css, map: prefixed.map?.toString()};
  }));
}

async function buildStyles(options) {
  const artifacts = await compileStyles(options);
  for (const artifact of artifacts) {
    await fs.mkdir(path.dirname(artifact.target), {recursive: true});
    await fs.writeFile(artifact.target, artifact.css);
    if (artifact.map) await fs.writeFile(artifact.target + '.map', artifact.map);
  }
  process.stdout.write(`Built ${artifacts.length} theme and Events stylesheets from Sass.\n`);
  return artifacts;
}

module.exports = {compileStyles, buildStyles, theme};

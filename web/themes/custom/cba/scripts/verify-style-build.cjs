const fs = require('node:fs/promises');
const {compileStyles} = require('./style-build.cjs');

(async () => {
  const artifacts = await compileStyles();
  const stale = [];
  for (const artifact of artifacts) {
    if (await fs.readFile(artifact.target, 'utf8') !== artifact.css) stale.push(artifact.entry);
  }
  if (stale.length) throw new Error(`CSS differs from Sass: ${stale.join(', ')}. Run npm run build.`);
  process.stdout.write(`PASS: all ${artifacts.length} shipped stylesheets exactly match their Sass sources.\n`);
})().catch(error => { process.stderr.write(error.message + '\n'); process.exitCode = 1; });

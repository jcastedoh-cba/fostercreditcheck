(() => {
  'use strict';

  const results = document.querySelector('[data-static-search-results]');
  const query = (new URLSearchParams(location.search).get('keys') ?? '').trim().slice(0, 255);
  if (!results || !query) {
    return;
  }

  function termPattern(term, flags = 'iu') {
    const literal = term.replace(/[.*+?^$\{\}()|[\]\\]/g, '\\$&').replace(/\s+/g, '\\s+');
    return new RegExp('(?<![\\p{L}\\p{N}])(?:' + literal + ')(?![\\p{L}\\p{N}])', flags);
  }

  const groups = [[]];
  const excluded = [];
  for (const part of query.match(/-?"[^"]+"|[^\s"]+/g) ?? []) {
    if (part === 'OR') {
      if (groups.at(-1).length) {
        groups.push([]);
      }
      continue;
    }
    if (part === 'AND') {
      continue;
    }
    const omit = part.startsWith('-');
    const term = (omit ? part.slice(1) : part).replace(/^"|"$/g, '').trim();
    if ((term.match(/[\p{L}\p{N}]/gu) ?? []).length >= 3) {
      (omit ? excluded : groups.at(-1)).push(term);
    }
  }

  const terms = groups.flat();
  const positive = groups.filter(group => group.length).map(group => group.map(term => termPattern(term)));
  const negative = excluded.map(term => termPattern(term));
  const patterns = terms.map(term => termPattern(term, 'giu'));
  const matches = [];
  document.querySelector('#search-form input[name="keys"]').value = query;
  document.querySelector('[data-static-search-clear]').hidden = false;
  for (const page of window.fosterSearchIndex) {
    const haystack = page.title + ' ' + page.text;
    if (!positive.some(group => group.every(pattern => pattern.test(haystack))) || negative.some(pattern => pattern.test(haystack))) {
      continue;
    }
    const score = positive.flat().filter(pattern => pattern.test(page.title)).length;
    matches.push({ ...page, score });
  }
  matches.sort((left, right) => right.score - left.score);

  function element(tag, className, text) {
    const node = document.createElement(tag);
    node.className = className;
    if (text !== undefined) {
      node.textContent = text;
    }
    return node;
  }

  function appendSummary(summary, body) {
    const hits = patterns.flatMap(pattern => [...body.matchAll(pattern)]).sort((a, b) => a.index - b.index);
    const first = hits[0]?.index ?? 0;
    const start = Math.max(0, first - 50);
    const end = Math.min(body.length, start + 230);
    let cursor = start;
    if (start > 0) summary.append('… ');
    for (const hit of hits) {
      if (hit.index < cursor || hit.index + hit[0].length > end) continue;
      summary.append(body.slice(cursor, hit.index), element('strong', '', hit[0]));
      cursor = hit.index + hit[0].length;
    }
    summary.append(body.slice(cursor, end), end < body.length ? ' …' : '');
  }

  results.replaceChildren();
  if (!matches.length) {
    const message = terms.length ? 'Your search yielded no results.' : 'Enter a keyword with at least three letters or numbers.';
    results.append(element('p', 'view-empty', message));
    return;
  }

  const total = matches.length === 1 ? 'Showing 1 result' : 'Showing 1–' + matches.length + ' of ' + matches.length + ' results';
  const status = element('div', 'view-header', total);
  status.setAttribute('role', 'status');
  const rows = element('div', 'view-content');
  for (const page of matches) {
    const article = element('article', 'cba-search-result');
    const title = element('h2', 'cba-search-result__title');
    const link = element('a', '', page.title);
    link.href = new URL('../' + page.path, location.href).href;
    title.append(link);
    const summary = element('p', 'cba-search-result__summary');
    appendSummary(summary, page.text);
    article.append(element('p', 'cba-search-result__type', 'Basic page'), title, summary);
    rows.append(article);
  }
  results.append(status, rows);
})();

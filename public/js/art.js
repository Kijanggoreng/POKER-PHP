'use strict';
/* Menu artwork: a royal-flush fan, chip stacks, dealer button and twinkling sparkles, drawn as inline SVG. */
function buildArtSVG() {
  const spade = '♠', cards = [['A', -30], ['K', -15], ['Q', 0], ['J', 15], ['10', 30]];
  const face = (r, i) => {
    const w = 96, h = 134, big = r === 'A' ? `<text x="${w / 2}" y="${h / 2 + 26}" font-size="74" text-anchor="middle" fill="#14110f">${spade}</text>`
      : `<rect x="16" y="22" width="${w - 32}" height="${h - 44}" rx="6" fill="none" stroke="#c9a24b" stroke-width="1.5"/><circle cx="${w / 2}" cy="${h / 2}" r="22" fill="#f6edd2" stroke="#c9a24b" stroke-width="1.5"/>
         <text x="${w / 2}" y="${h / 2 + 12}" font-size="32" font-weight="800" text-anchor="middle" font-family="Georgia,serif" fill="#14110f">${r === '10' ? '10' : r}</text>
         <text x="${w / 2}" y="${h / 2 - 28}" font-size="16" text-anchor="middle" fill="#14110f">${spade}</text><text x="${w / 2}" y="${h / 2 + 44}" font-size="16" text-anchor="middle" fill="#14110f" transform="rotate(180 ${w / 2} ${h / 2 + 38})">${spade}</text>`;
    return `<rect width="${w}" height="${h}" rx="9" fill="url(#cardg)" stroke="#00000055"/>
      <text x="9" y="26" font-size="22" font-weight="800" font-family="Georgia,serif" fill="#14110f">${r}</text><text x="9" y="46" font-size="18" fill="#14110f">${spade}</text>
      <g transform="rotate(180 ${w / 2} ${h / 2})"><text x="9" y="26" font-size="22" font-weight="800" font-family="Georgia,serif" fill="#14110f">${r}</text><text x="9" y="46" font-size="18" fill="#14110f">${spade}</text></g>${big}`;
  };
  const chip = (cx, cy, c) => `<ellipse cx="${cx}" cy="${cy + 9}" rx="30" ry="10" fill="#000" opacity=".5"/><rect x="${cx - 30}" y="${cy}" width="60" height="8" fill="${c}"/><rect x="${cx - 30}" y="${cy}" width="60" height="8" fill="url(#shade)"/>
      <ellipse cx="${cx}" cy="${cy}" rx="30" ry="10" fill="${c}"/><ellipse cx="${cx}" cy="${cy}" rx="22" ry="7" fill="none" stroke="#f7f1e3" stroke-width="3" stroke-dasharray="7 6"/><ellipse cx="${cx}" cy="${cy}" rx="11" ry="3.6" fill="#f7f1e3" opacity=".85"/>`;
  const stack = (cx, cy, c, n, d) => `<g class="cstack" style="--d:${d}s">${Array.from({ length: n }, (_, i) => chip(cx, cy - i * 8, c)).join('')}</g>`;
  const star = (x, y, s, d) => `<g transform="translate(${x} ${y}) scale(${s})"><path class="spk" style="--d:${d}s" d="M0-10 L2.5-2.5 10 0 2.5 2.5 0 10 -2.5 2.5 -10 0 -2.5 -2.5Z" fill="#fff3b8"/></g>`;
  return `<svg viewBox="0 0 640 360" xmlns="http://www.w3.org/2000/svg" role="img" aria-hidden="true" preserveAspectRatio="xMidYMax meet">
    <defs>
      <radialGradient id="glow" cx="50%" cy="60%" r="60%"><stop offset="0" stop-color="#f3d77a" stop-opacity=".35"/><stop offset="1" stop-color="#f3d77a" stop-opacity="0"/></radialGradient>
      <radialGradient id="felt" cx="50%" cy="30%" r="80%"><stop offset="0" stop-color="var(--felt1,#17694f)"/><stop offset="1" stop-color="var(--felt2,#0a3326)"/></radialGradient>
      <linearGradient id="rail" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#6b3f22"/><stop offset="1" stop-color="#2a170a"/></linearGradient>
      <linearGradient id="cardg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#fffdf6"/><stop offset="1" stop-color="#ebe1c8"/></linearGradient>
      <linearGradient id="shade" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#000" stop-opacity=".35"/><stop offset=".5" stop-color="#fff" stop-opacity=".12"/><stop offset="1" stop-color="#000" stop-opacity=".4"/></linearGradient>
      <filter id="shadow" x="-20%" y="-20%" width="140%" height="150%"><feDropShadow dx="0" dy="8" stdDeviation="7" flood-color="#000" flood-opacity=".55"/></filter>
    </defs>
    <ellipse class="aglow" cx="320" cy="230" rx="300" ry="170" fill="url(#glow)"/>
    <ellipse cx="320" cy="392" rx="352" ry="150" fill="url(#rail)"/><ellipse cx="320" cy="392" rx="352" ry="150" fill="none" stroke="#d4af37" stroke-width="3"/>
    <ellipse cx="320" cy="396" rx="326" ry="130" fill="url(#felt)"/><ellipse cx="320" cy="396" rx="300" ry="116" fill="none" stroke="#ffffff22" stroke-width="2"/>
    <text x="320" y="352" font-size="15" letter-spacing="9" text-anchor="middle" fill="#ffffff22" font-family="Georgia,serif" font-weight="700">ROYAL FLUSH</text>
    <g filter="url(#shadow)">${cards.map(([r, a], i) => `<g transform="translate(320 330)"><g class="rot" style="--r:${a}deg;--d:${0.3 + i * 0.1}s"><g transform="translate(-48 -250)">${face(r, i)}</g></g></g>`).join('')}</g>
    ${stack(500, 318, '#b3202a', 5, 0.9)}${stack(552, 330, '#1f7a45', 4, 1.0)}${stack(450, 336, '#2a2a2e', 6, 1.1)}${stack(596, 312, '#d4af37', 3, 1.2)}${stack(150, 332, '#3b6fd6', 4, 1.0)}${stack(100, 318, '#7b3fb0', 3, 1.1)}
    <g class="dealer" transform="translate(205 336)"><ellipse cx="0" cy="4" rx="22" ry="8" fill="#000" opacity=".5"/><ellipse cx="0" cy="0" rx="22" ry="8" fill="#f7f1e3" stroke="#d4af37" stroke-width="2"/><text y="4" font-size="11" font-weight="900" text-anchor="middle" fill="#222">D</text></g>
    ${star(320, 60, 1.3, 0)}${star(210, 110, 0.9, 0.6)}${star(430, 90, 1, 1.2)}${star(120, 220, 0.8, 0.3)}${star(540, 200, 1.1, 0.9)}${star(275, 36, 0.7, 1.5)}${star(380, 44, 0.8, 0.4)}
  </svg>`;
}

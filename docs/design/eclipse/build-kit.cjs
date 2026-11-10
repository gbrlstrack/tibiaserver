const fs = require('node:fs');
const path = require('node:path');
const root = __dirname;
const write = (name, content) => { const p = path.join(root, name); fs.mkdirSync(path.dirname(p), {recursive:true}); fs.writeFileSync(p, content); };
function svg(w,h,body) { return `<svg xmlns="http://www.w3.org/2000/svg" width="${w}" height="${h}" viewBox="0 0 ${w} ${h}">${body}</svg>`; }
const metal = `<linearGradient id="metal" x2="0" y2="1"><stop stop-color="#f1efea"/><stop offset=".25" stop-color="#787b80"/><stop offset=".5" stop-color="#d4d4d2"/><stop offset=".75" stop-color="#555960"/><stop offset="1" stop-color="#b8bdc6"/></linearGradient>`;
function surface(w,h,colors,kind) {
 const d=`M10 2H${w-10}L${w-2} 10V${h-10}L${w-10} ${h-2}H10L2 ${h-10}V10Z`;
 let detail='';
 for (const [x,y,sx,sy] of [[2,2,1,1],[w-2,2,-1,1],[2,h-2,1,-1],[w-2,h-2,-1,-1]]) detail+=`<path d="M0 0L16 2L4 6L6 16Z M4 6L12 12" transform="translate(${x} ${y}) scale(${sx} ${sy})" fill="#202227" stroke="url(#metal)" stroke-width=".9"/>`;
 return svg(w,h,`<defs>${metal}<linearGradient id="fill" x2="0" y2="1"><stop stop-color="${colors[0]}"/><stop offset=".45" stop-color="${colors[1]}"/><stop offset="1" stop-color="${colors[2]}"/></linearGradient></defs><path d="${d}" fill="${kind==='frame'?'none':'url(#fill)'}" stroke="url(#metal)" stroke-width="2"/><path d="M12 6H${w-12}L${w-6} 12V${h-12}L${w-12} ${h-6}H12L6 ${h-12}V12Z" fill="none" stroke="${kind==='ruby'?'#a74b5b':'#50545a'}" stroke-width=".8"/>${detail}`);
}
write('surfaces/title-bar.svg',surface(480,40,['#63182a','#35101a','#180e13'],'ruby'));
write('surfaces/container-frame.svg',surface(128,128,[],'frame'));
// Header/body junction: two straight rails and two angled corner connectors.
write('surfaces/title-divider.svg',svg(480,12,`<defs>${metal}</defs><path d="M2 1L10 8H470L478 1 M10 8V11 M470 8V11" fill="none" stroke="url(#metal)" stroke-width="1.2"/><path d="M14 3H466" stroke="#4c3038"/><path d="M14 10H466" stroke="#090a0c"/>`));
write('surfaces/article-divider.svg',svg(480,24,`<defs><linearGradient id="fade"><stop stop-color="#991d3a" stop-opacity="0"/><stop offset=".5" stop-color="#991d3a"/><stop offset="1" stop-color="#991d3a" stop-opacity="0"/></linearGradient></defs><path d="M0 12H224 M256 12H480" stroke="url(#fade)"/><path d="M240 3L246 12L240 21L234 12Z" fill="#7f1830" stroke="#bf536b"/><path d="M240 7V17" stroke="#e2b1b9"/>`));
for(const variant of ['ruby','silver']) for(const state of ['default','hover','pressed','disabled']) {
 const colors = variant==='ruby' ? {default:['#8b233c','#511123','#270d15'],hover:['#ac3450','#74172e','#3c101e'],pressed:['#340d18','#541021','#751b32'],disabled:['#393139','#29252a','#201c21']} : {default:['#44474d','#272a2f','#17191d'],hover:['#62666e','#393d44','#24272d'],pressed:['#191b20','#292d33','#42464d'],disabled:['#343437','#28282b','#202023']};
 write(`surfaces/button-${variant}-${state}.svg`,surface(320,48,colors[state],variant));
}
// Original generic outline icons; no external library and no third-party brand logo.
const icons={
 news:'<rect x="4" y="4" width="16" height="16" rx="1"/><path d="M8 8h8M8 12h8M8 16h5"/>',
 account:'<circle cx="12" cy="7" r="3"/><path d="M5 21v-3a7 7 0 0 1 14 0v3"/>',
 'user-plus':'<circle cx="9" cy="7" r="3"/><path d="M2 21v-3a7 7 0 0 1 12-5M19 12v8M15 16h8"/>',
 key:'<circle cx="8" cy="8" r="4"/><path d="M11 11l10 10M16 16l3-3M19 19l3-3"/>',
 book:'<path d="M12 5v16M12 5C8 2 4 3 2 4v15c4-2 7-1 10 2 3-3 6-4 10-2V4c-4-2-7-1-10 1Z"/>',
 users:'<circle cx="9" cy="7" r="3"/><path d="M2 21v-3a7 7 0 0 1 14 0v3M17 4a3 3 0 0 1 0 6M19 14a6 6 0 0 1 3 5v2"/>',
 trophy:'<path d="M7 3h10v6a5 5 0 0 1-10 0ZM7 5H3v3a4 4 0 0 0 4 4M17 5h4v3a4 4 0 0 1-4 4M12 14v6M7 21h10"/>',
 skull:'<path d="M7 17a8 8 0 1 1 10 0v4H7ZM10 18v3M14 18v3"/><circle cx="8" cy="11" r="1.5"/><circle cx="16" cy="11" r="1.5"/><path d="M11 15h2"/>',
 shield:'<path d="M12 2l9 4v6c0 5-9 10-9 10S3 17 3 12V6ZM12 6v11M7 10h10"/>',
 vote:'<rect x="4" y="4" width="16" height="16" rx="2"/><path d="M8 12l3 3 5-6"/>',
 calendar:'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 2v6M17 2v6M3 10h18M7 14h3M14 14h3M7 18h3"/>',
 history:'<path d="M3 10a9 9 0 1 1 0 5M3 4v6h6M12 7v6l4 2"/>',
 info:'<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7v1"/>',
 graduation:'<path d="M2 8l10-5 10 5-10 5ZM6 10v7c4 3 8 3 12 0v-7M22 8v9"/>',
 swords:'<path d="M4 3l5 2 10 12-2 2L5 9ZM20 3l-5 2-4 5M13 14l-6 5-2-2 4-4M14 20l6-6M4 14l6 6M18 19l3 3M6 19l-3 3"/>',
 cart:'<path d="M2 3h3l3 12h11l3-9H6"/><circle cx="10" cy="20" r="1"/><circle cx="18" cy="20" r="1"/>',
 coins:'<ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v12c0 4 16 4 16 0V6M4 12c0 4 16 4 16 0"/>',
 download:'<path d="M12 2v13M7 10l5 5 5-5M3 16v5h18v-5"/>',
 play:'<path d="M7 3l14 9-14 9Z"/>',
 chat:'<path d="M3 3h18v14H9l-6 5Z"/><path d="M7 8h10M7 12h7"/>',
 camera:'<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17 6h1"/>',
 globe:'<circle cx="12" cy="12" r="9"/><ellipse cx="12" cy="12" rx="4" ry="9"/><path d="M3 12h18"/>',
 'chevron-right':'<path d="M9 5l7 7-7 7"/>',
 'chevron-down':'<path d="M5 9l7 7 7-7"/>',
 'chevron-up':'<path d="M5 15l7-7 7 7"/>',
 close:'<path d="M5 5l14 14M5 19L19 5"/>',
 menu:'<path d="M3 5h18M3 12h18M3 19h18"/>',
 search:'<circle cx="10" cy="10" r="7"/><path d="M15 15l7 7"/>',
 check:'<path d="M3 12l6 6L21 5"/>',
 warning:'<path d="M12 2L1 21h22ZM12 8v6M12 17v1"/>',
 logout:'<path d="M10 3H3v18h7M9 12h13M17 7l5 5-5 5"/>',
 gem:'<path d="M6 3h12l5 6-11 13L1 9ZM1 9h22M6 3l6 19 6-19"/>',
 lock:'<rect x="4" y="10" width="16" height="12" rx="2"/><path d="M7 10V6a5 5 0 0 1 10 0v4M12 15v3"/>'
};
for(const [name,body] of Object.entries(icons)) write(`icons/${name}.svg`,svg(24,24,`<g fill="none" stroke="#c7c9cf" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">${body}</g>`));
write('icons/sprite.svg',`<svg xmlns="http://www.w3.org/2000/svg">${Object.entries(icons).map(([n,b])=>`<symbol id="${n}" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">${b}</g></symbol>`).join('')}</svg>`);
write('manifest.json',JSON.stringify({version:1,status:'kit preparatório, não integrado',units:'CSS px; SVG vetorial',surfaces:{title:{file:'surfaces/title-bar.svg',source:[480,40],slice:[14,20,14,20],height:40},frame:{file:'surfaces/container-frame.svg',source:[128,128],slice:20,width:10},junction:{file:'surfaces/title-divider.svg',source:[480,12],slice:[0,16,0,16],height:12},button:{source:[320,48],slice:[14,20,14,20],minHeight:44}},icons:Object.keys(icons)},null,2));
write('kit.css',`@font-face{font-family:Cinzel;src:url(fonts/cinzel.ttf) format('truetype');font-weight:400 900;font-display:swap}@font-face{font-family:'Source Sans 3';src:url(fonts/source-sans-3.ttf) format('truetype');font-weight:200 900;font-display:swap}
:root{--bg:#101114;--panel:#191b20;--text:#ecebee;--muted:#b8bbc3;--ruby:#8f1c39;--silver:#c7c9cf;--focus:#f3becb}*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--text);font:16px/1.6 'Source Sans 3',Arial,sans-serif}main{max-width:1240px;margin:auto;padding:32px 20px}h1,h2,h3{font-family:Cinzel,Georgia,serif;line-height:1.25}h1{font-size:32px}h2{font-size:24px}p{max-width:72ch}.muted{color:var(--muted)}.grid{display:grid;grid-template-columns:260px minmax(0,1fr) 260px;gap:16px}.panel{position:relative;background:var(--panel);border:10px solid transparent;border-image:url(surfaces/container-frame.svg) 20 / 10px stretch;margin-bottom:20px}.panel h3{margin:0;border:solid transparent;border-width:14px 20px;border-image:url(surfaces/title-bar.svg) 14 20 fill stretch;padding:0;font-size:17px;font-weight:600;min-height:40px;display:flex;align-items:center;gap:8px}.junction{height:12px;border:solid transparent;border-width:0 16px;border-image:url(surfaces/title-divider.svg) 0 16 fill stretch}.body{padding:12px 14px}.body p{margin:0 0 14px}.menu-link{display:flex;gap:10px;align-items:center;min-height:44px;color:var(--text);text-decoration:none;border-bottom:1px solid #303239}.menu-link:hover{background:#35202a}.button{color:var(--text);font:600 16px/1.25 Cinzel,Georgia,serif;display:inline-flex;gap:10px;justify-content:center;align-items:center;min-height:48px;min-width:120px;border:solid transparent;border-width:14px 20px;border-image:url(surfaces/button-ruby-default.svg) 14 20 fill stretch;background:transparent;cursor:pointer;text-decoration:none}.button:hover{border-image-source:url(surfaces/button-ruby-hover.svg)}.button:active{border-image-source:url(surfaces/button-ruby-pressed.svg)}.button:disabled{border-image-source:url(surfaces/button-ruby-disabled.svg);color:#b1abb2;cursor:default}.button.silver{border-image-source:url(surfaces/button-silver-default.svg)}.button.silver:hover{border-image-source:url(surfaces/button-silver-hover.svg)}.button.silver:active{border-image-source:url(surfaces/button-silver-pressed.svg)}.button.silver:disabled{border-image-source:url(surfaces/button-silver-disabled.svg)}:focus-visible{outline:2px solid var(--focus);outline-offset:4px}.icon{width:20px;height:20px;flex:none}.buttons{display:flex;flex-wrap:wrap;gap:12px;margin-bottom:24px}.icons{display:grid;grid-template-columns:repeat(auto-fit,minmax(135px,1fr));gap:8px}.icon-sample{padding:12px;border:1px solid #3b3d43;display:flex;align-items:center;gap:10px;font-size:14px}.article-rule{height:24px;background:url(surfaces/article-divider.svg) center/100% 24px no-repeat}table{border-collapse:collapse;width:100%}td,th{padding:10px;border-bottom:1px solid #393b40;text-align:left}.nowrap{white-space:nowrap}@media(max-width:1050px){.grid{grid-template-columns:240px minmax(0,1fr)}.right{grid-column:1/-1;display:grid;grid-template-columns:1fr 1fr;gap:16px}}@media(max-width:700px){.grid{display:block}.right{display:block}main{padding:16px}.panel h3{font-size:16px}}
`);
function icon(n){return `<img class="icon" src="icons/${n}.svg" alt="">`;}
function panel(title,body){return `<section class="panel"><h3>${title}</h3><div class="junction" aria-hidden="true"></div><div class="body">${body}</div></section>`;}
write('preview.html',`<!doctype html><html lang="pt-BR"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>StrackOT — kit Eclipse</title><link rel="stylesheet" href="kit.css"><main><h1>StrackOT · kit Eclipse</h1><p class="muted">Assets originais de interface. Prancha técnica para revisão; não é o site final. A moldura externa, a barra rubi e a junção inferior são três peças independentes.</p><div class="grid"><aside>${panel('Notícias',['Últimas notícias','Changelog','Calendário de eventos'].map((s,i)=>`<a class="menu-link" href="#tipografia">${icon(['news','history','calendar'][i])}${s}</a>`).join(''))}${panel('Conta',`<a class="menu-link" href="#tipografia">${icon('user-plus')}Criar conta</a><a class="menu-link" href="#tipografia">${icon('key')}Recuperar conta</a>`)}${panel('Biblioteca',`<a class="menu-link" href="#tipografia">${icon('book')}Guia para iniciantes</a>`)}</aside><article>${panel('Notícias',`<h2>Uma nova jornada começa</h2><p class="muted">10 de novembro de 2026 · Texto demonstrativo</p><p>Strack, esta composição demonstra o título em Cinzel e o texto em Source Sans 3. As barras preservam seus cantos prateados em diferentes larguras.</p><div class="article-rule" aria-hidden="true"></div><h2>Detalhe da junção</h2><p>Abaixo da faixa rubi há duas linhas metálicas e conectores inclinados. Esse acabamento é independente da borda externa e não se repete entre os links do menu.</p><button class="button">${icon('play')}Jogar agora</button>`)}</article><aside class="right">${panel('Webshop',`<p>${icon('gem')} Strack Coins</p><button class="button">Obter coins</button>`)}${panel('Discord',`<p>Entre na comunidade.</p><button class="button silver">${icon('chat')}Participar</button>`)}</aside></div><h2>Botões · conteúdo variável</h2><div class="buttons"><button class="button">Entrar</button><button class="button">${icon('download')}Baixar client</button><button class="button silver">Recuperar conta</button><button class="button" disabled>Indisponível</button></div><p class="muted">Passe o mouse, pressione ou navegue com Tab para conferir os estados.</p><h2 id="tipografia">Tipografia proposta</h2><table><tr><th>Uso</th><th>Família</th><th>Peso / tamanho</th></tr><tr><td>Títulos de painel</td><td>Cinzel</td><td>600 / 17px</td></tr><tr><td>Artigos</td><td>Cinzel</td><td>600 / 28px</td></tr><tr><td>Botões principais</td><td>Cinzel</td><td>600 / 16px</td></tr><tr><td>Texto e formulários</td><td>Source Sans 3</td><td>400 / 16px</td></tr><tr><td>Menu e botões utilitários</td><td>Source Sans 3</td><td>600 / 15px</td></tr><tr><td>Datas e metadados</td><td>Source Sans 3</td><td>400 / 13px</td></tr></table><h2>Ícones originais · 24 × 24</h2><div class="icons">${Object.keys(icons).map(n=>`<div class="icon-sample">${icon(n)}${n}</div>`).join('')}</div></main></html>`);
console.log(`Kit gerado: ${Object.keys(icons).length} ícones + sprite, 12 superfícies, CSS, manifesto e preview.`);

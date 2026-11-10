// Static source inventory; does not read config.local.php or connect to a DB.
const fs=require('node:fs');
const path=require('node:path');
const repo=path.resolve(__dirname,'../..');
const base=path.join(repo,'crystalserver-myacc');
const walk=dir=>fs.existsSync(dir)?fs.readdirSync(dir,{withFileTypes:true}).flatMap(e=>e.isDirectory()?walk(path.join(dir,e.name)):[path.join(dir,e.name)]):[];
const rel=p=>path.relative(repo,p).replaceAll('\\','/');
function group(file,admin){
 const p=file.replaceAll('\\','/'); const name=path.basename(file,'.php');
 if(admin)return 'F-admin';
 if(/\/account\/|\/lostaccount\//.test(p)||/^(account|accountmanagement|createaccount|lostaccount)$/.test(name))return 'A-conta';
 if(/\/guilds\//.test(p)||name==='guilds')return 'D-guildas-forum';
 if(/\/forum\//.test(p)||name==='forum')return 'D-guildas-forum';
 if(/\/char_bazaar\//.test(p)||/^(createcharacterauction|currentcharactertrades|pastcharactertrades|owncharactertrades|ownbids)$/.test(name))return 'E-bazaar';
 if(/^(payments|donate|pagsegurodonate|pagsegurobuybox|boxes)$/.test(name))return 'C-comercio';
 if(/^(characters|highscores|online|lastkills|records|houses|bans|team|achievements|worlds)$/.test(name))return 'B-comunidade';
 return 'G-conteudo';
}
const sources=[...walk(path.join(base,'system/pages')).filter(f=>f.endsWith('.php')).map(f=>[f,false]),...walk(path.join(base,'admin/pages')).filter(f=>f.endsWith('.php')).map(f=>[f,true])];
const entries=sources.map(([file,admin],index)=>{
 const text=fs.readFileSync(file,'utf8');
 const names=[...text.matchAll(/(?:->(?:render|display)|include)\s*\(\s*['"]([^'"]+\.html\.twig)['"]/g)].map(m=>m[1]);
 return {id:`SRC-${String(index+1).padStart(3,'0')}`,group:group(file,admin),source:rel(file),kind:'controlador-ou-subacao; confirmar renderizacao/rota',templates:[...new Set(names)].map(n=>({name:n,override:fs.existsSync(path.join(base,'templates/tibiacom',n))?'crystalserver-myacc/templates/tibiacom/'+n:null,shared:fs.existsSync(path.join(base,'system/templates',n))?'crystalserver-myacc/system/templates/'+n:null})),inlineHtml:/<\s*(form|table|div|section|input|button)\b/i.test(text),dynamicInclude:/\b(include|require)(_once)?\b/.test(text),status:'a mapear visualmente'};
});
const twig=walk(path.join(base,'system/templates')).filter(f=>f.endsWith('.twig'));
const routes=fs.readFileSync(path.join(base,'index.php'),'utf8').split(/\r?\n/).flatMap((line,i)=>line.trim().startsWith("'/^")?[{source:'crystalserver-myacc/index.php',line:i+1,definition:line.trim()}]:[]);
const result={generated:'2026-11-10',scope:'inspecao estatica; nao e lista de rotas ativas nem auditoria de runtime',summary:{publicSources:entries.filter(e=>e.group!=='F-admin').length,adminSources:entries.filter(e=>e.group==='F-admin').length,sharedTwigFiles:twig.length,libraryContentTwig:twig.filter(f=>rel(f).includes('/templates/library/')).length,inlineHtmlSources:entries.filter(e=>e.inlineHtml).length,explicitAliasDefinitions:routes.length,groups:Object.fromEntries([...new Set(entries.map(e=>e.group))].sort().map(g=>[g,entries.filter(e=>e.group===g).length]))},entries,routes,additionalDiscovery:['paginas e menus personalizados no banco MyAAC','hooks/plugins ativos e formularios injetados','conteudo HTML de noticias armazenadas no banco','destinos de pagamento externos e retornos','endpoints tecnicos sem UI em payments/ e plugins/; nao redesenhar webhooks','templates de email; manter fora do CSS de paginas e revisar somente se necessario']};
fs.writeFileSync(path.join(__dirname,'inventario-telas-eclipse.json'),JSON.stringify(result,null,2)+'\n');
console.log(JSON.stringify(result.summary,null,2));

import fs from 'node:fs';
import path from 'node:path';
const root=process.cwd(), qa=path.join(root,'artifacts/ux-review/qa');
const routes=JSON.parse(fs.readFileSync(path.join(qa,'routes.json'),'utf8'));
const names=new Set(routes.map(r=>r.name));
const walk=d=>fs.readdirSync(d,{withFileTypes:true}).flatMap(e=>e.isDirectory()?walk(path.join(d,e.name)):[path.join(d,e.name)]);
const missing=[];
for(const f of walk(path.join(root,'resources/js')).filter(f=>/\.(vue|js)$/.test(f))){const s=fs.readFileSync(f,'utf8'); for(const m of s.matchAll(/\broute\(\s*['"]([^'"]+)['"]/g)){if(!names.has(m[1]))missing.push({file:path.relative(root,f),line:s.slice(0,m.index).split('\n').length,name:m[1]});}}
fs.writeFileSync(path.join(qa,'navigation-missing-routes.json'),JSON.stringify(missing,null,2)); console.log(JSON.stringify(missing,null,2));

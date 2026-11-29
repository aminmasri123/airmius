import fs from 'node:fs';
import path from 'node:path';
import {createRequire} from 'node:module';
const source='C:/Users/pcc/Documents/Codex/airmius';
const target=process.argv[2];
if(!target || path.resolve(target)===path.resolve(source))throw Error('Separate checkout required');
const require=createRequire(path.join(source,'package.json'));
const {families,onColor}=require(path.join(source,'resources/contrast-colors.cjs'));
const colors=require('tailwindcss/colors');
function walk(d){return fs.readdirSync(d,{withFileTypes:true}).flatMap(e=>e.isDirectory()?walk(path.join(d,e.name)):/\.(vue|js)$/.test(e.name)?[path.join(d,e.name)]:[])}
for(const f of walk(path.join(target,'resources/js'))){let s=fs.readFileSync(f,'utf8'),old=s;
 s=s.replace(new RegExp('(?<![\\w:-])text-('+families.join('|')+')-(?:50|100|200|300|400|500|600|700|800|900|950)(?:/\\d+)?(?![\\w/-])','g'),'text-readable-$1');
 s=s.replace(/(?<=['"])[^'"\r\n]+(?=['"])/g,body=>{
  const m=body.match(/(?:^|\s)bg-([a-z]+)-(\d{2,3})(?:\s|$)/);
  if(m&&families.includes(m[1])&&colors[m[1]][m[2]])body=body.replace(/(?<![\w:-])text-white(?![\w/-])/g,onColor(colors[m[1]][m[2]])==='#000000'?'text-black':'text-white');
  if(/(?:^|\s)bg-air-blue(?:\s|$)/.test(body))body=body.replace(/(?<![\w:-])text-(?:white(?:\/\d+)?|buttonTextPrimary)(?![\w/-])/g,'text-on-accent');
  if(body.includes('hover:bg-air-blue'))body=body.replaceAll('hover:text-white','hover:text-on-accent');
  const hover=body.match(/(?:^|\s)hover:bg-([a-z]+)-(\d{2,3})(?:\s|$)/);
  if(hover&&families.includes(hover[1])&&/(?<![\w:-])text-(?:black|white|slate-950|on-accent)(?![\w/-])/.test(body))body=body.replace(/\bhover:text-(?:black|white|slate-950|on-accent)\b/g,'').trim()+' '+(onColor(colors[hover[1]][hover[2]])==='#000000'?'hover:text-black':'hover:text-white');
  return body;
 });
 const semantics={'air-blue':'accent',success:'emerald',error:'red',danger:'red',warning:'amber',info:'sky','air-green':'emerald','air-orange':'orange',buttonPrimary:'accent'};
 for(const [key,tone] of Object.entries(semantics))s=s.replace(new RegExp('(?<![\\w-])text-'+key+'(?![\\w/-])','g'),'text-readable-'+tone);
 if(s!==old)fs.writeFileSync(f,s);
}
function edit(relative,fn){const f=path.join(target,relative);const old=fs.readFileSync(f,'utf8');const s=fn(old);if(s!==old)fs.writeFileSync(f,s)}
edit('tailwind.config.js',s=>s.replace("import typography from '@tailwindcss/typography';","import typography from '@tailwindcss/typography';\nimport contrastColors from './resources/contrast-colors.cjs';").replace('plugins: [forms, typography]','plugins: [forms, typography, contrastColors.contrastPlugin]'));
const updates={air:{buttonTextPrimary:'#0c1016',buttonTextPrimaryHover:'#0c1016'},sprint:{buttonPrimary:'#047857'},pulse:{buttonPrimary:'#c2410c'},bazaar:{buttonTextPrimary:'#172033',buttonTextPrimaryHover:'#172033'}};
for(const [theme,values] of Object.entries(updates)){
 edit('tailwind.config.js',s=>s.replace(new RegExp('('+theme+': \\{)([\\s\\S]*?)(\\n\\s*\\},)'),(all,start,body,end)=>start+Object.entries(values).reduce((b,[key,value])=>b.replace(new RegExp("("+key+": ')#[0-9a-fA-F]+(')"),'$1'+value+'$2'),body)+end));
 edit('resources/design-tokens.json',s=>s.replace(new RegExp('("'+theme+'": \\{)([\\s\\S]*?)(\\n\\s*\\})'),(all,start,body,end)=>start+Object.entries(values).reduce((b,[key,value])=>b.replace(new RegExp('("'+key+'": ")#[0-9a-fA-F]+(")'),'$1'+value+'$2'),body)+end));
}
for(const f of ['TrainingAiPlanModal.vue','TrainingPlanCreateModal.vue'])edit('resources/js/Components/Training/'+f,s=>s.replaceAll("? 'text-white/80'","? 'text-on-accent'"));
edit('resources/js/Pages/Auth/Dashboard/Training/LogCreate.vue',s=>s.replace(':class="trainingTypeTheme(type.key).icon"',':class="form.training_type === type.key ? \'bg-black/10 text-inherit\' : trainingTypeTheme(type.key).icon"'));
edit('resources/js/Pages/Guest/Sponsors.vue',s=>s.replace('class="relative flex min-h-[32rem] max-w-3xl','class="contrast-dark relative flex min-h-[32rem] max-w-3xl'));
edit('resources/js/Pages/Auth/Dashboard/SponsorWorkspace/Index.vue',s=>s.replaceAll('text-[10px]','text-xs'));
edit('resources/js/Pages/Auth/Dashboard/ClubMemberships/Index.vue',s=>s.replace('class="mt-5 grid grid-cols-6 gap-2"','class="mt-5 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6"').replace('class="group text-left"','class="group min-h-11 rounded-lg p-2 text-left"\n                                :aria-current="index === rulesWizardStep ? \'step\' : undefined"').replace('class="mt-2 hidden text-xs font-semibold text-secondary sm:block"','class="mt-2 break-words text-xs font-semibold text-secondary"'));
edit('resources/js/Pages/Auth/Dashboard/SportMap/Index.vue',s=>s.replace('absolute -right-2 -top-2 flex h-5 w-5 items-center justify-center rounded-full border border-card bg-red-500 text-[10px] leading-none text-black shadow hover:bg-red-600 hover:text-white','absolute -right-8 -top-8 z-10 flex h-11 w-11 items-center justify-center rounded-full border border-card bg-red-700 text-base leading-none text-white shadow hover:bg-red-800'));
for(const f of ['resources/contrast-colors.cjs','tests/Frontend/airThemeContrast.test.mjs','tests/Frontend/themeButtonContrast.test.mjs','tests/Frontend/contextualContrast.test.mjs']){fs.mkdirSync(path.dirname(path.join(target,f)),{recursive:true});fs.copyFileSync(path.join(source,f),path.join(target,f))}
console.log('Contrast-only source migration prepared on remote baseline.');

import fs from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';
import {fileURLToPath} from 'node:url';
const directory=fileURLToPath(new URL('.',import.meta.url));
const pairs=[
 ['Web Air: weißer Buttontext','#ffffff','#0ea5e9',4.5],
 ['Web Air: weißer Hovertext','#ffffff','#0284c7',4.5],
 ['Empfehlung Air: dunkler Buttontext','#102033','#0ea5e9',4.5],
 ['Flutter Air: berechnetes Schwarz','#000000','#0ea5e9',4.5],
 ['Vital: Buttontext','#151515','#6cc63a',4.5],
 ['Vital: Fließtext','#262827','#ffffff',4.5],
 ['Vital: Sekundärtext','#5d625f','#ffffff',4.5],
 ['Vital: Sekundärtext auf Seitenfläche','#5d625f','#f6f8f5',4.5],
 ['Vital: Sekundärtext auf weicher Fläche','#5d625f','#ededed',4.5],
 ['Air: Fließtext','#102033','#ffffff',4.5],
 ['Air: Sekundärtext','#5d6b7e','#ffffff',4.5],
 ['Air: Sekundärtext auf weicher Fläche','#5d6b7e','#eaf4fb',4.5],
 ['Priorität: Text','#806000','#fffaf0',4.5],
 ['Air: Fokusring auf Weiß','#0369a1','#ffffff',3],
 ['Vital: Kontrollrand auf Grün','#262827','#6cc63a',3],
 ['Air: Kontrollrand auf Blau','#102033','#0ea5e9',3],
 ['Air: dekorativer Rand auf Weiß','#d7e4ef','#ffffff',3],
 ['Vital: dekorativer Rand auf Weiß','#d7ded7','#ffffff',3],
];
function luminance(hex){const rgb=hex.slice(1).match(/../g).map(c=>parseInt(c,16)/255).map(c=>c<=.04045?c/12.92:((c+.055)/1.055)**2.4);return rgb[0]*.2126+rgb[1]*.7152+rgb[2]*.0722;}
const contrasts=pairs.map(([label,foreground,background,threshold])=>{const a=luminance(foreground),b=luminance(background);const ratio=(Math.max(a,b)+.05)/(Math.min(a,b)+.05);return {label,foreground,background,ratio,threshold,pass:ratio>=threshold}});
const html=fs.readFileSync(directory+'index.html','utf8');
const script=html.match(/<script>([\s\S]*?)<\/script>/)[1];new vm.Script(script);
const ids=[...html.matchAll(/\bid="([^"]+)"/g)].map(m=>m[1]);assert.equal(new Set(ids).size,ids.length);
for(const match of html.matchAll(/href="#([^"]+)"/g))assert(ids.includes(match[1]),'Missing anchor '+match[1]);
assert(fs.existsSync(directory+'airmius-logo.png'));assert(!/fetch\(|XMLHttpRequest|https?:\/\//.test(html));
const report={checks:['JavaScript syntax valid','Unique HTML IDs','Internal anchors resolve','Local logo exists','No remote resources or network calls'],contrasts,browser:'Not run: initial browser inventory was empty. On follow-up an in-app browser was available, but its security policy rejected the local file: URL. No alternate browser path was attempted after rejection. No rendered viewport or screen-reader verification.'};
fs.writeFileSync(directory+'verification.json',JSON.stringify(report,null,2)+'\n');
console.log(contrasts.map(p=>`${p.label}: ${p.ratio.toFixed(3)}:1 (${p.pass?'pass':'fail'} >= ${p.threshold})`).join('\n'));console.log(report.checks.join('\n'));


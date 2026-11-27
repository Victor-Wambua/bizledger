import fs from 'fs';
const css=fs.readFileSync(process.argv[2],'utf8');
const blocks=[...css.matchAll(/(:root(?::not\(\[data-theme="light"\]\))?|:root\[data-theme="dark"\])\{([^}]*)\}/g)];
const parse=b=>Object.fromEntries([...b.matchAll(/--([\w-]+):([^;]+);/g)].map(m=>[m[1],m[2].trim()]));
const dk=blocks.find(b=>b[1]===':root[data-theme="dark"]');
fs.writeFileSync(process.argv[3],JSON.stringify({light:parse(blocks[0][2]),dark:parse(dk[2])},null,2));

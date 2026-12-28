// Every thing of a version must have a whole picture. The game's files are not ours to keep here: the packs are made
// from the game's own file on the stand (tests/run.sh says how) and lie outside of this folder.
//   node tests/pictures.mjs <folder with <version>.bin.gz>
import { readdirSync, readFileSync } from 'node:fs';
import { gunzipSync } from 'node:zlib';
import { draw } from '../src/game/draw.ts';
import { oldThings } from '../src/game/old.ts';
import { open } from '../src/game/pack.ts';

const folder = process.argv[2];
const packs = folder ? readdirSync(folder).filter((name) => name.endsWith('.bin.gz')) : [];
if (!packs.length) {
    console.error('No packs: nothing was tried.');
    process.exit(1);
}
let wrong = 0;
for (const name of packs.sort()) {
    const missed = new Set();
    const pack = open(new Uint8Array(gunzipSync(readFileSync(`${folder}/${name}`))));
    const texture = pack.texture;
    // What lies under entity/ is looked for in the places of several versions, one after the other.
    pack.texture = (one) => { const found = texture(one); if (!found && !one.startsWith('entity/')) missed.add(one); return found; };
    // The game has no picture for air either.
    const things = (pack.old ? oldThings(pack) : pack.things.map((id) => ({ id }))).filter((one) => !/(^|:)air$/.test(one.id));
    const none = [];
    const part = [];
    for (const thing of things) {
        missed.clear();
        const picture = draw(pack, thing, 32);
        if (!picture?.at.some((n, at) => at % 4 === 3 && n > 0)) none.push(thing.id);
        else if (missed.size) part.push(`${thing.id} (${[...missed].join(', ')})`);
    }
    wrong += none.length + part.length;
    console.log(`${none.length + part.length ? 'WRONG' : 'right'}  ${name.replace('.bin.gz', '')}: ${things.length - none.length - part.length} of ${things.length}${none.length ? `; none: ${none.join(' ')}` : ''}${part.length ? `; a part is missing: ${part.join('; ')}` : ''}`);
}
process.exit(wrong ? 1 : 0);

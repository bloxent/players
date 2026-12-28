<?php

// Fetching the game's pictures from a pretended Mojang: right, wrong, cut, hostile, away. php pictures.php on a panel; what the panel keeps is put
// aside and comes back. Nothing of the game is used: the jar is made here. Whether all things of a version can be drawn says pictures.mjs.
declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Players\Game;
use Players\Pictures\Fetch;
use Players\Pictures\Jar;
use Players\Pictures\Look;
use Players\Pictures\Png;
use Players\Pictures\Store;
use Psr\Http\Message\RequestInterface;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\Server;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
// The files next to this test, not what the panel has installed.
spl_autoload_register(function (string $class): void {
    str_starts_with($class, 'Players\\') && is_file($file = dirname(__DIR__).'/php/'.strtr(substr($class, 8), '\\', '/').'.php') && require $file;
}, prepend: true);

// The shop's hostile jars are made here, in one piece.
ini_set('memory_limit', '768M');
$wrong = $asked = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ", json_encode($want, JSON_UNESCAPED_UNICODE), ', got ', json_encode($got, JSON_UNESCAPED_UNICODE), "\n";
    }
};
// The shop: answers with what lies in its folder, in the mood that stands there.
$shop = sys_get_temp_dir().'/plrs-shop-'.getmypid();
mkdir($shop);
file_put_contents("$shop/router.php", <<<'SHOP'
<?php
$path = $_SERVER['REQUEST_URI'];
$mood = (string) @file_get_contents(__DIR__.'/mood');
file_put_contents(__DIR__.'/log', $path.' '.($_SERVER['HTTP_RANGE'] ?? '')."\n", FILE_APPEND);
$file = __DIR__.'/goods/'.basename($path);
if ($mood === 'down') { http_response_code(503); echo 'no'; return true; }
if ($mood === 'sends on') { header('Location: http://127.0.0.1:1/other', true, 302); return true; }
if (! is_file($file)) { http_response_code(404); return true; }
$all = file_get_contents($file);
if (! str_ends_with($path, '.jar')) { echo $all; return true; }
if ($mood === 'too much') { header('Content-Type: application/octet-stream'); for ($n = 0; $n < 400; $n++) { echo str_repeat('x', 65536); flush(); } return true; }
$from = 0;
if ($mood !== 'no parts' && preg_match('/^bytes=(\d+)-$/', $_SERVER['HTTP_RANGE'] ?? '', $part)) { $from = (int) $part[1]; http_response_code(206); header("Content-Range: bytes $from-".(strlen($all) - 1).'/'.strlen($all)); }
header('Content-Length: '.(strlen($all) - $from));
if ($mood === 'cut') { echo substr($all, $from, intdiv(strlen($all), 3)); flush(); exit; }
echo substr($all, $from);
return true;
SHOP);
mkdir("$shop/goods");
$port = 20000 + getmypid() % 20000;
$process = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$shop/router.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
for ($n = 0; $n < 50 && ! @fsockopen('127.0.0.1', $port); $n++) {
    usleep(100_000);
}
// Every address is looked at and checked as always; only the last step leads here instead of to Mojang.
$hosts = [];
Http::globalRequestMiddleware(function (RequestInterface $request) use ($port, &$hosts): RequestInterface {
    $hosts[] = $request->getUri()->getHost();

    return $request->withUri($request->getUri()->withScheme('http')->withHost('127.0.0.1')->withPort($port));
});
// A queue that is only pretended never says that a job is done.
$done = fn () => (new Illuminate\Bus\UniqueLock(Cache::store()))->release(new Fetch(''));
$mood = fn (string $mood) => file_put_contents("$shop/mood", $mood);
$log = function () use ($shop): array { $all = @file("$shop/log", FILE_IGNORE_NEW_LINES) ?: []; @unlink("$shop/log"); return $all; };

$png = function (array $colour): string {
    $picture = imagecreatetruecolor(16, 16);
    imagefill($picture, 0, 0, (int) imagecolorallocate($picture, ...$colour));
    ob_start();
    imagepng($picture);

    return (string) ob_get_clean();
};
$jar = function (array $more = []) use ($shop, $png): string {
    $zip = new ZipArchive;
    $zip->open("$shop/new.zip", ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($more + [
        'version.json' => '{"id":"26.4.1","world_version":5141}',
        'assets/minecraft/items/pebble.json' => '{"model":{"type":"minecraft:model","model":"minecraft:item/pebble"}}',
        'assets/minecraft/models/item/generated.json' => '{"parent":"builtin/generated"}',
        'assets/minecraft/models/item/pebble.json' => '{"parent":"minecraft:item/generated","textures":{"layer0":"minecraft:item/pebble"}}',
        'assets/minecraft/textures/item/pebble.png' => $png([200, 10, 10]),
        // As large as a real one is not, but enough to be cut in the middle.
        'data/filler' => random_bytes(300_000),
    ] as $name => $text) {
        $zip->addFromString($name, $text);
    }
    $zip->close();

    return (string) file_get_contents("$shop/new.zip");
};
/** Puts a version up. @param array<string, mixed> $lies */
$offer = function (string $version, string $jar, array $lies = [], ?string $about = null) use ($shop): void {
    $sum = $lies['sha1'] ?? sha1($jar);
    file_put_contents("$shop/goods/client.jar", $jar);
    $text = $about ?? json_encode(['downloads' => ['client' => ['url' => $lies['url'] ?? 'https://piston-data.mojang.com/v1/objects/x/client.jar', 'sha1' => $sum, 'size' => $lies['size'] ?? strlen($jar)]]]);
    file_put_contents("$shop/goods/$version.json", $text);
    file_put_contents("$shop/goods/version_manifest_v2.json", json_encode(['latest' => ['release' => $version], 'versions' => [
        ['id' => $version, 'type' => 'release', 'url' => $lies['about'] ?? "https://piston-meta.mojang.com/v1/packages/x/$version.json", 'sha1' => $lies['sum'] ?? sha1($text)],
        ['id' => '../../evil', 'type' => 'release', 'url' => 'https://piston-meta.mojang.com/v1/packages/x/evil.json', 'sha1' => sha1('')],
    ]]));
};

$folder = Store::folder();
$aside = "$folder-aside-".getmypid();
is_dir($folder) && rename($folder, $aside);
$settings = Extensions::settings('players');
$before = $settings->get('pictures');
$settings->setMany(['pictures' => true]);
$server = new Server;
$server->forceFill(['uuid' => (string) Str::uuid()]);
$one = "players:$server->uuid";
$says = function (string $kind, ?string $name, bool $agreed) use ($one, $server): Game {
    Cache::put("$one:game", [$kind, [], null, false], 60);
    Cache::put("$one:begin", ['modern' => true, 'spawn' => null, 'version' => 5141, 'name' => $name, 'worlds' => [], 'border' => null, 'fly' => false], 600);
    Cache::put("$one:eula", $agreed, 600);

    return Game::of($server);
};
$fresh = function () use ($folder): void {
    foreach (glob("$folder/*") ?: [] as $file) {
        unlink($file);
    }
    foreach (['', '26.4.1', '26.5'] as $wish) {
        Cache::forget("players:pictures:stop:$wish");
    }
};
$kept = fn (): array => array_map(basename(...), glob("$folder/*") ?: []);
$fetch = function (string $wish = '26.4.1', float $seconds = 30): void { Store::fetch($wish, microtime(true) + $seconds); };
$ready = ['state' => 'ready', 'version' => '26.4.1', 'format' => Jar::FORMAT];
$file = '26.4.1.'.Jar::FORMAT.'.gz';

try {
    Queue::fake();
    $done();
    $fresh();
    $game = $says('java', '26.4.1', true);
    $good = $jar();

    // Nothing is asked while nobody looks, and never in the question of a page.
    $is('waits', ['state' => 'waiting'], Store::state($server, $game));
    Store::state($server, $game);
    $is('two people look: one job', 1, Queue::pushed(Fetch::class)->count());
    $is('and nothing was asked for the page', [], $log());
    $job = Queue::pushed(Fetch::class)->first();
    $is('the job ends before the queue would give it out again', true, $job->timeout < 90 && $job->tries === 1);

    $mood('');
    $offer('26.4.1', $good);
    $fetch();
    $is('fetched', $ready, Store::state($server, $game));
    $is('only what is needed is kept', [$file, 'versions.json'], $kept());
    $is('three questions', ['/mc/game/version_manifest_v2.json ', '/v1/packages/x/26.4.1.json ', '/v1/objects/x/client.jar '], $log());
    $is('of Mojang alone', ['piston-meta.mojang.com', 'piston-meta.mojang.com', 'piston-data.mojang.com'], $hosts);
    $is('the pack is for this version', "$folder/$file", Store::pack($server, $game, '26.4.1'));
    $is('and no other', [null, null], [Store::pack($server, $game, '1.12.2'), Store::pack($server, $game, '../26.4.1')]);
    $raw = (string) gzdecode((string) file_get_contents("$folder/$file"));
    $head = json_decode(substr($raw, 8, unpack('V', $raw, 4)[1]), true);
    $is('the thing is in it', ['PLRP', ['pebble'], 5141], [substr($raw, 0, 4), $head['things'], $head['data']]);
    $is('and its picture', "\xc8\x0a\x0a\xff", substr($raw, 8 + unpack('V', $raw, 4)[1], 4));
    $fetch();
    $is('once for the whole panel', [], $log());

    $fresh();
    $lock = Cache::lock('players:pictures', 20);
    $lock->get();
    $fetch();
    $is('while another worker is at it, nobody asks', [[], []], [$log(), $kept()]);
    $lock->release();

    // What is not as it should be is thrown away.
    foreach ([
        'wrong sum' => [$good, ['sha1' => sha1('other')], ''],
        'broken jar' => [random_bytes(5000), [], ''],
        'more than was said' => [$good, ['size' => 200_000], 'no parts'],
        'far more than was said' => [$good, [], 'too much'],
        'too large from the start' => [$good, ['size' => 500_000_000], ''],
        'no size' => [$good, ['size' => 'much'], ''],
        'a jar at another host' => [$good, ['url' => 'https://example.com/client.jar'], ''],
        'a jar without https' => [$good, ['url' => 'http://piston-data.mojang.com/client.jar'], ''],
        'a host that only looks so' => [$good, ['url' => 'https://piston-data.mojang.com.example.com/client.jar'], ''],
        'a jar with a name in the address' => [$good, ['url' => 'https://piston-data.mojang.com@example.com/client.jar'], ''],
        'the list of a version has another sum' => [$good, ['sum' => sha1('other')], ''],
        'the list of a version at another host' => [$good, ['about' => 'https://example.com/26.4.1.json'], ''],
        'a jar with nothing of the game' => [(function () use ($shop): string { $zip = new ZipArchive; $zip->open("$shop/new.zip", ZipArchive::CREATE | ZipArchive::OVERWRITE); $zip->addFromString('readme.txt', 'x'); $zip->close(); return (string) file_get_contents("$shop/new.zip"); })(), [], ''],
    ] as $what => [$body, $lies, $how]) {
        $fresh();
        $hosts = [];
        $mood($how);
        $offer('26.4.1', $body, $lies);
        $fetch();
        $is($what, [['state' => 'off', 'why' => 'broken'], ['versions.json']], [Store::state($server, $game), $kept()]);
        $is("$what: only Mojang was asked", [], array_values(array_diff($hosts, ['piston-meta.mojang.com', 'piston-data.mojang.com'])));
        $log();
        $fetch();
        $is("$what: not asked again at once", [], $log());
    }

    // Names in the jar lead nowhere: nothing in it is ever unpacked, and names that are not the game's are not read.
    $fresh();
    $mood('');
    $evil = "$folder/../plrs-evil";
    $offer('26.4.1', $jar(['../../../../plrs-evil' => 'x', '/tmp/plrs-evil' => 'x', 'assets/minecraft/items/../../../plrs-evil.json' => '{}', 'assets\\minecraft\\items\\plrs-evil.json' => '{}',
        'assets/minecraft/items/round.json' => '{"model":{"type":"minecraft:model","model":"minecraft:item/round"}}', 'assets/minecraft/models/item/round.json' => '{"parent":"minecraft:item/round"}',
        'assets/minecraft/items/away.json' => '{"model":{"type":"minecraft:model","model":"../../../../etc/passwd"}}', 'assets/minecraft/textures/item/huge.png' => str_repeat("\0", 9_000_000),
        'assets/minecraft/items/huge.json' => '{"model":{"type":"minecraft:model","model":"minecraft:item/huge"}}', 'assets/minecraft/models/item/huge.json' => '{"parent":"minecraft:item/generated","textures":{"layer0":"minecraft:item/huge"}}',
        'assets/minecraft/items/deep.json' => str_repeat('{"model":', 200).'1'.str_repeat('}', 200)]));
    $fetch();
    $is('evil names: the rest is still there', $ready, Store::state($server, $game));
    $is('and nothing lies elsewhere', [false, false, [$file, 'versions.json']], [file_exists($evil), file_exists('/tmp/plrs-evil'), $kept()]);
    $raw = (string) gzdecode((string) file_get_contents("$folder/$file"));
    $is('no evil name is in it', false, str_contains($raw, 'plrs-evil'));
    // One file that says it is far larger than all of the game together.
    $fresh();
    $bomb = [];
    for ($n = 0; $n < 40; $n++) {
        $bomb["assets/minecraft/items/b$n.json"] = '{"model":{"type":"minecraft:model","model":"minecraft:item/pebble"},"x":"'.str_repeat('0', 2_900_000).'"}';
    }
    $offer('26.4.1', $jar($bomb));
    unset($bomb);
    $fetch();
    $is('a jar that unpacks to far too much', 'broken', Store::state($server, $game)['why'] ?? null);

    // A line that breaks: what came stays and is gone on with.
    $offer('26.4.1', $good);
    $fresh();
    $log();
    $mood('cut');
    $fetch();
    $part = sha1($good).'.part';
    $is('cut: waits', [['state' => 'waiting'], intdiv(strlen($good), 3)], [Store::state($server, $game), filesize("$folder/$part")]);
    $mood('');
    $fetch();
    $is('and goes on where it was', [$ready, true], [Store::state($server, $game), str_contains(implode(' ', $log()), 'bytes='.intdiv(strlen($good), 3).'-')]);
    $fresh();
    file_put_contents("$folder/$part", substr($good, 0, 1000));
    $mood('no parts');
    $fetch();
    $is('a shop that only gives all: from the beginning', $ready, Store::state($server, $game));
    $fresh();
    file_put_contents("$folder/$part", $good.'more');
    $fetch();
    $is('a part that is too long is thrown away', $ready, Store::state($server, $game));
    $fresh();
    $fetch('26.4.1', 1);
    $is('no time left: the next one goes on', ['state' => 'waiting'], Store::state($server, $game));

    foreach (['down', 'sends on'] as $how) {
        $fresh();
        $mood($how);
        $fetch();
        $is("shop $how", [['state' => 'off', 'why' => 'away'], []], [Store::state($server, $game), $kept()]);
        $log();
        $fetch();
        $is("shop $how: not asked again at once", [], $log());
        Cache::forget('players:pictures:stop:26.4.1');
        $is("shop $how: later again", 'waiting', Store::state($server, $game)['state']);
    }
    $mood('');

    // Whose version it is.
    $fresh();
    $fetch();
    $is('Bedrock: the newest', $ready, Store::state($server, $says('bedrock', null, true)));
    $is('a version Mojang does not know: the newest', $ready, Store::state($server, $says('java', '26.5', true)));
    $is('a name that is none', $ready, Store::state($server, $says('java', '../../x', true)));

    // Who has not agreed, or does not want it.
    $fresh();
    $log();
    Queue::fake();
    $done();
    $is('no EULA', ['state' => 'off', 'why' => 'eula'], Store::state($server, $says('java', '26.4.1', false)));
    $game = $says('java', '26.4.1', true);
    $fetch();
    $log();
    $settings->setMany(['pictures' => false]);
    $is('switched off', [['state' => 'off', 'why' => 'switched'], null], [Store::state($server, $game), Store::pack($server, $game, '26.4.1')]);
    $fetch('');
    $is('switched off: a job that was already on its way asks nothing', [], $log());
    Store::tidy();
    $is('switched off: what was kept goes', [], $kept());
    $settings->setMany(['pictures' => true]);
    $is('nobody was put to work', 0, Queue::pushed(Fetch::class)->count());

    // What nobody uses any more.
    $fresh();
    $fetch();
    touch("$folder/$file", time() - 86_400 * 20);
    Store::state($server, $game);
    clearstatcache();
    $is('looked at: counts from today', true, filemtime("$folder/$file") > time() - 60);
    touch("$folder/$file", time() - 86_400 * 31);
    file_put_contents("$folder/x.part", 'x');
    touch("$folder/x.part", time() - 90_000);
    file_put_contents("$folder/1.8.9.0.gz", 'x');
    Store::tidy();
    $is('after a month it goes, with old parts and old forms', ['versions.json'], $kept());

    // Reading pictures without the PHP extension GD, in every form the format knows.
    foreach ([[8, 6], [8, 2], [8, 3], [4, 3], [1, 3], [2, 0], [8, 0], [16, 6]] as [$depth, $kind]) {
        $step = [0 => 1, 2 => 3, 3 => 1, 4 => 2, 6 => 4][$kind];
        $line = str_repeat("\xff", (int) ceil(5 * $step * $depth / 8));
        $colours = str_repeat("\x01\x02\x03", 255)."\xff\xff\xff";
        $chunk = fn (string $name, string $text): string => pack('N', strlen($text)).$name.$text.pack('N', crc32($name.$text));
        $made = "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 5, 3, $depth, $kind, 0, 0, 0)).($kind === 3 ? $chunk('PLTE', substr($colours, -3 * (1 << $depth))) : '').$chunk('IDAT', gzcompress(str_repeat("\0$line", 3))).$chunk('IEND', '');
        // The game has none of sixteen bits.
        $is("PNG of $depth bits, kind $kind", $depth === 16 ? null : [5, 3, str_repeat("\xff", 60)], Png::read($made));
    }
    foreach (['', 'x', substr($png([1, 2, 3]), 0, 60), "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NNCCCCC', 60000, 60000, 8, 6, 0, 0, 0).'xxxx'] as $n => $text) {
        $is("no picture $n", null, Png::read($text));
    }

    // What of a thing changes how it looks; strange values are left out.
    $is('nothing to say', [], Look::of(['id' => 'minecraft:stone', 'count' => 1]));
    $is('strange values', true, is_array(Look::of(['id' => 'minecraft:shield', 'components' => ['minecraft:dyed_color' => 'x', 'minecraft:banner_patterns' => [['pattern' => [], 'color' => 5]], 'minecraft:potion_contents' => ['potion' => str_repeat('x', 9000)], 'minecraft:trim' => 7, 'minecraft:profile' => [[[]]]]])));
} catch (Throwable $problem) {
    $wrong++;
    echo 'WRONG fell over: ', $problem->getMessage(), ' ', basename($problem->getFile()), ':', $problem->getLine(), "\n";
} finally {
    proc_terminate($process);
    $done();
    $settings->setMany(['pictures' => $before]);
    $fresh();
    @rmdir($folder);
    is_dir($aside) && rename($aside, $folder);
    foreach (['game', 'begin', 'eula'] as $what) {
        Cache::forget("$one:$what");
    }
    foreach ([...glob("$shop/goods/*") ?: [], ...glob("$shop/*") ?: []] as $left) {
        is_file($left) && unlink($left);
    }
    @rmdir("$shop/goods");
    @rmdir($shop);
}
echo $wrong ? "$wrong of $asked wrong\n" : "$asked right\n";
exit($wrong ? 1 : 0);

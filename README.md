# Players

See and look after the people on a game server: who is on, who was there, and who may join. Minecraft Java and Bedrock in full, and 19 more games as far as each allows.

Made by [Zrzur](https://zrzur.com), part of [Bloxent](https://github.com/bloxent): extensions and a new look for Pterodactyl v2.

![The Players page of a Minecraft server: who is on and everybody who was there](art/page.webp)

## What you get

A page **Players** in the menu of each server of a supported game. Other servers do not show it. The rest of this list is Minecraft (Java and Bedrock).

- **Who is on now.** The panel asks the way a game client does for its server list. When that gives no names, it asks the console with `list`, and when that does not answer either, it reads the log. The page says which of the three it was.
- **Everybody who was ever there**, from the server's own files: names it remembers, whitelist, operators, bans and the saved file of each person. With search, filters and the time they were last seen.
- **A control desk for each person** on Minecraft Java: hearts, food and experience as they are this moment, the inventory as the grid the game shows, and buttons that act on them. More below.
- **A person's page**: face, name, id, first and last visit, health, food, level, game mode, place, last death, time played and other statistics, the last visits, and what they wear, carry and keep in the ender chest, with enchantments and the contents of boxes.
- **Doing something**: message, kick, ban and unban with a reason, whitelist, operators, game mode, heal, damage, feed, make hungry, kill, give and take experience, give things, empty the inventory.
- **A teleport**: to a place in any world the server has, to somebody, back to where they last died, or to the spawn.
- **An inventory viewer and editor**: the pack, the hot bar, what they wear, the off hand and the ender chest. Take a thing away, change its number, or put something into an empty place.
- **Boxes and bundles, opened**: press a shulker box or a bundle and see its places as in the game. Take something out, put something in, change a number, or move a thing between box, pack and ender chest. More below.
- **Moving things**: drag a thing to another place with the mouse, or press it and choose "Move". Two things swap places.
- **Effects**: which ones somebody has, how strong and for how long. Give any effect of their version, take one away or all.
- **Advancements**: what somebody reached and when. Give one, take one back, or all.
- **The map around somebody**, with the extension [Worlds](https://github.com/bloxent/worlds), and **their skin** as a figure to turn.
- **Banned addresses**: a list of its own with its own right, also with an end.
- **Begin anew**: wipe what one person has in the world. A copy is kept and can be brought back.
- **Who came how often**: visits, days and time of each person in the last days.
- **The hours of the week**: when your server is full and when it is quiet, for each weekday and hour, out of its own logs. A good way to find the hour for a restart.
- **How many are on**, above the console and in the list of your servers.
- **Statistics**: time played, people killed, deaths, and four lists with search: ways gone, blocks broken, things used, creatures killed.
- **Comings and goings**: a day at a glance, with a line for each person.

While the server runs, everything is done by commands, and you see what the server answered. While it is off, whitelist, operators, bans and the whitelist switch are changed in its files.

## Every feature in pictures

### See who is on and who was there

Search, filter and sort. The page says where its list of who is on comes from.

![Three people on the server and everybody who was there before](art/page.webp)

### Look at one person

Health, place, statistics, last visits and what they wear and carry.

![The page of Benno with condition, statistics and inventory](art/person.webp)

### Teleport to a place

Choose one of the worlds the server really has. The place they are at is filled in, and numbers outside the world are refused before anything is sent.

![Dialog to teleport Benno to a place in a chosen world](art/teleport.webp)

### See and change the inventory

Everything looks as it does in the game: the same pictures, the same blocks at the same angle, the numbers, the bar of wear and the shimmer of enchantments. Point at a place, or go there with the arrow keys, to read what lies in it. Click it to take it away, change the number, or put something in.

![The inventory of Benno with the game's own pictures](art/inventory.webp)

![Beside the inventory stands what the sword under the mouse is](art/details.webp)

![Dialog to take away a thing or change its number](art/item.webp)

### Change what is in a box

Press a shulker box or a bundle. Its places open like in the game, and each thing in it can be pressed like one in the pack: take it away, change its number, or press "Move" and then the place where it should go. Drop something on a box, and the page asks where in it. A bundle takes what the game lets it take, and no box goes into another one, as in the game.

![A shulker box with its 27 places and what the shovel in it is](art/box.webp)

![Where in the bundle the ender pearls should go](art/bundle.webp)

The panel never writes over a box it has not just read. It builds the changed box beside the old one, compares both, and only then puts it in its place. If the person took something out in the same moment, nothing is changed and the page says so. For this it uses an invisible armour stand high above the person and a storage named `blx:box`; both are gone a moment later. If the server stops in just that moment, the next change takes them away.

**How far this was tried.** On a real Paper server, version 1.21.8, with a small program of ours in the place of a player: it joins, stands there and comes back when it is thrown out. A named sword went into a box, out of it and from box to box while something else happened before each single step: the sword or the box was moved, the goal was taken, the person died or was thrown out. Twelve times four orders for the same sword came at once, and eight times the server was stopped or killed in the middle. The sword was counted after each of these 151 tries and was there exactly once. **What nobody has tried yet is a real player**, with the real game and an account, who has the box open or a thing at the mouse in just that moment. Try it once with something you can spare.

### Choose a thing by its picture

Give something, or put it into an empty place: all things of the server's version are there to choose from, found by any part of their name. An id from a mod can be typed as before.

![Dialog to give Benno something, with the pictures of the things to choose from](art/give.webp)

### Move things

Drag a thing with the mouse. On a touch screen press it, choose "Move" and press the new place.

![A sword on its way to another place in the inventory](art/move.webp)

### Give an effect

Choose the effect, its strength and how long it lasts.

![Dialog to give Benno an effect](art/effect.webp)

### See and change advancements

Everything the game has, by its groups, with the day it was reached.

![The advancements of Benno](art/advancements.webp)

### See the world around somebody

Needs the extension Worlds, which reads and draws the world.

![A map with the place of Benno and where they last died](art/map.webp)

### Turn the skin

Of everybody with a real account. The skin in this picture is our own drawing.

![The skin of a person as a figure](art/skin.webp)

### Ban an address

![The list of banned addresses](art/addresses.webp)

### See who came how often

![People with their visits, days and time](art/often.webp)

Above them stand the hours of the week, out of the server's own logs: when it is full, and when it is quiet enough for a restart. Point at an hour to read how many were on.

![The hours of the week as a table of colour, with the fullest and the quietest hour in words](art/week.webp)

### See who is on above the console

![The console of a server with the number of people on it](art/console.webp)

### Give and take experience

Levels or points, to give or to take.

![Dialog to change the experience of Benno](art/experience.webp)

### Read the statistics

The first ones of each list, and all of them with search.

![Statistics of Benno with four lists](art/statistics.webp)

### Add a person

Put somebody on the whitelist, make them an operator or ban them, also if they were never there.

![Dialog to add a person by name](art/add.webp)

### Send a message

A message appears in the chat of this person only.

![Dialog with a message to Benno](art/message.webp)

### Ban with a reason

The page asks before it bans.

![Dialog that asks before banning Benno](art/ban.webp)

### Read a day

Who came and went on one day, with a line for each person.

![A day with the times of three people](art/day.webp)

### The game's pictures

They belong to Mojang, so none of them is in this extension. The panel takes them from the game's own file, which Mojang hands out on its servers:

- **Only for servers that have accepted Mojang's EULA**: `eula.txt` with `eula=true`, which is there on every Java server that has ever run. A Bedrock server must have started once.
- **Once for each version, for the whole panel**, in the queue. It took 6 to 8 seconds here; until then the places stay empty, their names can be read, and the page changes by itself. Size and checksum are compared.
- **Little is kept**: 170 to 420 KB for a version, in `storage/app/players-pictures`. The game's file itself (10 to 40 MB) is deleted at once. A version nobody looked at for 30 days goes too.
- **Only signed-in people who may see the page** get them.
- The version is the one the saved world says. Before Minecraft 1.9 a world did not say it; those get the pictures of 1.8.9. Bedrock servers, and versions Mojang does not list, are shown with the pictures of the newest version.
- The owner can switch it off ("Pictures of the game"). Then, and while Mojang cannot be reached, the page shows drawn signs of our own and says why.

The browser draws them from the game's models. All things of five versions were drawn and looked at: 1.8.9 (512), 1.12.2 (615), 1.20.4 (1311), 1.21.4 (1384) and 26.4.1 (1685). For seven more, 1.9.4, 1.13.2, 1.16.5, 1.18.2, 1.20.6, 1.21.5 and 1.21.10, a test found a whole picture for every thing.

What is different from the game:

- Things from mods, and the pictures of resource packs, are not read. The files of mods are too large to fetch through the node for a page.
- Compass, clock and light show one fixed state, a map shows no land, and a bow is not drawn back. Enchantments shimmer a little slower than in the game.
- The points for armour are those of the armour itself. What a data pack or a command changed about it is not counted.

## Other games

The same page for another game shows what that game has, and says what is missing. These pictures come from pretended game servers.

![Players of a Rust server](art/rust.webp)

### Act on a person in another game

The actions the game offers, with your notes and the history of this person.

![The page of a person on a Rust server](art/rust-person.webp)

### Ban with a time

For games that allow it, choose how long the ban lasts.

![Dialog that asks how long to ban on a Rust server](art/rust-ban.webp)

### A game that offers less

Project Zomboid keeps its lists in a database. The page says so.

![A Project Zomboid server with what the game does not offer](art/zomboid.webp)

### Settings for the owner

The owner of the panel decides what the panel asks and which rights count.

![The settings of Players in the admin area](art/admin.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The Players page in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="The Players page on a phone">

<img src="art/person-arabic.webp" width="66%" alt="The page of Benno in Arabic, from right to left"> <img src="art/person-phone.webp" width="26%" alt="The page of Benno on a phone">

## The control desk, exactly

While somebody is on, the page asks the server itself (`data get entity`) and says at what time it read. It asks when you open the page, after each thing you do, once a minute while the page is in sight, and when you press "Read again". When the server does not answer, or is off, the page shows the saved file and says how old it is.

The table is about Java. What Bedrock can do stands under [Limits](#limits).

| What | From Minecraft | With |
|---|---|---|
| Live state | 1.13, older ones show the saved file | `data get entity` |
| Teleport to a place in a chosen world | 1.13, older ones only in the world they are in | `execute in … run tp` |
| Back to where they last died | 1.19 | the place the game keeps itself |
| Damage by an exact amount | 1.19.4 | `damage`; before that the instant damage effect, which the page says |
| Make hungry | all | the hunger effect for a moment |
| Cannot be hurt | all | resistance at its highest level |
| Experience | all; points can only be taken from 1.13 | `xp` |
| Take away, change the number, put in | all | `item replace`, before 1.17 `replaceitem` |
| Move a thing, swap two | 1.17 | `item replace … from` |
| Effects | giving and taking: all; seeing them: 1.13 | `effect` |
| Advancements | 1.12 | `advancement`; for somebody who is not on, their file |
| Ban an address | all | `ban-ip`; with the server off, its file |
| Wipe the data of one person | all | their files, only while they are not on |

Good to know:

- **"Cannot be hurt" is an effect**, because the game has no command for it. It stops hits, falls, fire and most else. It does not help against the void, the command `kill` or hunger, and drinking milk ends it.
- **Flying** is only offered where a plugin with a command for it runs ([EssentialsX](https://essentialsx.net)). The game itself has none; the page then points to the modes creative and spectator. EssentialsX takes flying away again when somebody without its permission leaves and comes back; the page then shows that.
- **Before a thing is taken or changed, the server is asked what lies there now**, and the command itself looks once more. When somebody moved it meanwhile, nothing is taken and the page says so. Before 1.13 the command cannot look by itself, so a blink of time is left between the look and the change.
- **A late answer is never called done.** When the server does not say in time whether it worked, the page and the log say that nobody knows.
- Where the state of this moment cannot be read, "Cannot be hurt" and "May fly" are two buttons, on and off, because a switch would show what the server saved last.
- For somebody who is not on, what a command cannot do is shown switched off, with the reason. The saved file of a person is never changed; "Begin anew" moves it into a copy.
- **Moving swaps**: two things change places, also when they are of the same kind. Piles are not put together. What lies in both places is asked first. For the swap the server needs one free place for a moment; without one the page says so.
- **A weaker effect does not replace a stronger one.** That is the game's own rule, and the page then says so.
- **"Begin anew"** takes the inventory, place and condition, the statistics and the advancements, each only if you choose it. The copy lies on the server in `.byp-players` until somebody deletes it.
- **An address can belong to many people**, a family or a school. The page never shows the address of a person who plays: "Ban address" lets the server find it. It appears only in the list of banned addresses, and in the panel's activity log without its last part.
- **The pictures are the game's own** and come from Mojang, see [The game's pictures](#the-games-pictures). Things from mods are drawn signs of our own that show kind and material, or a neutral sign; the name is always there to read.

## Other games

The same page works for other games. It shows only what the game really has, and says why the rest is missing. **None of these was tried with a real server**: they are built from documents and the source of third-party tools, and tried against pretended servers that answer as documented. When an answer does not have the expected shape, the page shows the lines as they came.

| Game | Who is on | Actions | Lists shown | How the panel talks to it |
|---|---|---|---|---|
| Rust | names, ids, ping | message, kick, ban with time, unban, admins | bans, admins | console |
| Project Zomboid | names | message, kick, ban, unban, off the whitelist, admins | none (database) | console |
| ARK: Survival Evolved | names, ids | message, kick, ban, unban, whitelist, admins (file) | admins | console |
| ARK: Survival Ascended | names, ids | message, kick, ban, unban, whitelist | none | console |
| Palworld | names, ids | message, kick, ban, unban | bans (file) | console |
| 7 Days to Die | names, ids, ping | message, kick, ban with time, unban | bans as printed | console |
| Counter-Strike 2 | names, ping | message, kick | none | console |
| Garry's Mod | names, ids, ping | message, kick, ban with time, unban | ban file as it is | console |
| Team Fortress 2 | names, ids, ping | message, kick, ban with time, unban, SourceMod admins | ban file, admins | console |
| Factorio | names | message, kick, ban, unban, whitelist, admins | bans, whitelist and admins as printed | console, files |
| Unturned | as printed | message, kick, ban with time, unban, permits, admins | as printed | console |
| Valheim | not available | ban, allowed list, admins | all three | files |
| Don't Starve Together | names, ids | message, kick, ban with time; unban and lists with the server off | all three | console, files |
| Terraria (TShock) | names | message, kick; ban and unban with REST | bans (REST) | REST, else console |
| Conan Exiles | names, ids | none, read only | bans as printed | RCON |
| DayZ | names, ids, ping | message, kick, ban with time, unban | bans | BattlEye |
| Arma Reforger | names, ids | kick, ban with time, unban | bans as printed | BattlEye |
| Squad | names, ids | message, kick, ban with time, unban | bans, admins | RCON |
| FiveM | names, ids, ping | message, kick (resource `rconlog`) | none | HTTP list, console |

Left out: V Rising, Satisfactory and Enshrouded (their remote controls have no players to list or act on, or were not confirmed), Arma 3 (no confirmed setup), vanilla Terraria (commands not confirmed), Hytale and SCP: Secret Laboratory (shapes not confirmed).

**Which game a server is** does not depend on the name of its egg. The surest sign counts first: the program in the start command, then the variables of the egg (Steam's app number among them), the image, the features and tags, and last the name. A profile of your own comes before all of these, then what you told Plans the egg is. An egg that asks for the Minecraft licence and starts Java or Bedrock is Minecraft whatever it is called.

**Notes and history** are kept by the panel for every game: whom it saw, what was done from this page and by whom, and notes people wrote. For games whose ban has no end of its own, the panel lifts a timed ban when the time is over (scheduler and queue worker needed, server running).

**RCON, BattlEye and REST** are only used towards the server's own address and a port that belongs to the server, with the password or token from the server's own settings. It is never shown or logged. RCON, BattlEye, FiveM's list and TShock's REST are not encrypted: keep the panel and the node on networks you trust.

### A game of your own

Admin, Extensions, Players, "Your own games": a JSON list. It may only use the console.

```json
[{
  "id": "mygame", "name": "My game", "way": "console",
  "match": { "eggs": ["my game"], "startup": ["mygame_server"] },
  "list": { "command": "who", "line": "^player (?<name>.+)$" },
  "actions": {
    "kick": { "run": ["boot {name}"] },
    "ban": { "run": ["ban {name} {time}"], "time": { "form": "{minutes}", "forever": "0" } }
  }
}]
```

Placeholders: `{name}` `{id}` `{slot}` `{reason}` `{text}` `{time}`. A part in `[brackets]` is left out when a value in it is empty. `line` is a regular expression with the groups `name`, `id`, `slot`, `ping`. With Plans installed, an egg that Plans does not recognise has Players closed, also when your list describes its game. Open it under Admin, Plans, for that egg. Until then an administrator still finds Players in that server's menu, and the page says where to open it. Values can never start a second command: quotes, backslashes and line breaks are refused, as are the signs named in `forbid`.

## Install

You need Pterodactyl v2.

**In the panel.** Download the `.pteroext` file of the [newest release](https://github.com/bloxent/players/releases/latest). In the admin area open **Extensions**, press **Install**,
choose the file and tick **Enable after install**. For an update do the same with the newer file; the panel asks before it replaces the old one.

**With one press.** Our page [Bloxent](https://github.com/bloxent/bloxent#install) in the admin area lists all our extensions, installs and updates them, and goes back when
you do not like a version. You bring it into the panel once.

**With one line.** [blx](https://github.com/bloxent/bloxent) is our tool for the machine the panel runs on. It installs, updates and takes back:

    blx install https://github.com/bloxent/players

## With Plans

With the extension [Plans](https://github.com/bloxent/plans) the owner of the panel decides per game and egg where Players is open and what people may do there: send messages, kick, ban, use the whitelist, make operators, change the game mode, teleport, heal and feed, harm, change experience, make somebody impossible to hurt, give items, change single places of the inventory, empty inventories, save the worlds, give effects, change advancements, ban addresses, wipe data. This comes on top of the rights below. Bans and lists stay as they are, and timed bans still end. The console of the panel is not touched by this. `tests/plans.php` tries this with a stand-in.

## Settings

Admin, Extensions, Players:

| Setting | At first | What it does |
|---|---|---|
| Pictures of the game | on | Things, hearts, food, armour, experience, effects and advancements look as in Minecraft. See [The game's pictures](#the-games-pictures). Off: drawn signs, and what was kept is deleted within a day |
| Ask Mojang | on | Faces, and the id that belongs to a name while a server is off. Off: only drawn faces, and somebody the server has never seen cannot be added while it is off, unless the server runs with `online-mode=false` |
| Ask the console who is on | on | Sends `list` when the server list gives no names: at most every 25 seconds, only while somebody has the page open. It is visible in the console. Off: the log is read instead |
| Ask how somebody is now | on | Asks a Minecraft Java server for health, food, place and things of the person whose page is open. It is visible in the console. It is asked once for everybody who looks, only about people who are on, and at most 60 times a minute for a server. Off: only the saved file is read |
| Show how many are on in other pages | on | Above the console and in the list of servers. It asks the server list once a minute while such a page is open, for all servers of the page together, and never writes into a console. Off: only on the Players page |
| Also ask for the panel's own rights | on | See below |

## Rights

The owner of a server and administrators may do everything. For subusers there are six rights:

| Right | Allows | Needs as well |
|---|---|---|
| `ext.players.view` | see everybody, their place, condition, statistics and visits | read file contents |
| `ext.players.inventory` | see what somebody carries; give, take away, change, put in and empty | for all but seeing: the console |
| `ext.players.moderate` | message, kick, ban, whitelist, teleport, game mode, heal, damage, feed, make hungry, kill, experience, cannot be hurt, fly, effects, advancements, save the worlds | the console; while the server is off, and for the advancements of somebody who is not on: change files |
| `ext.players.operator` | make operators and take it back | the console; while the server is off: change files |
| `ext.players.addresses` | see, add and lift bans of addresses | for all but seeing: the console; while the server is off: change files |
| `ext.players.wipe` | wipe the data of one person, bring it back, delete the copy | delete files |

The last column only counts while "Also ask for the panel's own rights" is on. Switch it off if helpers should be able to moderate without getting the whole console.

Everything somebody changes is written into the server's activity log. When the server does not say whether a command worked, the log says that too, and not that it was done. Controls a person may not use are not shown.

## What leaves your panel

With "Ask Mojang" on, the panel (never the browser) asks Mojang's own servers:

| Address | When | What is sent |
|---|---|---|
| `sessionserver.mojang.com`, `textures.minecraft.net` | somebody with a real account is on the page | the id of that account |
| `api.minecraftservices.com` | somebody new is added while a server is off | the name |

With "Pictures of the game" on, it also asks, once for each version of the game:

| Address | When | What is sent |
|---|---|---|
| `piston-meta.mojang.com` | the pictures of a version are missing | the version |
| `piston-data.mojang.com`, `launcher.mojang.com` | the same | nothing more: it is the address of the game's file |

Faces are kept for a week, skins for a day, ids for a day. All servers of the panel together ask at most 60 times a minute. Nothing else leaves the panel. Addresses of people (IP) in the logs are neither shown nor kept; only addresses that are banned are shown, to those with the right for it.

To see who is on, the panel also connects to the server's own address and port, as set by the administrator.

## With Worlds and Insights

Nothing here needs another extension. What is not installed, or may not be seen, is simply not shown.

- [Worlds](https://github.com/bloxent/worlds) 1.1 or newer: the map around somebody. It shows what Worlds read last and says when; Worlds reads a world when somebody asks it to. There is no map of the Nether, because from above there is only its roof.
- [Insights](https://github.com/bloxent/insights) 1.1 or newer: the numbers of players over time on the Players page, and a link to the busiest days and hours of the week.
- [Roost](https://github.com/bloxent/roost) 2.5 or newer shows the number of people on its own server cards, so Players leaves that place to it.

## Limits

- Only addresses of the kind 203.0.113.7 can be banned here. The game's own command does not take the newer kind (IPv6).
- When the state of this moment cannot be read (Minecraft before 1.13, or the setting is off), health, place and things come from the file the server saves now and then and when somebody leaves. They can be some minutes old then.
- The inventory of somebody who is not on can be seen, not changed.
- What lies in shulker boxes and bundles can be changed from Minecraft 1.17 on. Only one box at a time on a server, and only boxes that lie alone, not several on one stack. Something in a bundle that lies in a box can be seen, not changed: the box shows one level. A thing from a box goes to an empty place only.
- The hours of the week are by the clock of the server's logs. A time whose logs are gone does not count when it lies before the first visit; a gap in the middle looks like a time without people.
- Statistics are only as new as the server's last save. "Save now" makes it save.
- An operator's level can only be chosen while the server is off. While it runs, the game gives everybody the level from `server.properties`.
- **Bedrock** servers keep people in a database this extension does not read: the page shows the allowlist, operators and who is on, but no health, things, statistics or days. Its commands work all the same: teleport (into the Nether and the End too), heal, damage, feed, make hungry, levels, cannot be hurt, game mode, give, empty, kill. Nobody can be asked what is so now, so "Cannot be hurt" is two buttons instead of a switch, single things cannot be taken or changed, and Bedrock says "applied damage" even when armour or protection stopped it. Bedrock has no bans, and its allowlist can only be switched on and off while the server is off.
- People from Bedrock on a Java server (Geyser with Floodgate, a dot in front of the name) work like everybody else. Only adding one who was never there needs a running server. Prefixes other than the dot are not known here.
- The last visits and the day view come from `logs/`. When the server deletes its logs, they are gone here too. The times are those of the log. At most 40 logs or 48 MB per log are read at once; the page says so when that was not enough.
- At most 30 000 saved people per server are listed, the newest first. Measured on a real Paper server with 20 000 known and 300 on (stand-ins without an account): the first look took 3 to 5 seconds, about half of it the node, which goes through 40 000 files for its list. Each further page, search or filter took 0.2 to 0.5 seconds. With every core of the computer busy with other work it was mostly 5 to 10 seconds, once 17, and about half a second after that. A list that takes long to read is kept for up to five minutes; what you change yourself shows at once.
- A list that is damaged, too large (4 MB, `server.properties` 1 MB) or not readable is named on the page and never written. Everything else keeps working. While `server.properties` cannot be read, nobody new can be added with the server off, because it says where ids come from.
- Nothing can keep a server from starting while a list is being saved. Its state is asked right before and right after; if it started in between, the page and the log say that the change may not count.
- A ban can last from an hour to 90 days. The game's own command knows no end, so the panel lifts such a ban itself: it looks every minute whether a ban is over, and does it later if the panel, its scheduler or the node was away. A ban somebody made anew meanwhile stays. This needs the panel's scheduler (its cron entry) and its queue worker, which the panel needs anyway. The nodes are asked in the queue, so one that is slow or away holds up neither the panel nor the bans on other nodes. A ban made while the server was off also has its end in the server's file.
- Panels with several machines: the queue worker and the web server must share `storage/`, or the game's pictures are only on one of them. The page then shows drawn signs.
- The wiped copies under "Begin anew" say what is in them (inventory, statistics, advancements), not which things.
- Things from before Minecraft 1.8 have numbers. Their names come from [minecraft-data](https://github.com/PrismarineJS/minecraft-data) by PrismarineJS (MIT); a number that is not in it is shown as one.
- When the server answers nothing to a command, the page can only say that it was sent.
- Plugins that replace commands such as `ban` or `kick` get them like any other line in the console. The page knows the answers of the game itself and of EssentialsX. When another plugin answers in its own words, the page says that nobody knows whether it worked.
- The panel's own activity page shows its sentences only in English. For any other language it needs the extension [Languages](https://github.com/bloxent/languages); the pages of this extension do not.

## Remove it

    blx remove players

It leaves nothing on the servers, and the pictures of the game go with it. When you switched the extension off first, the panel does not tell it that it is being removed: then delete `storage/app/players-pictures` by hand. Its three tables (ends of bans, people seen, history and notes) stay in the panel's database and are used again after a
new install. `DROP TABLE plrs_bans, plrs_seen, plrs_log;` and `DELETE FROM migrations WHERE migration LIKE '%_create_plrs_%';` remove them. What you changed (bans, whitelist, operators) belongs to the server and stays. A ban for a time that was made while the server ran then has no end any more: lift those first.

## Build it yourself

    blx dev

Without a panel: `bash tests/alone.sh` runs the units, the boxes in a small stand-in for the game and the measurement with 20 000 people, in a throwaway container. The dialogs are drawn without a browser with `npx vitest run --config tests/vitest.config.mjs`.

`bash tests/run.sh <panel>` runs every test on a test panel of your computer that has the extension installed, and ends with 0 when all is right. With the id of a running Java server and the name of somebody on it (`run.sh <panel> <server> <name>`), boxes and bundles are also tried in the real game. That empties what this person carries.

Tests: `tests/lift.php` puts a silent, a slow and a broken node beside the real one, `tests/attack.php` tries every right alone and hostile input, and `tests/desk.php` tries the desk against a pretended console that is late, cut, crowded or gone. `tests/pictures.php` fetches the game's pictures from a pretended Mojang that is wrong, cut, hostile or away, and `node tests/pictures.mjs <folder>` fails when one thing of a version has no picture. `php tests/units.php` and `php tests/others.php` need only PHP (`tests/games.php` runs in a test panel like `tests/panel.php`). `units.php` needs PHP with zlib, mbstring and gd. `tests/panel.php` runs inside a test panel with a real node and makes a server of its own; its first lines say how. Not on a panel people use.

Not an official Minecraft product. Not approved by or associated with Mojang or Microsoft. The game's pictures belong to Mojang and are not part of this extension. By Zrzur.

## Made by Zrzur

This is part of [Bloxent](https://github.com/bloxent), a volunteer project by [Zrzur](https://zrzur.com), the open-source group chat for friends and communities.
Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.

The line "Bloxent by Zrzur" has to stay visible. Where it is removed or hidden, the extensions of Bloxent stop until it is back. The panel, its servers and its files are not touched, and nothing is sent to us. Other changes to the code are allowed as the license says.

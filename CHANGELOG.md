# Changelog

## 1.5.1

- The hours of the week only count the days that were asked for. A log with a made-up date, for example the year 9999, could keep the panel busy for seconds at each look
- Made-up logs with very many people who never leave no longer fill the memory

## 1.5.0

- Shulker boxes and bundles open like in the game: take things out, put things in, change how many, and move them between box, pack, ender chest and another box
- Nothing is lost on the way: the box is changed on a copy, the copy is compared with what it should be, and only then it takes the place of the old one. If something changed meanwhile, nothing is done and the page says why
- The hours of the week: when the server is full and when it is quiet, out of its own logs, under "Who came how often"
- Servers with very many players: up to 30 000 known people instead of 10 000. With 20 000 known and 300 on, search, filters and pages answer in less than half a second, on a busy computer a little more
- Many people looking at once read the files of the server only once
- When the node cannot list the saved files, the page shows whitelist, operators and bans and says what is missing, instead of an error. Half a list is not taken for a whole one
- When the game once answers too late, the page asks it again after 15 seconds instead of 5 minutes
- Lists of words use the comma of their language, large numbers are grouped

## 1.4.1

- Byteprint is called Bloxent now, and its command `byp` is `blx`. Only the name changes: your settings and your data stay as they are
- The line "Bloxent by Zrzur" stands on every page of this extension and has to stay: without it the extensions of Bloxent stop until it is back. The panel goes on, and nothing is deleted or sent
- A fingerprint of its own shows that the extension is ours

## 1.4.0

- Things look as in the game: the same pictures, blocks at the same angle, numbers, wear and the shimmer of enchantments, also for potions, banners, shields, heads, dyed and trimmed armour
- Hearts, food, armour points, experience, effects and the frames of advancements are the game's own too
- Choose a thing to give by its picture, out of all things of the server's version
- The pictures come from Mojang, once for each version, and only for servers that have accepted its EULA. New setting for the owner: "Pictures of the game". Off, or without Mojang: the drawn signs as before
- What is known about a thing stands beside the inventory and no longer covers its neighbours
- The box of a thing says its number once
- No ring around a whole box that has just opened
- Room at the end of the page, so that a button in the corner of the window covers nothing

## 1.3.0

- Effects: see which ones somebody has, give any effect with strength and time, take one away or all
- Advancements: see what somebody reached, give and take one or all. For somebody who is not on, their file is changed
- Move things in the inventory: drag with the mouse, or press and choose "Move". Two things swap places
- Banned addresses in a list of their own, also with an end, with a right of its own
- Begin anew: wipe the inventory, statistics or advancements of one person while they are not on. A copy is kept and can be brought back. With a right of its own
- The map around somebody and where they last died, with the extension Worlds 1.1
- The skin as a figure to turn
- Who came how often: visits, days and time of each person
- How many are on, above the console and in the list of servers. The owner can switch it off
- With Insights 1.1: the numbers of players over time, and a link to the busiest hours of the week
- On a phone, the places of the inventory no longer overlap
- When the server for names is out of order, faces and skins are simply missing; the panel no longer writes it down as a fault
- A new world of an old Minecraft version is recognised at once

Subusers get neither of the two new rights by themselves: give them under Users.

## 1.2.0

A person's page on a Minecraft Java server is now a control desk.

- The state of this moment for somebody who is on: health, food, experience, place, mode and things, with the time it was read. When the server does not answer, the saved file, and the page says so
- Teleport to a place in any world the server has, and back to where somebody last died. Copy a place
- Damage by an amount, make hungry, kill, and give or take experience, next to heal and feed
- The inventory as the grid of the game, with armour, off hand and ender chest. Take away, change the number, put something into an empty place. What lies there now is compared first
- Our own signs for things, by kind and material
- "Cannot be hurt" as a switch, and "May fly" where EssentialsX runs
- Statistics with four lists, all entries and search, and a button that makes the server save
- Bedrock: teleport to a place in any world, kill, damage, make hungry, levels and "Cannot be hurt"
- The list can show only who is not on now
- For somebody who is not on, what cannot be done is shown switched off with the reason
- New for the owner: a setting for the state of this moment, and five more kinds of actions to open or close in Plans
- Answers of the server are matched to the question that was asked: a late or missing answer is "unsure", never "done"
- Kick, ban, whitelist and operators follow the server's own answer about this very person too. Before, any good news in the console at that moment counted
- The job that lifts bans for a time is one instead of two, and does not run while no ban is over. It asks the nodes in the queue: a node that is away no longer holds up the panel or the bans on other nodes
- A ban whose lifting nobody confirmed keeps its end
- How somebody is right now is asked once for everybody who looks, only about people who are on, and at most 60 times a minute for a server. A game that hangs holds up one request, not all
- A name found in the files of one server is no longer taken for the same person on another server
- The styles no longer slow down the other pages of the panel
- A file with only a number for a name in the folder of the players no longer breaks the page
- On a Factorio server with the extension Factorio there is a link to its own page

## 1.1.3

- The README says more clearly when Plans keeps a game of your own closed

## 1.1.2

- Every page of the panel starts faster: the addresses of Players are only read when somebody asks for them
- The README says which tables stay when it is removed, and how to delete them

## 1.1.1

- A full disk can no longer cut a list such as the whitelist: it is written beside the old one first. The page says that the disk is full instead of "node"
- A list that changed, or a server that started, while it was being written is not overwritten; a write that broke off in the middle is put right at the next look

## 1.1.0

- Minecraft 26.4 (Paper) writes "System chat:" before its messages: who came and went and the answers to commands are read again.
- 19 more games: who is on, kick, ban, lists, notes and history, each only as far as the game has it.
- The owner can describe further games as JSON.
- Notes and a history on every person's page, Minecraft too.
- What the plan of a server has switched off is named instead of silently missing.
- A game is recognised by its start command, variables and image too, not only by the name of its egg.
- The page is there at once; the answer of the game follows.

## 1.0.0

- With Plans: open per game and egg; a choice of the things people may do.
- First version

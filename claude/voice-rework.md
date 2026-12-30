# Voice of the rework: the texts that live in PHP (W1-12)

Ready to paste. Owner of the paste: W2-15, or the slice that owns the file. The data files are already done (journey_chapters, mend_home, mend_finds,
area_leads, repair_lines, towns, regions, stop_jobs). Line numbers are those of the W0 base. Strings use ’ “ ” so they are safe inside single-quoted PHP.

**How it sounds.** Wren: a bookbinder who notices small things and stops one sentence early. Short words. Specific objects. The joke comes from
somebody being serious. Nobody says how they feel; they mention a spoon. Never: a villain, a rescue, "thank you, brave one", two exclamation marks running.
Wren's one device, "I have crossed that out and written", is already in most region letters: do not add it to buttons, cards or errors.

**Words.** Mend (not repair, rebuild, restore). Mended (not "100% rebuilt"). Lamp (not Seal). Rattled (not wild, evil). The Big Quake, the Long Quiet, the
Waythread. Petals. Calm or see off (not kill, beat up).

---
## 1. welcome.php (one opening card, one welcome screen)

Opening card, on the dark picture of Poppyburrow. Three lines, one at a time, then the button.

```php
const WELCOME_OPENING = [
    'One night the ground shrugged, and every lamp in the Hollow went out.',
    'Folk put a bucket under it and carried on. That was years ago.',
    'This morning, something is moving in the toadstool.',
];
const WELCOME_WAKE = 'Tap to wake';
```

Wren's bubble (replaces the bubbles at :155-157 and the three later screens):

```php
'<p>You’re up! Nobody has come out of that toadstool for years. I’d started keeping hats in it.</p><p>I’m Wren. I write things down. What shall I put?</p>'
```
Name label: `Your name` · dice button (aria-label): `Pick one for me` · hat row: `Hat` · beard row: `Beard` (first dot: `None, thanks`) · button: `Off we go`.
Name help (replaces "other players and NPCs"): `The name folk in the Hollow will call you. You can change it later.` (Leave out the second sentence if it is not true.)
Error, empty name: `I have to put something. “Muddy Knees” is free.`
Arrival flash (:83): `'🌱 ' . $wf['name'] . ' is up, and has a trowel. Moss is at the door.'`
Skip button: `I know my way around` · its help: `Starts you on day 2, with the first roof mended and a hatchet.`

---
## 2. tour.php TOUR_STEPS (section 11; strip texts are 12 words or fewer)

Shape as today: `[event, title, strip, button, link]`. Titles are for the task list. Steps 1, 5, 6 and 22 of the design are cards, not strips: below.

```php
const TOUR_STEPS = [
    ['onboard',    'Say who you are',        'Tell Wren your name. A hat is wise.', 'Meet Wren', 'welcome.php'],
    ['visit:here', 'Look at the damage',     'This is Poppyburrow. It used to go up further.', 'Look around', 'world.php'],
    ['mend:clear', 'Clear the rubble',       'Pick any way you like. You can’t get this one wrong.', 'Clear', 'world.php'],
    ['plant',      'Plant six radishes',     'Drag along the six beds. One seed drops in each.', 'To the garden', 'garden.php'],
    ['water',      'Water them',             'One tap waters the lot. Try to look modest.', 'To the garden', 'garden.php'],
    ['sleep',      'Go to bed',              'Radishes grow while you sleep. So do most things.', 'To the hovel', 'hovel.php?t=sleep'],
    ['harvest',    'Pick them',              'Six radishes. The first anybody has grown here in years.', 'To the garden', 'garden.php'],
    ['mend:build', 'Put the roof on',        'This one is free. Wren keeps a jar.', 'Build', 'world.php'],
    ['mend:stock', 'Fill the larder',        'Hand over four radishes. Keep two. You’ve earned a crunch.', 'Stock', 'world.php'],
    ['wander',     'Fetch Bracken',          'Follow the path to the fallen timber. It’s three steps.', 'Set off', 'world.php'],
    ['fightwon',   'Calm the snail',         'It’s Rattled, not wicked. Place a piece where the light is.', 'Go on', 'world.php'],
    ['mend:home',  'Bring Bracken home',     'Walk back together. Don’t mention the chair.', 'Home', 'world.php'],
    ['sell',       'Sell a radish',          'Moss has a shelf now. Sell one, buy some peas.', 'To the shop', 'shops.php'],
    ['clear',      'Dig out two beds',       'Burdock’s here with a spade. The first pair is free.', 'To the garden', 'garden.php'],
    ['sleep',      'Sleep on it',            'That’s a whole day’s mending. Bed.', 'To the hovel', 'hovel.php?t=sleep'],
    ['arrive',     'Walk to the Market',     'Follow the road to Clover, then on to Honeybrook.', 'To the road', 'world.php'],
    ['mend',       'Light Honeybrook',       'Three birch logs and 80 Petals. The hatchet knows birch.', 'Mend', 'world.php'],
    ['cook',       'Make soup',              'Three peas, one onion, somebody else’s pot. Then eat it.', 'To the hearth', 'kitchen.php'],
];
```
Check the links against the new tiles. Moss has no stated pronoun: say "Moss".

Cards between steps:

- After Clear (step 5), result list: `Beet seed is on Twigg’s shelf.` · `Under the rubble: a jar of raspberry jam, still good.` · `This place will open: a shop, raspberry seed, a friend.`
- Step 6, Moss: `“The kitchen’s warm and the larder’s bare. That’s one more warm than yesterday.”`
- Step 9, morning card: `6 radishes are ripe.`
- Step 13, Moss: `“My brother Bracken is out by the fallen timber. He said he’d mind it till somebody came. He’s very literal.”`
- Wander, stop 1 (the find): `A birch log across the path, chewed at one end. Something has been thinking about it.`
  Stop 2 (the choice): `The path splits round a puddle. There’s a dry way and a quick way.` Buttons: `Dry` / `Quick`. Dry: `You arrive dry, and slightly later, and a mushroom better off.` Quick: `You arrive at once. Your boots will be along.`
  Stop 3: `A snail is sitting on Bracken’s planks. It has pulled its horns in. It would like everybody to stop shouting. Nobody is shouting.`
- After the fight: `The snail puts its horns out, one at a time, and looks at the sky as though somebody had just switched it on.`
- Step 15, Bracken, handing over the hatchet: `“You’ll want this more than I do. I only ever leaned on it.”` Then the door line, alone: `“You kept my chair.”`
- First chair: `A chair at the Long Table is taken. Thirty-five to go.`
- Step 18, morning card: `Honeybrook is dark. The road runs through the Market.`
- Step 19, Clover: `“You’re the one with the trowel. Hm. Thought you’d be taller. Honeybrook’s that way.”`
- Step 20, Honeybrook lit: `The inn has a fire. Three people have come in to look at it. One has brought a chair.`
- Step 21, first soup: `Green Pea Soup. It’s hot, it’s green, and nobody has to have it on their own.`
- Step 22, morning card with two buttons: `Two more places are asking. Cloverholt has the mill. Acornby has the workshop.` Buttons: `The mill` / `The workshop`. After either: `The other one says it will wait. It’s good at that.`

---
## 3. area_rebuild.php:26-34 (region letters)

`AREA_RB_MS`: `25 => ['First smoke', '💨'], 50 => ['Half mended', '🧱'], 75 => ['Market day back', '🎪'], 100 => ['Mended', '🏮']`.
Letters by region. Look up `AREA_RB_LETTERS[$code][$pct]`, else `['*'][$pct]`. Tokens {area}, {town}, {pct} as today.

```php
const AREA_RB_LETTERS = [
    '*' => [
        25 => 'A letter from Wren: “Smoke this morning, from an actual chimney. I drew it straight away, in case it stopped. It hasn’t stopped. {area} is {pct}% mended.”',
        50 => 'A letter from Wren: “{area} is half mended. I have stopped writing “the ruins of” in front of it.”',
        75 => 'A letter from Wren: “Market day is back in {town}. Somebody sold me a cabbage I did not need. I was glad to buy it.”',
        100 => 'A letter from Wren: “All of {area} is mended. I looked for something to put on tomorrow’s list and had to write “lunch”.”',
    ],
    'NA' => [
        25 => 'A letter from Wren: “I passed a kitchen window in the Maplewold with six people in it and one pie. They were arguing about who cuts. I stood in the road until it was settled. The grandmother cuts.”',
        50 => 'A letter from Wren: “Half the Maplewold is mended and the other half has come round to look. They bring their own chairs. Clover says chairs are how it starts.”',
        75 => 'A letter from Wren: “Market day is back. Somebody sold me a cabbage I did not need. I was glad to buy it. Clover undercharged me, then got cross about it.”',
        100 => 'A letter from Wren: “The whole of the Maplewold is mended. There’s one bucket left, hanging on a nail at Maple & Furrow. I asked if I might draw it. Clover dusted it first.”',
    ],
    'NWE' => [
        25 => 'A letter from Wren: “Two people passed each other on the causeway today and both said good morning. Then both went home and told everybody the other one said it first.”',
        50 => 'A letter from Wren: “Half of Mistmoor has a bridge now. The other half has opinions on the bridge. They’ve been coming across it to share them.”',
        75 => 'A letter from Wren: “Market day at Mistmoor. I bought a leek from a gnome who told me not to buy one from his neighbour. Then I bought one from the neighbour, who said exactly the same. They share a stall.”',
        100 => 'A letter from Wren: “Mistmoor is mended. I asked all six villages what the quarrel had been about. I have six pages, and it’s possible that it was a wheelbarrow.”',
    ],
    'CA' => [
        25 => 'A letter from Wren: “Somebody has left a bowl of beans on a doorstep in Maizehollow, with a note. The note says: this is one. Hazel has framed it.”',
        50 => 'A letter from Wren: “Half of Maizehollow. I can hear a trumpet from here. It’s only doing the high bits, but it’s doing all of them.”',
        75 => 'A letter from Wren: “Market day under the paper flags. Everything was sold by the dozen, and every dozen was thirteen. I pointed this out. Hazel said yes, and looked at me until I understood.”',
        100 => 'A letter from Wren: “Maizehollow is mended. Hazel closed the red book today. She held it for a bit. Then she opened a new one, and wrote: One.”',
    ],
    'CB' => [
        25 => 'A letter from Wren: “A boat went past this morning with washing on it. Somebody lives near enough to somebody else to borrow a line. I waved. The washing waved back.”',
        50 => 'A letter from Wren: “Half the Isles. The drums used to be one island at a time. Last night there were three at once, not quite together, and then for about a minute they were.”',
        75 => 'A letter from Wren: “Market day on the quay. Forty stalls and one straight line, and the line is Nettle’s. A child stood on it, looking right at her. She has offered the child a job.”',
        100 => 'A letter from Wren: “The Isles are mended. Everyone I asked said they’d always been fine. This time I looked behind them, and there was nothing there but a jetty.”',
    ],
    'SA' => [
        25 => 'A letter from Wren: “There’s a rope up the first cliff. An old lady came down it with a cake. She said she’d been meaning to, and it was only her knees that had stopped her. And the cliff.”',
        50 => 'A letter from Wren: “Halfway up the Reaches. The shouting has gone quieter. I was worried until I saw why. You don’t shout at somebody who’s holding your other bag.”',
        75 => 'A letter from Wren: “Market day, on four levels. You buy the bread at the bottom and the butter at the top, and by the time you’ve met them both you’ve met everybody. Rowan calls this his design.”',
        100 => 'A letter from Wren: “The Reaches are mended. I shouted good morning across the valley, out of habit. A door opened behind me and somebody said good morning at the ordinary size.”',
    ],
];
const AREA_RB_SKIP_CHAPTERS = ['the-long-table'];
```

---
## 4. stop_art.php:28 and :627-630

```php
const STOP_ART_WREN_NOTE = 'None of these is anybody’s fault, and none is anybody’s job. That’s how they got like this. Start wherever you like. I draw them as I find them.';
const STOP_ART_WREN_LETTERS = [
    'arrive' => 'A letter from Wren about {area}: “' . STOP_ART_WREN_NOTE . '”',
    'mending' => 'A letter from Wren: “A cart got through to {town} today. I heard the wheels from my desk and spoiled a perfectly good line. {area} is mending. I shall have to draw it again.”',
    'thriving' => 'A letter from Wren: “I walked across {town} after dark and didn’t need my lantern. I’d lit it anyway. A child asked me what it was for.”',
];
```
If the region beats of part 3 are on, `mending` and `thriving` come at the same moments: send only one of the two.

## 5. town_states.php:27-29

```php
const TOWN_STATE_NAMES = ['ruin' => 'Ruined', 'work' => 'Mending', 'fixed' => 'Mended'];
const TOWN_STORY_LINE = 'The town kept one lamp in the window after the Quake, with a shutter to save the oil.';
const TOWN_WREN_ARRIVAL = 'They never shut. They ran out of people to be open for. Mend the villages, and see who turns up.';
```

---
## 6. site_text.php (every "fourteen", and what the game now is)

```php
'home.lede'        => 'A cosy game about a garden gnome with a trowel. One night the ground shrugged and every lamp in the Hollow went out. Grow things, cook them, mend a roof, and bring somebody home to sit under it.',
'home.htp.explore' => "Explore\nWalk the roads of five regions. Pick up what you find, and mind the creatures. They’re only rattled.",
'home.f3'          => "🗺️ Five regions\nMaple woods, wet hedges, cornfields, islands and a very tall mountain. Thirty-five places to mend, and somebody waiting to come home to nearly all of them.",
'home.tour.3'      => "🗺️ Walk the world\nFive regions. Each broke into pieces, and I keep finding them in what you mend.",
'guide.desc'       => 'A beginner’s guide to {site}, a cosy game about garden gnomes: planting, cooking, mending the five regions of the Hollow, and the people who live there.',
'guide.intro'      => '{site} is a cosy game about a garden gnome. You start with a small garden, a few radish seeds and a village with no roof on. Grow what the larders need, cook what you pick, mend one place at a time, and walk people home. When a region is lit again, the road opens to the next.',
'guide.regions'    => 'The Hollow has five regions: the Maplewold (levels 1 to 20), Mistmoor (21 to 40), Maizehollow (41 to 60), the Sunsprinkle Isles (61 to 80) and the Rainroot Reaches (81 to 100). Each has six villages and a haven to mend, a town, a boss who would like to be left alone, and one great broken thing with a lamp in it.',
'guide.firstday'   => "Clear the rubble at Poppyburrow. It can’t go wrong.\nPlant your six radishes, water them once, and go to bed.\nPick them in the morning. Put the roof on. Hand over four.\nFetch Bracken from the fallen timber.\nBy the evening there’s a light in one window. Then there’s only everywhere else.",
```
`guide.faq`: replace only these two answers. **How much time does it take?** `As much as you like. A game day is over when your gnome goes to bed, and nothing spoils while you are away.` **Are the crops real?** `Yes. Around eighty crops and flowers you could grow in the ground, plus mushrooms and wild finds to gather.` (Check the number against W1-3's list.) Drop the answers on trading, fairs and visiting gardens if solo mode hides them. Keep the format of `guide.regions` and `guide.firstday` as the file has them today: only the words are mine.

---
## 7. glossary.php

Replace these rows:

```php
'Region'       => 'One of the five parts of the Hollow. Each has its own crops, its own weather, and its own way of not mentioning the Quake.',
'Region level' => 'The gnome level a region suits. It’s advice. Nobody will stop you, though something may bite you.',
'Journey'      => 'Wren’s story of the mending, three chapters to a region and one at the end. It’s on the Story page.',
'Rest stop'    => 'A village on a road. It’s mended in four steps: Clear, Build, Stock, and Bring them home.',
'Fast travel'  => 'Going straight to a place you already know. Mending opens more of it.',
'Havens'       => 'Safe places to sit down in the wilds. Each region has one to mend, in two steps.',
'Lair'         => 'The home of a region’s biggest creature. Knock.',
```
Add these:

```php
'Big Quake'    => 'The night the ground heaved, for no reason anyone has found. It put out every lamp and brought down most of what was up.',
'Long Quiet'   => 'All the years since the Quake. Folk made do, and stopped visiting.',
'Waythread'    => 'The glowing root that runs under every road and used to light every lamp. It snapped in the Quake. It heals where people walk.',
'Rattled'      => 'Said of a creature that never got over the Quake. It isn’t wicked. Calm it, or see it off.',
'Lamp'         => 'Each region has one great lamp. Lighting it opens the road to the next region, and leaves you a gift for good.',
'Mended %'     => 'How much of a region is mended: every step of every place counts the same. At 70% its Great Repair can begin.',
'Great Repair' => 'The one big broken thing of a region. It takes four stages, and a jar of Petals for each.',
'Mender'       => 'The villager who looks after a mend. They tell you what is needed, and usually what is wrong with how you’re holding it.',
'Clear'        => 'The first step of a mend: shift the rubble. There’s nearly always something under it.',
'Stock'        => 'A step of a mend: fill the larder with things you grew. It puts a new seed on the shelf.',
'Long Table'   => 'The table on the square at Mossbottom. It has thirty-six chairs, and one is taken every time somebody comes home.',
```

---
## 8. seed.php:125-153

Wren's bio (:125): `'A bookbinder with a handcart and a thimble for a hat. She is writing down the Hollow as it is, and crossing out the Hollow as it was. She’d like to do less of the second.'`

Opening page (:137), title `Welcome to your Almanac`:

```php
"This is the Mending Book. It’s mostly empty, which I’m told is exciting.\n\nIt fills in as you go. Pick a crop and it gets a page. Meet a creature, and it gets a page too, whether or not it wanted one. Mend a place and I’ll paste in two pictures, before and after, so you can show people.\n\nThe old book was longer. A good deal of it is no longer true.\n\nWren"
```
Zones page (:149), title `The five regions`:

```php
"The Hollow has five regions, and the road through them goes one way: the Maplewold, Mistmoor, Maizehollow, the Sunsprinkle Isles, the Rainroot Reaches.\n\nEach has a town, six villages and a haven to mend, a lair, and one great broken thing with a lamp in it. Off the road there are [b]hamlets[/b], [b]wonders[/b] (puzzles, mostly) and [b]delves[/b] (downwards, mostly).\n\nLight the lamp and the thread wakes under the next road. It’s about the colour of weak tea. You’ll get fond of it."
```
Mastery page: end it at `Reach full knowledge to master it.` Mossbottom (:150): `'The town in the middle, with a crack across the square and a plank across the crack. Shops open at 06:00 and shut at 22:00. The plank is always open.'`
Old Twigg (:151): `'Runs the Seed Emporium. He looks like a stick and is tired of hearing it. Do not mention pinecones.'`
News (:154): title `Somebody’s up`, body `"A gnome came out of the toadstool this morning, the first in years. If you see one, it’s got a trowel. Be nice. Point it at a roof."`

---
## 9. friends.php:109 TALK_LINES, and two lines for the state of the place

```php
const TALK_LINES = [
    'Cheerful' => ['Morning! Or evening! One of the good ones!', 'I’ve named all my turnips. Don’t tell the soup.', 'My umbrella blew inside out. Now it’s a bowl!'],
    'Grumpy' => ['Hmph. You again.', 'I’m not grumpy. This is where my face stops.', 'Nice day. It won’t last. I give it till lunch.'],
    'Dreamy' => ['The clouds look like cabbages today. That one’s been picked.', 'I was miles away. It was nice. There was a gate.', 'Do worms know which way is up, or do they just get told?'],
    'Chatty' => ['You’ll never guess who’s got a new door. Well, it’s the old door. But it’s blue.', 'I won’t keep you. I say that, and then an hour goes by, and there’s cake.', 'My cousin’s compost heap has started smoking. We’re all very proud.'],
    'Shy' => ['Oh! Hello. I had something ready. It’s gone.', '…I like your hat.', 'I waved yesterday. You were quite far away. It’s all right.'],
    'Curious' => ['What’s in the satchel? Is it heavy? Does it hum?', 'If you dig straight down, where do you put the ladder?', 'Who was the first person to eat a radish, and who dared them?'],
    'Fussy' => ['Wipe your feet. The other one, too.', 'That watering can is dented. I expect you know. I expect you’ve got used to it.', 'I alphabetised the spoons. It didn’t take long, but I feel better.'],
    'Generous' => ['Have a biscuit. Have the tin, it goes with the biscuit.', 'I knitted a scarf and it came out long enough for two, so I only had to find somebody.', 'Take the good chair. I’ve been keeping it warm.'],
    'Sleepy' => ['Hm? Oh. It’s you. Is it still today?', 'I only sat down to take my boots off. That was Wednesday.', 'Bees sleep holding each other’s feet. I think about that a lot. Usually with my eyes shut.'],
    'Proud' => ['You’ll have heard of me. Give it a moment.', 'I came second in the marrow class. There were two marrows. It was close.', 'I don’t like to boast, so I’ve had it put on a sign.'],
    'Eager' => ['Hello! I can carry that! What is it? I can carry it!', 'I got up early to be ready, and then I was ready, and it was still early!', 'Is it a job? I’ll do it! Is it a big job? I’ll do half!'],
    'Warm' => ['There’s a kettle on. There’s always a kettle on. I’ve gone through four kettles.', 'You look like you’ve been outside. Come and tell me what it was like.', 'I made too much soup again. I do it on purpose.'],
];
/** One line before the place is mended, one after. Mix one in about every third talk. */
const TALK_LINES_MEND = [
    'Cheerful' => ['before' => 'We’ve got a skylight now! It’s the whole roof!', 'after' => 'I miss the skylight a bit. I don’t miss the sky getting in.'],
    'Grumpy' => ['before' => 'It’s broken. I’ve looked at it. It’s still broken.', 'after' => 'It’s fixed. I keep walking over to be annoyed by it, and then I’ve had the walk for nothing.'],
    'Dreamy' => ['before' => 'If you squint, it’s all still there. I squint quite a lot.', 'after' => 'I opened my eyes all the way this morning. It looks just like when I squinted.'],
    'Chatty' => ['before' => 'We don’t talk about the Quake. I’ve been not talking about it all morning, to everyone.', 'after' => 'There’s people coming past now, and they’ve all got news, and some of it isn’t even mine!'],
    'Shy' => ['before' => 'It’s easier with fewer people. That’s what I thought it would be.', 'after' => 'Somebody new said hello. I said it back. Out loud, I think.'],
    'Curious' => ['before' => 'Where did all the noise go? It was here. I’ve looked under most things.', 'after' => 'You found the noise! Where was it? Was it all in one place?'],
    'Fussy' => ['before' => 'I dust the rubble on Fridays. One has standards.', 'after' => 'I had nothing to dust on Friday. I sat down. I didn’t care for it. I’ll try again next week.'],
    'Generous' => ['before' => 'I still cook for six. It’s only the three of us. The hens are enormous.', 'after' => 'I cooked for six and nine came. I’ve never been so happy to have toast.'],
    'Sleepy' => ['before' => 'It’s ever so quiet now. You’d think I’d sleep better.', 'after' => 'It’s noisy again. Carts, and somebody singing. I went out like a candle.'],
    'Proud' => ['before' => 'This is all deliberate. It’s called open plan.', 'after' => 'I did most of that. You held the ladder. And the hammer. And you may have done most of that.'],
    'Eager' => ['before' => 'I moved a brick! It was the wrong brick! I’ve put it back! I’ve got my eye on another one!', 'after' => 'What’s next? Is there a next? I’ve still got nails!'],
    'Warm' => ['before' => 'We light one fire and all sit round it. There’s worse ways to get to know a person.', 'after' => 'Everybody’s got their own fire now. They still come and sit at mine.'],
];
/** folk_state: a word for the state, and what it means when tapped. */
const FOLK_STATE_TEXT = [
    'Sheltering' => 'Getting by under somebody else’s roof.',
    'Helping' => 'Has turned up with a hammer.',
    'Back at work' => 'Open again. Slightly out of practice.',
    'Home' => 'Home. The boots are by the door.',
];
```

---
## 10. The Long Table (W2-13)

Empty, day 1: `A table with thirty-six chairs, on the square, over the crack. Marigold wipes it down every evening. There’s a bowl out. It’s only the one.`
Label: `The Long Table: 7 of 36 chairs` · an empty chair, tapped: `Nobody yet.` · yours, tapped, before the finale: `Wren says this one is taken. She won’t say who by.`

- **5 chairs:** `“Five. Marigold has got out the big ladle. I hadn’t known there was a big ladle. I don’t think Marigold wanted to bring it up.”`
- **15 chairs:** `“Fifteen, and somebody has asked for the salt from the far end. It took four people to pass it. I’ve been waiting years to see that.”`
- **25 chairs:** `“Twenty-five. You can’t hear one conversation any more, only all of it. I shut my notebook. I thought I’d just sit.”`
- **35 chairs:** `“One left. No, that one’s taken. Go and wash your hands.”`
- A lead sits: Clover `“I’ll sit by the door. In case of weather.”` · Willow `“I’ll just perch. I’m not stopping.” That was three hours ago.` · Hazel `“Thirty-six. I came early to check.”` · Nettle `“Who laid these forks? No, leave them. Leave them. I’ll do it.”` · Rowan `“I shall take the head of the table! It’s round at this end? Then I shall take that!”`

Finale scene (after the fifth dish; one line at a time, on the picture of the full table):
1. `Everybody is here. You can tell by the noise, and by how nobody has started.`
2. `You look for somewhere to stand.`
3. `Clover pushes the last chair out with one foot.`
4. `“Sit. That one’s yours.”`
5. `It has a trowel carved in the back. It isn’t very good. Everybody has had a go.`
6. `Under the table, through the planks, the thread is glowing.`
7. `Somebody passes you the potatoes.`

Roll: `The Roll of the Hollow` · under the older names: `{gnome}, who started with a roof.` · below it, an empty line: `(room for more)`

---
## 11. Lines for the rest of the cast

**First hello in each region: the garden rule, in the lead's words (garden page tip and lead sheet).**
- NA: `“Put it by a tree. Anything does better by a tree. So would you.”` · rule: `Windfall: +1 for a crop beside any tree.`
- NWE: `“Now rain, rain’s no trouble. And if there’s none, plant by the pond, and it’ll think there was.”` · rule: `Rain-fed: +1 for a crop rained on while growing, or beside a pond or rain barrel.`
- CA: `“Three families, all touching. That’s not a rule, that’s just good company.”` · rule: `Patchwork: +1 for a crop that touches two other families.`
- CB: `“Three in a row. The same three. Not nearly in a row. I’ll wait.”` · rule: `Tide row: three of the same crop in a line give +1 each.`
- SA: `“Everything grows better with something to lean on! I myself lean on nothing! Mind, this boat is tippy.”` · rule: `Terrace: +1 for a crop beside a path, wall or fence.`

**The lamp is lit (full card: title, one line, the power).**
- NA `The Lost Lantern is lit` · `The boats have stopped being polite and started coming in.` · `Lantern light: staying up costs you nothing before midnight.`
- NWE `The stones are standing` · `They hum when you walk between them. It’s the tune everybody forgets the name of.` · `Standing stones: travel at once to any Mended village.`
- CA `The seed temple is lit` · `Fifty-three jars, and one of them already has a leaf.` · `Seed temple: a crop you have Mastered always gives its seed back.`
- CB `The galleon is afloat` · `The octopus has been made second mate. There was a vote.` · `The galleon: fast travel is free on rainy days, and between the coast towns.`
- SA `The sky city is lit` · `Five lamps. Look down. You can see all the way home.` · `Sky city: every seven sleeps, choose tomorrow’s weather.`

**Old Twigg (seeds; shop greeting after a mend; he).** `{crop}`, `{place}`.
- `“{crop}. Don’t ask where I got it. It was at the back.”`
- `“They’re growing things in {place} again, I hear. I’ve put {crop} out. No fuss.”`
- `“{crop}. That seed’s older than you. It’s got better manners, too.”`
- `“I kept these in my hat all through the Quiet. Now I’ll need something else for my hat.”`
- `“Buy one, plant it, go away. That’s the whole trade. I don’t know why folk find it hard.”`
- On day 1: `“You’re new. You’ll want radishes. Everybody wants to start with a melon. Radishes.”`

**Burdock Deepdelve (soil, garden rubble, the crack).**
- First pair of beds: `“There’s good earth under there. It’s only been sat on. We’ve all been sat on. Take that end.”`
- Second: `“Thyme, look, still going, under a wall. I don’t know who told it to. I’d like to shake their hand.”`
- Third: `“That’s the last of it. I’ve been frightened of this bit. It’s just dirt, isn’t it? It’s lovely dirt.”`
- About the crack: `“I was down there that night. I felt it go, right under my feet, like a string on a fiddle. I’ve not said that to anyone. Pass the spade.”`
- After the fifth lamp: `“I went down and put my ear to it. It’s humming. I hummed back. You would have, too.”`

**Marigold Puddleby (suppers).**
- `“I’ve never once burned the soup. It’s a lonely sort of record.”`
- `“Bring me anything. Not that. Oh, go on, that.”`
- `“You can tell a sad kitchen by how clean it is. Drop something, love.”`
- `“There’s a knack to cooking for forty. You cook for ten and look stern.”`
- When a new recipe opens: `“Write this down. No, don’t, you’ll get soup on it. Just stand here and watch.”`

**Jeff the Puzzler, and Ffej (pieces).** Ffej agrees by saying it backwards, or by being asleep.
- `“The world broke into pieces. I keep finding them in what you mend.”`
- `“This one was in the wall at {place}. It’s a corner. I had a little sit down.”`
- `“Two that fit! I heard it from the next room!”`
- `“Nobody’s lost a piece. They’ve only lost where it goes.”`
- Ffej found in a crate: `“Ffej!” says Jeff. “I’ve been looking for you since breakfast!” Ffej holds up a biscuit. It isn’t this morning’s.`
- A free Polish: `Ffej has breathed on one of your pieces and rubbed it on a sleeve. It’s better. Nobody knows how.`

---
## 12. Morning card: one Wren line

Only when the card has no goal of its own to show. No line twice in a week. Weather lines need their weather.

- Any: `“I sharpened the pencil. That’s me done till lunch.”`
- Any: `“Somebody left a pie on my cart. No note. I’ve eaten the evidence.”`
- Any: `“I measured the plank at Mossbottom. It’s a very good plank. I’ll be sorry to see it go.”`
- Any: `“A snail overtook me. I was drawing. It was not.”`
- Any: `“I counted eleven chimneys from the hill and eight had smoke. Last month I’d have written that the other way round.”`
- Any: `“You were up before the birds. I asked them. They’re a bit put out.”`
- Rain: `“It’s raining on the garden for you. I’d have a biscuit.”`
- Fog: `“Fog. I’ve drawn it. It took no time at all.”`
- Snow: `“Snow. Two sets of boots going to the mill, one set coming back. I’m told that’s good news.”`
- Sun: `“Sun. Everybody’s put their blankets out at once. It looks like a very soft invasion.”`
- Ripe crops: `“Something’s ripe. I could smell it from the road, and I’ve got a cold.”`
- Someone came home yesterday: `“There was a light in {place} until very late. Nobody was working. They were just up.”`
- A place is waiting for goods: `“{place} asked after you. Well, they asked after {item}. But they asked nicely.”`
- 3 or more real days away: `“Oh, good. I’d told everybody you were having a lie down.”`

---
## 13. Small texts

- The Mend sheet's step names: `Clear` · `Build` · `Stock` · `Bring them home`. Kinds of step 4, one help line: search `Find it, and take it to where they’re waiting.` · walk `You needn’t bring anything. Just turn up.` · supper `Bring something you cooked. Nobody talks on an empty stomach.` · calm `Something Rattled is in the way. It’s frightened too.` · game `They’ll come if you beat them at their own game. It’s a point of honour.`
- Out of work blocks today: `That’s three good goes today. The hammer’s hot. Put it down.`
- Out of energy: `Your arms have resigned. Eat something, or sleep.`
- Clear, a miss: `It’s clear, more or less. So is the skin off one knuckle.` · Clear, a win: `Clean as anything. Somebody clapped, then pretended they hadn’t.`
- Great Repair jar: `{have} of {need} Petals in the jar.` · full: `The jar’s full. The lid won’t go on. Nobody minds.`
- Great Repair not open yet: `Mend more of {area} first: {pct} of 70%.`
- Fight, creature calmed: `It looks round, as if it had only just come in.` · seen off: `It remembers something it has to do elsewhere.` · you lose: `You sit down for a bit. It lets you. It isn’t wicked.`
- A torn letter, one half: `Half a letter. The other half is somewhere.` · both: `The two halves fit. You read it again from the start.`
- Nothing on the Story page yet: `Wren is sharpening the pencil.`

## 14. Notes for the pasters

- `mend_home.txt`, first words at the door: the curly quotes are in the data. Do not add a second pair. line_before / line_after have none: the page adds them.
- Letter 6 (`page:letter-6-a` in the first region, `6-b` in the last) is meant to stay half a letter for 80 levels. Do not hint at who wrote it.
- The finale letter in `journey_chapters.txt` and the scene in part 10 both have Clover's line. Show the scene first, then the letter, or only the letter.

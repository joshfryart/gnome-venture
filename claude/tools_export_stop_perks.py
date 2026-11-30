#!/usr/bin/env python3
"""Write game/includes/data/stop_perks.txt (the lasting-marks catalogue read by game/includes/stop_marks.php): all 540 perks.

    python3 claude/tools_export_stop_perks.py                         # stop names only (loc slug column '-')
    python3 claude/tools_export_stop_perks.py --db game/data/game.sqlite   # also fills the location slug; lists unmatched stops

Sources: the four perk files through tools_audit_stop_perks.parse_all() (the audit's corrections are already in those files),
claude/proposal-perk-impact.csv (impact estimate, value points per game day). Stop types of the Maplewold set come from the
"Stop | Type | Why" table of proposal-stop-perks.md section 5; the region files carry a Type column.

Row: key | region | stop | loc slug | type | bar | icon | name | effect | family | class | scope | size | impact | hook
- key: the perk name as a slug (unique; stored in stop_marks.perk_key, so it never changes once shipped)
- class: W world, P place, D daily charge, F flag
- scope: '/'-separated key=value list in the act "when" grammar (stop_marks.php MARK_SCOPE_KEYS); '-' = none.
  `here` as a value = the perk's own stop; a from / to / at value may also be a location slug (v-ea-1-3 = Poppywell). trig= (daily charges) and page= (flags) say where a hook goes.
- size: the number in the family's unit, sign = direction (-2 = 2% less walk time); daily charges 1, A4 its coins, flags 0
- hook: site = wired at its game site (stop_mark_hooks.php, stop_mark_charges.php); page = a flag shown on its page's strip;
  todo = its hook is not built yet (HOOK_TODO), so the perk never fires
"""
import csv
import os
import re
import sqlite3
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import tools_audit_stop_perks as A   # noqa: E402

ROOT = os.path.dirname(A.CL)
OUT = os.path.join(ROOT, 'game', 'includes', 'data', 'stop_perks.txt')
F_CSV = os.path.join(A.CL, 'proposal-perk-impact.csv')
LANDS = ('forest', 'grassland', 'coast', 'mountain', 'desert', 'wetland', 'tundra', 'island', 'rainforest')
BAD_WEATHER = 'rain,storm,snow,frost,fog,wind'

# The Maplewold set has no Scope column: the conditions of its numeric perks, written from section 5's effect text.
MAIN_SCOPE = {
    'The Straightened Signpost': 'region=NA/land=forest,grassland,wetland',
    'Second Breakfast': 'dp=dawn,day/group=homecooked',
    'A Bed With Your Name On': 'type=inn',
    'Tidy Skeps': 'group=flower,herb,fruit',
    'Honey in the Tea': 'group=tea,drink,sweet',
    'Greased Wheel': 'group=grain',
    "Miller's Pinch": 'items=oats,lentil,soybean,kidney-bean',
    'Dry Woodpile': 'group=trail',
    "Squirrel's Arithmetic": 'land=forest,grassland',
    'Sawdust Mulch': 'we=sun,cloud,heat,wind',
    'Sound Nets': 'group=energy',
    'Catch of the Day': 'group=fish,find,dish',
    'Beacon Basket, Refilled': 'region=NA',
    "Watcher's Flask": 'we=' + BAD_WEATHER,
    'Scrubbed Pools': 'type=spring',
    'Warm to the Bones': 'we=' + BAD_WEATHER,
    "This Year's Stone": 'region=NA/land=mountain,tundra',
    'Goat-Track Pickings': 'region=NA/land=mountain,tundra,coast,wetland',
    'Packed by the Cook': 'group=homecooked',
    'Tailwind': 'we=wind,storm,rain,snow,frost,fog',
    'Hop-Yard Hum': 'group=food,drink',
    'Stacked Birch': 'group=syrup,sweet,preserve,drink',
    'Brim-Full Bucket': 'group=regrow',
    'Oatcake for the Road': 'at=here',
    'Spring-Boiled Egg': 'at=here',
}
GROUP_WORDS = {   # effect words -> item group (region files; families that act on a kind of item)
    'fish': 'fish', 'tea': 'tea', 'teas': 'tea', 'soup': 'soup', 'soups': 'soup', 'stew': 'stew', 'stews': 'stew',
    'bread': 'bread', 'breads': 'bread', 'bakes': 'bake', 'syrup': 'syrup', 'syrups': 'syrup', 'sweets': 'sweet',
    'spices': 'spice', 'dried': 'dried', 'pickles': 'pickle', 'preserves': 'preserve', 'juices': 'juice', 'drinks': 'drink',
    'egg': 'egg', 'flowers': 'flower', 'seeds': 'seed', 'tools': 'tool',
}
GROUP_FAMS = {'F01', 'F02', 'F06', 'F07', 'F08'}


# hook=todo perks (the catalogue's hook column): all six were built 2026-11-29 (perk plan s4), so none are left.
HOOK_TODO = set()


# Scope overrides applied last (perk plans 2026-11-29, claude/perk-plans/). key -> full scope string.
SCOPE_FIX = {
    'fiddle_in_the_corner': 'region=NWE/land=forest,coast/act=stop',
    'ridge_top_stories': 'region=EE/land=forest,mountain/act=stop',
    'fritters_while_you_wait': 'region=MENA/land=coast,desert/act=stop',
    # 2.9.89 owner decision: Known at the Stalls' leaf shows on ALL stalls (Market Day, festival, stop stalls, haven pantries), not only shop shelves
    'known_at_the_stalls': 'page=shops,stalls',   # text: FLAG_TEXT_FIX
    'liana_rope_triple_plaited': 'region=WCA/land=grassland,rainforest/act=stop',
    'it_says_it_back': 'region=ESA/land=grassland,mountain/act=stop',
    'after_the_downpour': 'region=SEA/land=coast,rainforest/act=stop',
    'clapsticks': 'region=OC/land=desert,island/act=stop',
    'windbreak_of_stacked_slate': 'from=here/dp=night/land=mountain/heal=trail',
    'quiet_as_low_tide': 'at=here/dp=dawn/heal=rest',
    'relined_ash_pools': 'region=CA/land=grassland,mountain/heal=rest,trail',
    'trimmed_wicks': 'region=NWE/land=forest,coast/heal=rest,trail',
    'rethatched_palm_roof': 'region=CB/land=coast,island/heal=rest,trail',
    'glazed_against_the_pampas_wind': 'region=SA/land=grassland,rainforest/heal=rest,trail',
    'roped_off_nests': 'region=SE/land=mountain,island/heal=rest,trail',
    're_caulked_wooden_tubs': 'region=EE/land=forest,mountain/heal=rest,trail',
    'tiled_pool_regrouted': 'region=MENA/land=coast,desert/heal=rest,trail',
    'roots_off_the_path': 'region=WCA/land=wetland,rainforest/heal=rest,trail',
    'thorn_fence_boma': 'region=ESA/land=grassland,desert/heal=rest,trail',
    'slate_lined_pool': 'region=CSA/land=mountain,wetland/heal=rest,trail',
    'tamarisk_windbreak': 'region=EA/land=forest,desert/heal=rest,trail',
    're_dug_volcano_pool': 'region=SEA/land=coast,island,rainforest/heal=rest,trail',
    'swag_rolled_tight': 'region=OC/land=desert,island/heal=rest,trail',
    'shrimp_paste_jar': 'to=here/land=coast',
    'dice_on_a_saddle_blanket': 'from=here/dp=night/kind=chat',
    're_roped_crag_path': 'from=here/tokind=lair',
    'scarab_charm_over_the_door': 'from=here/tokind=lair',
    'singed_boot_rack': 'from=here/tokind=lair',
    'web_brushed_rafters': 'from=here/tokind=lair',
    'wolf_watch_rail': 'from=here/tokind=lair',
    # Perk plan s3 (claude/perk-plans/s3-walk-time.md): "both ways" walks name both stops (a from / to / at value may be a location slug), the first find of a walk
    'tarred_flat_bottom': 'from=here,v-ea-1-3/to=here,v-ea-1-3',
    'outrigger_lashed_tight': 'from=here,v-oc-1-3/to=here,v-oc-1-3/we=storm,wind',
    'salt_crusted_catch': 'from=here/trig=first_find_on_a_walk',
}


# Perk plan s4 (claude/perk-plans/s4-charges-and-todo.md): charges, the six todo perks, region-wide scopes. key -> (effect or None, scope or None).
# None keeps what the catalogue (or an earlier override) gave. Applied last.
CHARGE_FIX = {
    'cedar_shaving_broom': ('Once a day, the first craft act you do at Cragmead or anywhere else in the Dunewhisper gives one of its ingredients back', 'region=MENA/trig=craft_ingredients_back'),
    'fire_watch_basket': (None, 'delve=fynbos_fire_trails/trig=torch_step_in_a_named_delve'),
    'lamp_at_the_caravan_gate': (None, 'delve=snowleopard_ledges/trig=torch_step_in_a_named_delve'),
    'supper_on_a_banana_leaf': ('Once a day, the first dish you cook while you are anywhere in the Monsoon Tangle gives one ingredient back (served on Canopyford\'s banana leaf)', 'region=SEA/trig=first_dish_cooked'),
    'trued_boomerang': ('Once a day, when a walk in the Coralscatter turns up nothing between two stretches, your gnome looks once more (Oasiswick\'s boomerang comes back)', 'region=OC/trig=an_empty_walk_find'),
    'bakers_peel': ('Once a day, the first bread you cook (a loaf, buns, flatbread and the like) comes out with one extra (Windburrow\'s peel)', 'group=bread/trig=first_dish_cooked'),
    'says_it_back_twice': (None, 'region=SE/trig=lost_contest_replay'),
    'the_baboon_has_your_towel': (None, 'region=ESA/trig=lost_contest_replay'),
    'bowl_under_the_bridge': ('Once a day, the first crop you give to a villager at any stop in Birchbramble Steppe is not used up (Mossknoll\'s bowl)', 'region=EE/trig=first_gift_to_the_stops_folk'),
    'ash_baked_eggs': (None, 'region=SE/trig=first_dish_eaten_cooked_at_the_stop'),
    'banana_leaf_thatch': (None, 'region=ESA/land=grassland/trig=first_walk_from_to_the_stop'),
    'caulked_delta_boat': (None, 'region=CSA/land=wetland/trig=first_walk_from_to_the_stop'),
    'saddle_on_the_rail': (None, 'region=SA/land=grassland,desert/trig=first_walk_from_to_the_stop'),
    'tent_ropes_against_the_wind': (None, 'region=MENA/land=desert/trig=first_walk_from_to_the_stop'),
    'the_cold_plunge': ('Once a day, your first walk after a rest act at the Northern Lights Sauna costs 1 less energy', 'after=rest_here/trig=first_walk_from_to_the_stop'),
    'stile_over_the_hedge': (None, 'to=here/trig=first_walk_from_to_the_stop'),
    'flatbread_for_the_pocket': (None, 'from=here/trig=first_walk_from_to_the_stop'),
    'watchers_trail_mix': ('Once a day, the first walk that starts at Flintburrow (the road up to Condor\'s Crag too) costs 1 less energy', 'from=here/trig=first_walk_from_to_the_stop'),
    'salt_crusted_catch': ('Once a day, the first thing you find on a walk that starts at Salthollow comes with one pinch of sea salt (sea-salt) in your satchel', None),
    'new_rope_on_the_well': ('Once a day, the first craft act at Poppywell that costs energy costs 1 less (cooking acts are craft acts)', None),
    'pebble_in_the_boot': ('1 in 20 chance a walk between two places turns up a coin when you arrive', None),
    'marigold_for_the_teapot': ('First visit to the Floating Flower Market each day: one marigold (cut-marigold)', None),
}


def hook_of(key, cls):
    return 'todo' if key in HOOK_TODO else ('page' if cls == 'F' else 'site')


PLACE_KEYS = {'region', 'items', 'from', 'to', 'at', 'delve'}


def place_key(p):
    """A place perk whose Scope cell names no place: its delve (torch), else from / to / at its own stop."""
    m = re.search(r'torch step in (?:the )?(.+)$', p.effect)
    if p.fam == 'F21' and m:
        return 'delve=' + slug(m.group(1))
    k = A.scope_keys(p) & {'from', 'to'}
    return (sorted(k)[0] if k else 'at') + '=here'


def slug(s):
    return re.sub(r'[^a-z0-9]+', '_', s.lower().replace("'", '').replace('’', '')).strip('_')[:40]

# s2-stalls (claude/perk-plans/s2-stalls.md): stall perks moved onto the region's market town shop, text says so. key -> (effect, scope)
STALL_FIX = {
    'thirteen_ears_to_the_dozen': ('Stalls at Maizehollow Market pay 2% more for what you sell', 'region=CA'),
    'repainted_stall_numbers': ('Stalls at Maizehollow Market charge 2% less', 'region=CA'),
    'patched_awnings': ('Stalls at Mistmoor Market pay 2% more for what you sell', 'region=NWE'),
    'leek_by_the_yard': ('Stalls at Mistmoor Market charge 2% less', 'region=NWE'),
    'restitched_sailcloth_shade': ('Stalls at the Sunsprinkle Isles Market pay 2% more for what you sell', 'region=CB'),
    'reef_fish_on_the_coals': ('Stalls at the Sunsprinkle Isles Market charge 2% less', 'region=CB'),
    'salt_blocks_squared': ('Stalls at the Rainroot Reaches Market pay 2% more for what you sell', 'region=SA'),
    'caravan_sacks': ('Stalls at the Rainroot Reaches Market charge 2% less', 'region=SA'),
    'swept_colonnade': ('Stalls at Olivewhistle Shore Market charge 2% less', 'region=SE'),
    'oil_jar_shelf': ('Stalls at Olivewhistle Shore Market pay 2% more for what you sell', 'region=SE'),
    'sunflower_husk_sweep': ('Stalls at Birchbramble Steppe Market pay 2% more for what you sell', 'region=EE'),
    'whitewashed_arcade': ('Stalls at the Dunewhisper Market pay 2% more for what you sell', 'region=MENA'),
    'last_basket_of_the_day': ('Stalls at the Dunewhisper Market charge 2% less', 'region=MENA'),
    'laterite_kerb_stones': ('Stalls at the Greatcanopy Market pay 2% more for what you sell', 'region=WCA'),
    'red_ochre_stall_posts': ('Stalls at Thornacre Savanna Market pay 2% more for what you sell', 'region=ESA'),
    'restrung_awnings': ('Stalls at Spicepeak Market pay 2% more for what you sell', 'region=CSA'),
    'picketed_caravan_line': ('Stalls at Spicepeak Market charge 2% less', 'region=CSA'),
    'napa_by_the_cartload': ('Stalls at Blossomreach Market pay 2% more for what you sell', 'region=EA'),
    'sea_salt_pans': ('Stalls at Blossomreach Market charge 2% less', 'region=EA'),
    'patched_tarpaulins': ('Stalls at the Monsoon Tangle Market charge 2% less', 'region=SEA'),
    'crated_starfruit': ('Stalls at the Monsoon Tangle Market pay 2% more for what you sell', 'region=SEA'),
    'seed_tin_with_a_tight_lid': ('Stalls at the Coralscatter Market charge 2% less', 'region=OC'),
    'smoked_over_alder': ('Fish sell for 3% more at Mistmoor Market, where Spraywell smokes them', 'region=NWE/group=fish'),
    'scoured_salt_scales': ("The Sunsprinkle Isles Market pays 3% more for sea salt and shells (sea-salt, spiral-shell), weighed on Saltgate's scales", 'region=CB/items=sea-salt,spiral-shell'),
    'smoke_rack_of_marsh_fish': ("Birchbramble Steppe Market pays 3% more for perch and minnows (perch, minnow) off Reedby's smoke-rack", 'region=EE/items=perch,minnow'),
    'smoked_catfish_basket': ("The Greatcanopy Market pays 3% more for smoked and dried goods, packed in Fenmead's baskets", 'region=WCA/group=dried'),
    'tilapia_on_a_reed': ("Thornacre Savanna Market pays 3% more for golden carp and trout (golden-carp, trout), strung on Bogmead's reeds", 'region=ESA/items=golden-carp,trout'),
    'bailed_out_flower_boat': ("Spicepeak Market pays 3% more for flowers you sell, brought by the Floating Flower Market's boats", 'region=CSA/group=flower'),
    'bailed_and_balanced': ("The Monsoon Tangle Market pays 3% more for dishes you sell, brought by the Floating Market's boats", 'region=SEA/group=dish'),
    'press_stones_rolled_home': ('Olive and grape seeds at Olivewhistle Shore Market cost 3% less (olive-seed, grape-seed)', 'region=SE/items=olive-seed,grape-seed'),
    'preserved_lemon_jar': ('Cumin and sesame seeds at the Dunewhisper Market cost 3% less (cumin-seed, sesame-seed)', 'region=MENA/items=cumin-seed,sesame-seed'),
    'crates_on_the_quay': ("Once a day, the first seed you buy at any stall in Olivewhistle Shore comes with one extra (Driftmead's crates)", 'region=SE/trig=first_buy_at_the_stops_stall'),
    'grilled_fish_night': ("The first thing you sell each day at the Greatcanopy Market pays 2 coins more (Driftglen's grill)", 'region=WCA/trig=first_sale_at_the_stops_stall'),
    'noodles_sold_from_the_wok': ('The first dish you sell each day at the Monsoon Tangle Market pays 2 coins more', 'region=SEA/group=dish/trig=first_sale_at_the_stops_stall'),
}


# Perk plan s6a (claude/perk-plans/s6a-flags-shops-stop-today.md): the A5 flag texts that now say what the page really shows. key -> effect (scope unchanged).
FLAG_TEXT_FIX = {
    'known_at_the_stalls': 'Shop shelves and every stall put a small leaf on anything you have never owned',   # 2.9.89: all stalls (SCOPE_FIX)
    'measured_twice': 'Stop checks also show the number you need to roll on the die',
    'rehung_echo_bell': 'Stop checks show your bonus in the stat they test',
    'an_opinion_on_every_fish': 'The Today page also shows the weather the day after tomorrow',
    'smells_rain_coming': 'The Today page shows how many game days are left until the weather changes',
    'conch_telegraph': "The Today page shows the sea on the Isles as calm, choppy or rough, from the game day's weather there",
    'town_criers_second_wind': 'The Today page lists the Mistmoor stops where you have not done anything yet this game day',
    'stallholders_wink': 'Shop shelves in every town put a small olive on seeds, crops and flowers native to the region you are standing in',
    # perk plan s6b (claude/perk-plans/s6b-flags-routes-world-other.md): route menu, satchel, World map and other pages
    'a_long_way_in_both_directions': 'The route menu shows the recommended level of the place at the far end',
    'canoes_counted_home': 'The route menu shows the kind of land a walk crosses, which decides its creatures and finds',
    'harbour_masters_log': 'The route menu shows, for each road, the game day you last walked it to the end',
    'the_waterfall_carries_a_tune': 'The route menu marks a way to an Isles wonder you have not tried yet today',
    'counted_goatbells': "Your satchel shows on each gatherable's tile the landscapes it is found in",
    'grafters_label': 'Your satchel shows how long ago you last got each seed',
    'nose_for_masala': 'Your satchel names the dishes you hold every ingredient for and puts a small ladle on those ingredients',
    'reads_the_weave': "Your satchel shows on each crop's tile the region it is native to",
    'shell_weight_scales': "In a town, your satchel shows what each thing would sell for at that town's shop",
    'old_herbalists_almanac': 'Seeds in your satchel show how a garden in the region you are standing in would change their growing time',
    'answered_beacon': 'The World map lists your three bars at every stop of the region you are looking at',
    'star_counters_chart': 'The World map lists how many game days it is since you last stopped at each stop of the region you are looking at',
    'thar_she_blows': 'The world map shows the regions where the wind is up today',
    'songline_hummed_back': 'On the Red Rock Songlines, the route menu marks with a dot the kinds of room you walked into there on earlier runs',
    'a_vow_against_repeating_yourself': 'Villager chats tell you when a line is one you have heard before',
    'guinea_fowl_alarm': 'Your garden marks every bed that had a pest today or the game day before',
    'night_scented_bed': 'Your garden marks the beds whose weeds will need pulling within the next 24 garden hours',
    'sundial_on_the_quay': 'Your garden shows on each bed how long its watering lasts: in hours, or until you sleep with the game clock on',
    'first_flush': 'The tea menu shows, beside each tea you can brew, how its boost differs from the cup you are on',
    'mill_clock_regular': 'Your recipe book shows how long until your next busy cooking pot is done',
    'the_best_view_in_the_hollow': 'Your Tea Journal marks the named teas still to find that you already hold every part for',
    # perk plan s7 (claude/perk-plans/s7-looks-flags-and-art.md): the A6 looks texts that now say what the picture really shows
    'jade_wings_over_the_water': 'A jade dragonfly hovers over your garden for a day after you water (looks only)',
    'egret_on_the_buffalo': 'After rain an egret stands in your garden (looks only)',
    'swallowtail_hour': 'At midday a swallowtail rests in your garden while something grows there (looks only)',
    'dominoes_under_the_sea_grape': 'A set of dominoes sits on a table in your garden (looks only)',
    'woven_basket_lid': 'A woven Savanna basket sits on your hovel shelf (looks only)',
    'amber_bead_on_a_string': 'An amber bead on a string hangs by your hovel door and glows at dusk (looks only)',
    'mended_wind_vane': 'A weathercock outside your hovel window turns with the wind (looks only)',
    'stork_wheel_back_on_the_pole': 'A stork nests outside your hovel window in spring and summer (looks only)',
    'gull_proof_hat': 'On coast walks, gulls circle your gnome on the route map but never land (looks only)',
    'cross_stitch_awning': 'Your Perks card gets a red and black cross-stitch border (looks only)',
    'drinks_through_its_feet': "Your passport shows on each region's page how many stamps are left and what filling the page pays",
}


def main_types():
    sec = A.read(A.F_MAIN).split('## 5.', 1)[1]
    out = {}
    for ln in sec.splitlines():
        c = A.cells(ln) if ln.startswith('| ') else []
        if len(c) == 3 and c[1] in ('market', 'mill', 'inn', 'shrine', 'jetty', 'herb', 'workshop', 'orchard', 'ferry', 'tower', 'spring', 'camp'):
            out[A.norm_stop(re.sub(r'\s*\(NEW\)', '', c[0]))] = c[1]
    return out


def size_num(p):
    s = p.size.strip()
    if p.cls == 'F':
        return '0'
    if p.fam == 'A4':
        m = re.match(r'(\d+)\s*coin', s)
        return m.group(1) if m else '1'
    if p.cls == 'D':
        return '1'
    m = re.match(r'([+-]?)(\d+)', s)
    if not m:
        raise SystemExit(f'no size: {p.name} {s!r}')
    return ('-' if m.group(1) == '-' else '') + m.group(2)


# Perk plan s5 (claude/perk-plans/s5-conditions-and-typos.md): conditions the text names. key -> (effect or None, scope or None).
COND_FIX = {
    'drum_skins_pulled_tight': (None, 'at=here/fest=1'),
    'pandanus_rope_rails': (None, 'from=here/tag=fish,gather'),
    'one_very_small_brush': (None, 'at=here/kind=check/tag=craft'),
    'roof_cloth_stretched_tight': ('Haggling and trading checks at the Spice Souk are 3% kinder', 'at=here/kind=check/tag=trade'),
    'dry_bedding_in_the_wet': (None, 'from=here/we=cloud,rain,storm,frost,heat,wind,fog,snow'),
    'mossy_pool_lip_scrubbed': (None, 'at=here/se=autumn,winter'),
    'steam_up_to_the_chin': (None, 'we=rain,storm,frost,snow/at=here'),
    'capped_bore_no_leaks': (None, 'from=here/we=heat,sun,cloud'),
    'rooftop_bed_under_the_stars': (None, 'we=heat,wind,sun/at=here'),
    'relined_rift_pool': ('Rest acts at Pinecombe give 1 more energy at dawn', None),
    'storm_lantern_rehung': (None, 'delve=sea_cave_smugglers_run'),
    'root_lantern_rehung': (None, 'delve=mangrove_root_maze'),
    'reblown_lamp_glass': (None, 'delve=anaconda_hollows'),
    'bridge_walkers_lamp': (None, 'delve=the_canopy_bridges'),
    'wall_walkers_lamp': (None, 'delve=the_long_wall_walk'),
    # s4 owns the marigold text; same value here until its CHARGE_FIX lands (plan decision D14)
    'marigold_for_the_teapot': ('First visit to the Floating Flower Market each day: one marigold (cut-marigold)', None),
}


# Perk rounding (claude/perk-rounding-decision.md, 2.9.89): these families move their number by at least 1 unit when the perk fires
# (stop_mark_hooks.php mark_more / mark_less). family -> (regex of the percent phrase in the effect, words inserted after it).
# Applied last to W and P rows, after every other override.
ROUND_UP = {
    'F01': (r'\d+% more(?: for (?:what you sell|perch and minnows|golden carp and trout|sea salt and shells|flowers you sell|smoked and dried goods|dishes you sell))?(?: \([a-z0-9, -]+\))?', ', at least 1 coin'),
    'F02': (r'\d+% less(?: \([a-z0-9, -]+\))?', ', at least 1 coin'),
    'F03': (r'\d+% more XP', ', at least 1 XP'),
    'F04': (r'\d+% more garden XP', ', at least 1'),
    'F05': (r'\d+% less time', ', at least 1 minute less'),
    'F06': (r'\d+% faster', ', at least 1 second faster'),
    'F07': (r'\d+% more energy', ', at least 1 energy'),
    'F08': (r'\d+% longer', ', at least 1 minute longer'),
    'F09': (r'(?:heals? \d+% more|\d+% stronger)', ', at least 1 health point'),
    'F12': (r'\d+% longer', ', at least 1 second longer'),
    'F15': (r'\d+% more coins', ', at least 1 coin'),
    'F18': (r'\d+% less', ', at least 1 coin less'),
    'F19': (r'\d+% better chance to spot hidden things', ', at least 1 in 100 more'),
}
# Families whose typical base is so small that the minimum of 1 is the whole effect (median: stop act XP 5, dish energy 5,
# stop act coins 12, spot chance 14): the stated figure rises to the cap a single perk of its class may reach
# (W: the family's world cap in stop_marks.php MARK_FAMILIES, P: MARK_PLACE_STACK). (family, class) -> new size.
# The world rows of one family together stay within its world cap (tests/stop_marks.php "the budget"): F03 has two, so SIZE_RAISE_KEY shares its 5.
SIZE_RAISE = {
    ('F03', 'P'): 2,
    ('F07', 'W'): 5, ('F07', 'P'): 4,
    ('F15', 'W'): 8, ('F15', 'P'): 4,
    ('F19', 'W'): 4, ('F19', 'P'): 4,
}
SIZE_RAISE_KEY = {'up_with_the_lark': 2, 'tailwind': 3}   # F03 world rows: 1 + 2 -> 2 + 3 = the world cap 5


def round_up_text(key, fam, cls, eff, size):
    """(effect, size) after the 2.9.89 rounding rule: the raised figure (SIZE_RAISE) and the 'at least 1' words (ROUND_UP)."""
    if fam not in ROUND_UP or cls not in ('W', 'P'):
        return eff, size
    rx, words = ROUND_UP[fam]
    new = SIZE_RAISE_KEY.get(key, SIZE_RAISE.get((fam, cls)))
    if new is not None:
        n = abs(int(size))
        if new < n:
            raise SystemExit(f'SIZE_RAISE would lower {fam} {cls}: {n} -> {new}')
        size = ('-' if size.startswith('-') else '') + str(new)
        eff, k = re.subn(r'\b%d%%' % n, f'{new}%', eff, count=1)
        if k != 1:
            raise SystemExit(f'no {n}% in {eff!r}')
    m = list(re.finditer(rx, eff))
    if len(m) != 1:
        raise SystemExit(f'ROUND_UP {fam}: {len(m)} matches in {eff!r}')
    e = m[0].end()
    return eff[:e] + words + ('' if e == len(eff) or eff[e] in ',.' else ',') + eff[e:], size


def scope_of(p):
    parts = []
    if p.file == A.F_MAIN:
        if p.name in MAIN_SCOPE:
            parts.append(MAIN_SCOPE[p.name])
    else:
        txt = p.scope
        crops = re.search(r'items=local:`?\s*([a-z0-9, -]+)', txt)
        for k, v in re.findall(r'`?([a-z]+)=([^`\s]*)`?', txt):
            if k == 'items':
                continue
            parts.append(f'{k}={v or "here"}')
        if crops:
            parts.append('items=' + ','.join(x.strip() for x in crops.group(1).split(',') if x.strip()))
        elif p.cls in ('P', 'D') and A.crop_scoped(p):
            parts.append('items=' + ','.join(sorted(A.crops_in(p.effect, p.region))))
        if p.cls == 'D' and re.search(r'\bhere\b', txt):
            parts.append('at=here')
        if any(x.startswith('region=') for x in parts) and not any(x.startswith('land=') for x in parts):
            lands = [w for w in LANDS if re.search(r'\b' + w + r'\b', p.effect.lower())]
            if lands:
                parts.append('land=' + ','.join(lands))
        if p.fam in GROUP_FAMS:
            groups = sorted({g for w, g in GROUP_WORDS.items() if re.search(r'\b' + w + r'\b', p.effect.lower())})
            if groups:
                parts.append('group=' + ','.join(groups))
        for k, rx in (('we', r'\b(rain|rainy|wind|windy|snow|snows|frost|fog|heat|hot|sunny|storm)\b'), ('dp', r'\b(dawn|dusk|night|by day)\b')):
            if not any(x.startswith(k + '=') for x in parts):
                found = sorted({'day' if m == 'by day' else re.sub(r'(y|s)$', '', m).replace('hot', 'heat').replace('sunn', 'sun')
                                for m in re.findall(rx, p.effect.lower())})
                if found and p.cls != 'F':
                    parts.append(f'{k}=' + ','.join(found))
        if p.cls == 'P' and not any(x.split('=')[0] in PLACE_KEYS for x in parts):
            parts.append(place_key(p))
    if p.cls == 'D':
        trig = A.trigger_of(p)[0]
        parts.append('trig=' + slug(trig or 'other'))
    if p.cls == 'F':
        parts.append('page=' + slug(A.ui_of(p)[0]))
    return '/'.join(parts) or '-'


def main():
    db = None
    if '--db' in sys.argv:
        db = sqlite3.connect(sys.argv[sys.argv.index('--db') + 1])
    perks = A.parse_all()
    if A.errors or len(perks) != 540:
        raise SystemExit(f'audit parse: {len(perks)} perks, errors {A.errors[:3]}')
    impact = {}
    with open(F_CSV, encoding='utf-8') as f:
        for r in csv.DictReader(f):
            impact[r['id']] = r['value_points']
    types = main_types()
    locs = {}
    if db:
        for s, n in db.execute("SELECT slug, name FROM locations WHERE kind IN ('village', 'market', 'haven')"):
            locs[A.norm_stop(n).lower()] = s
    keys, rows, unmatched = set(), [], set()
    if not set(SCOPE_FIX) <= {slug(p.name) for p in perks}:
        raise SystemExit(f'SCOPE_FIX names no perk: {sorted(set(SCOPE_FIX) - {slug(p.name) for p in perks})}')
    for p in perks:
        k = slug(p.name)
        if k in keys:
            raise SystemExit(f'duplicate key {k}')
        keys.add(k)
        typ = p.type or types.get(p.stop, '')
        if not typ:
            raise SystemExit(f'no stop type for {p.stop}')
        imp = impact.get(f'{p.region}:{p.stop}:{p.bar}')
        if imp is None:
            raise SystemExit(f'no impact row for {p.region}:{p.stop}:{p.bar}')
        loc = locs.get(p.stop.lower(), '-') if db else '-'
        if db and loc == '-':
            unmatched.add(f'{p.stop} ({p.region})')
        eff, scp = STALL_FIX.get(k, (p.effect.replace('|', '/').replace('`', ''), SCOPE_FIX.get(k) or scope_of(p)))
        cfx, csc = COND_FIX.get(k, (None, None))
        eff, scp = cfx or eff, csc or scp
        kfx, ksc = CHARGE_FIX.get(k, (None, None))
        eff, scp = kfx or eff, ksc or scp
        eff = FLAG_TEXT_FIX.get(k, eff)
        eff, size = round_up_text(k, p.fam, p.cls, eff, size_num(p))
        rows.append([k, p.region, p.stop, loc, typ, p.bar.lower(), p.icon, p.name, eff,
                     p.fam, p.cls, scp, size, imp, hook_of(k, p.cls)])
    missing = set(STALL_FIX) - keys
    if missing:
        raise SystemExit(f'STALL_FIX keys not in catalogue: {missing}')
    for x in COND_FIX:
        if x not in keys:
            raise SystemExit(f'COND_FIX key {x} is not a perk')
    for x in CHARGE_FIX:
        if x not in keys:
            raise SystemExit(f'CHARGE_FIX key {x} is not a perk')
    for x in FLAG_TEXT_FIX:
        if x not in keys:
            raise SystemExit(f'FLAG_TEXT_FIX key {x} is not a perk')
    with open(OUT, 'w', encoding='utf-8') as f:
        f.write('# Generated by claude/tools_export_stop_perks.py from the four proposal-stop-perks*.md files: do not edit by hand.\n'
                '# Lasting marks (stop_marks.php): 180 stops x 3 bars = 540 perks. Impact = value points per game day (proposal-perk-impact.csv).\n'
                '# scope keys (stop_marks.php MARK_SCOPE_KEYS): from to at region land type kind group items delve route we dp se tag fest (+ keys other slices add); here = the perk\'s own stop.\n'
                '# we: sun cloud rain storm frost heat wind fog snow; dp: dawn day dusk night; se: spring summer autumn winter; tag: STOP_TAG_WORDS + fish gather; fest=1: a stop calendar day; delve: landmark name, lower case, underscores.\n'
                '# key | region | stop | loc slug (- = matched by name) | stop type | bar | icon | name | effect | family | class W/P/D/F | scope | size | impact | hook\n')
        for r in rows:
            f.write(' | '.join(r) + '\n')
    print(f'{len(rows)} perks -> {os.path.relpath(OUT, ROOT)}')
    if db:
        print('unmatched stops (matched by name at run time once they exist): ' + (', '.join(sorted(unmatched)) or 'none'))


if __name__ == '__main__':
    main()

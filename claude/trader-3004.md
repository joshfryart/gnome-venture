# Trading is worth it (3.0.04)

Code: `game/includes/trade3004.php`; hooks in `market100.php` (npc_order, order_check, order_deliver), `world.php` (sell_price_with_bonus), `shop.php`. Test: `tests/trade_3004.sh`.

## 1. Far orders
The townsfolk order board gets a kind `far`: with chance `trade_far_order_pct` (30) an order asks for a good in `items.category` produce/flower/food/part/forage that some non-Mossbottom shop sells, but no shop in the town's own area and none in Mossbottom (reachable from anywhere, so no trip). Qty 2-4. Pay = max(40, cheapest shelf price x qty x `trade_far_pay_pct`/100) = 160%.
Example: Cut Chrysanthemum (Blossomreach, shelf 39) x3 asked in The Maplewold pays 187 Petals for 117 spent: +70 and a trip.
Pool: the 12 Blossomreach cut flowers plus the 70 area goods (section 4). Seeds are not asked for (the seed ladder gates what a gnome can buy).

## 2. Trader rank (where the perk lives)
No trader calling exists (6 garden callings, each with mentor chapters), the 7-day player perks are retired, Standing is per area. So: rank = number of far orders filled (count of `npc_orders.kind='far'`, no new column). 2 / 6 / 12 filled = rank 1/2/3 = +10 / +20 / +30% (`trade_rank_step_pct` x rank), on every sell price.

## 3. Far buy-back
`trade_far_buyback_pct` = +25% when the shop's area does not sell the good and Mossbottom does not either.

## Formula and cap
price = sell_price x (100 + Journey bonus + rank + far)/100, then min(price, ceiling). Ceiling = `shop_buy_floor` (cheapest shelf price for this gnome after Charm, discounts, season) or, if no shop sells it, max(price without rank/far, base_price). The old floor cut still applies, so selling never beats buying.
Example (test install): Cut Satsuki-type flower, normal sell 35; far shop 44 (+25%); rank 3 local 46 (+30%); rank 3 at a far shop and a 500% Journey bonus: 57 = the shelf price, no more.
Crop, no shop sells it (Horseradish-like, base 36): 17 -> 22 at rank 3, never above 36.
Off switch: `trade_3004_open` = 0 restores old prices and orders.

## 4. Area goods (each area's seed market sells 5 only it sells)
Data `includes/data/area_goods.txt`; shop `<code>-seed-market`; shelf 2.0x-2.4x base (price_min = 2 x base; Josh 2026-12-16: dear on purpose, so buying does not replace growing). All existing crops of that area (produce); none sold in Mossbottom or in another shop. `trade_area_goods_ensure()`: fresh worlds via `import_catalog()`, old worlds via boot step `trade_area_goods` (once; skips an item already on any shelf, so admin stock stays).
Base price in brackets.
| Area | Goods |
|---|---|
| The Maplewold | Wild Rice (41), Raspberry (41), Hops (46), Apple (51), Oats (41) |
| Maizehollow | Chili Pepper (36), Tomatillo (36), Nopal (46), Avocado (51), Papaya (46) |
| Sunsprinkle Isles | Pineapple (46), Guava (51), Plantain (51), Lime (51), Soursop (51) |
| Rainroot Reaches | Passion Fruit (46), Quinoa (41), Cassava (46), Cherimoya (51), Peanut (41) |
| Mistmoor | Rhubarb (41), Lingonberry (46), Leek (36), Blackcurrant (46), Kohlrabi (31) |
| Olivewhistle Shore | Olive (51), Fig (51), Grape (46), Lemon (51), Artichoke (46) |
| Birchbramble Steppe | Buckwheat (31), Elderberry (46), Sorrel (31), Cherry (51), Plum (51) |
| The Dunewhisper | Date (51), Pomegranate (51), Sesame (36), Chickpea (36), Cumin (36) |
| The Greatcanopy | Okra (31), Yam (46), Millet (36), Egusi (41), Hibiscus (36) |
| Thornacre Savanna | Teff (36), Rooibos (41), Tamarind (51), Sorghum (41), Watermelon (41) |
| Spicepeak | Mango (51), Turmeric (41), Ginger (41), Jackfruit (51), Mung Bean (31) |
| Blossomreach | Lotus Root (46), Bamboo Shoot (46), Daikon (31), Persimmon (51), Star Anise (46) (plus its 12 cut flowers) |
| The Monsoon Tangle | Dragon Fruit (46), Rambutan (51), Bitter Melon (36), Lemongrass (36), Rice (41) |
| The Coralscatter | Taro (41), Coconut (51), Kiwi (51), Warrigal Greens (31), Pandanus (51) |

# Trading is worth it (3.0.04)

Code: `game/includes/trade3004.php`; hooks in `market100.php` (npc_order, order_check, order_deliver), `world.php` (sell_price_with_bonus), `shop.php`. Test: `tests/trade_3004.sh`.

## 1. Far orders
The townsfolk order board gets a kind `far`: with chance `trade_far_order_pct` (30) an order asks for a good in `items.category` produce/flower/food/part/forage that some non-Mossbottom shop sells, but no shop in the town's own area and none in Mossbottom (reachable from anywhere, so no trip). Qty 2-4. Pay = max(40, cheapest shelf price x qty x `trade_far_pay_pct`/100) = 160%.
Example: Cut Chrysanthemum (Blossomreach, shelf 39) x3 asked in The Maplewold pays 187 Petals for 117 spent: +70 and a trip.
Pool today: the 12 Blossomreach cut flowers only. Seeds are not asked for (the seed ladder gates what a gnome can buy).

## 2. Trader rank (where the perk lives)
No trader calling exists (6 garden callings, each with mentor chapters), the 7-day player perks are retired, Standing is per area. So: rank = number of far orders filled (count of `npc_orders.kind='far'`, no new column). 2 / 6 / 12 filled = rank 1/2/3 = +10 / +20 / +30% (`trade_rank_step_pct` x rank), on every sell price.

## 3. Far buy-back
`trade_far_buyback_pct` = +25% when the shop's area does not sell the good and Mossbottom does not either.

## Formula and cap
price = sell_price x (100 + Journey bonus + rank + far)/100, then min(price, ceiling). Ceiling = `shop_buy_floor` (cheapest shelf price for this gnome after Charm, discounts, season) or, if no shop sells it, max(price without rank/far, base_price). The old floor cut still applies, so selling never beats buying.
Example (test install): Cut Satsuki-type flower, normal sell 35; far shop 44 (+25%); rank 3 local 46 (+30%); rank 3 at a far shop and a 500% Journey bonus: 57 = the shelf price, no more.
Crop, no shop sells it (Horseradish-like, base 36): 17 -> 22 at rank 3, never above 36.
Off switch: `trade_3004_open` = 0 restores old prices and orders.

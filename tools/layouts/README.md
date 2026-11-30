# PlayerPile layout tools

Development tools that produce `layouts/campaign.json`, the 100 fixed phase layouts of the campaign
(SCOPE section 4.6). Not shipped in the plugin zip (`export-ignore`). Plain Node, no dependencies.

| File | Role |
|---|---|
| `silhouettes.txt` | Flat shapes on the tile grid (at most 7 x 8), editable by hand. |
| `lib/stack.js` | Stacker: builds the layers of a silhouette from a recipe (offsets, thinning). |
| `lib/deal.js` | Deal generator: figures per tile, solvable by construction. **The PHP generator must mirror it.** |
| `lib/rules.js` | Game rules (free tile, 6-slot tray, trios, loss). |
| `lib/solver.js` | "Reasonable player" policy; its win rate is the difficulty score. |
| `lib/prng.js` | mulberry32, same as `mod_playerpuzzle`. |
| `curve.js` | Difficulty curve: target win rate, figure types, tile range, layers, generator parameters. |
| `build.js` | Searches a layout for each phase and writes `campaign.json` (about 3.5 min, deterministic). |
| `validate.js` | CA04/CA10: geometry, 10,000 deals per layout replayed to a win, sawtooth curve. |
| `preview.js` | Draws all layouts as `preview.svg`. |

```sh
node build.js && node validate.js && node preview.js
```

Changing `silhouettes.txt`, `curve.js` or any `lib/` file changes the campaign: rebuild, validate and
review the preview. Changing `lib/deal.js` also changes every deal, so the PHP generator, its test
vectors and `engineversion` must follow.

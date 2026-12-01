# 🕹️ PlayerGames Ecosystem

PlayerPile is part of the **[PlayerGames](https://jeanlucio.github.io/playergames/)** gamification ecosystem for
Moodle. None of the plugins below are required — PlayerPile works standalone.

* **PlayerHUD Block:** XP, levels, inventory, drops, quests and ranking inside each course. PlayerPile can grant and
  spend its items — see [PlayerHUD Integration](#playerhud).
  👉 [github.com/jeanlucio/moodle-block_playerhud](https://github.com/jeanlucio/moodle-block_playerhud)
* **PlayerPuzzle:** the sibling Match-3 RPG activity PlayerPile was derived from (question bank, sceneries, sounds).
  👉 [github.com/jeanlucio/moodle-mod_playerpuzzle](https://github.com/jeanlucio/moodle-mod_playerpuzzle)
* **PlayerGames:** central hub of the ecosystem.
  👉 [github.com/jeanlucio/moodle-local_playergames](https://github.com/jeanlucio/moodle-local_playergames)
* **AI Hub:** shared bring-your-own-key broker for AI features. PlayerPile's generators use it when it is installed
  and has a key, falling back to Moodle's own `core_ai` — see [Third-party Service Disclosure](#third-party).
  👉 [github.com/jeanlucio/moodle-local_aihub](https://github.com/jeanlucio/moodle-local_aihub)

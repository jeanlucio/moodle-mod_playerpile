# 🕹️ Ecossistema PlayerGames

O PlayerPile faz parte do ecossistema de gamificação **[PlayerGames](https://jeanlucio.github.io/playergames/)** para o
Moodle. Nenhum dos plugins abaixo é obrigatório — o PlayerPile funciona sozinho.

* **Bloco PlayerHUD:** XP, níveis, inventário, drops, missões e ranking em cada curso. O PlayerPile pode conceder e
  gastar os itens dele — veja [Integração com o PlayerHUD](#playerhud).
  👉 [github.com/jeanlucio/moodle-block_playerhud](https://github.com/jeanlucio/moodle-block_playerhud)
* **PlayerPuzzle:** a atividade irmã Match-3 RPG da qual o PlayerPile derivou (banco de questões, cenários, sons).
  👉 [github.com/jeanlucio/moodle-mod_playerpuzzle](https://github.com/jeanlucio/moodle-mod_playerpuzzle)
* **PlayerGames:** central do ecossistema.
  👉 [github.com/jeanlucio/moodle-local_playergames](https://github.com/jeanlucio/moodle-local_playergames)
* **AI Hub:** intermediário compartilhado de IA com chave própria. Os geradores do PlayerPile o usam quando ele está
  instalado e tem uma chave, e senão o `core_ai` do Moodle — veja
  [Divulgação de Serviço de Terceiros](#third-party).
  👉 [github.com/jeanlucio/moodle-local_aihub](https://github.com/jeanlucio/moodle-local_aihub)

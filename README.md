# Moodle Mod PlayerPile

![Moodle](https://img.shields.io/badge/Moodle-4.5%2B-orange?style=flat&logo=moodle&logoColor=white)
![License](https://img.shields.io/badge/License-GPLv3-blue?style=flat)
[![PlayerGames Ecosystem](https://img.shields.io/badge/PlayerGames-Ecosystem-6f42c1?style=flat&logo=gamepad&logoColor=white)](https://jeanlucio.github.io/playergames/)
[![Author](https://img.shields.io/badge/by-Jean_Lucio-6f42c1?style=flat)](https://marketplace.moodle.com/user/984)

[![Moodle Plugin CI](https://github.com/jeanlucio/moodle-mod_playerpile/actions/workflows/ci.yml/badge.svg)](https://github.com/jeanlucio/moodle-mod_playerpile/actions/workflows/ci.yml)
[![Last Commit](https://img.shields.io/github/last-commit/jeanlucio/moodle-mod_playerpile?style=flat)](https://github.com/jeanlucio/moodle-mod_playerpile/commits)
[![Open Issues](https://img.shields.io/github/issues/jeanlucio/moodle-mod_playerpile?style=flat)](https://github.com/jeanlucio/moodle-mod_playerpile/issues)

[English](#english) | [Português](#português)

---

## English

**PlayerPile** is a triple tile match activity for Moodle: tiles are stacked in layers, the student sends free tiles
to a 6-slot tray, and three equal tiles vanish. The helps a casual game would sell with ads (extra slot, undo, hint,
shuffle, second chance) are paid here by answering questions from the activity's own bank — imported from the
course's Question Bank, written by hand, or generated with AI and approved by the teacher. "?" tiles ask a question
on the spot, and book tiles open short information written by the teacher, kept on the student's shelf. The
Campaign has up to 10 levels of 10 phases, every deal is solvable and every move is replayed on the server. The grade
is the share of phases won, with a "win N phases" completion rule and a teacher report. The optional companion
`block_playerhud` can grant an item for each phase won and sell a help, a question's hint or one more defeat for an
item.

📚 **[Full documentation](https://jeanlucio.github.io/moodle-mod_playerpile/)** — how to play, questions and
information, Campaign, grade and report, the PlayerHUD integration, accessibility, the anti-cheat design, the
automated test suite with coverage, and third-party service disclosure.

### 🔎 Third-party Service Disclosure

PlayerPile works without any external service. The only features that reach one are the **optional** AI generators
of questions (on *Manage questions*, capability `mod/playerpile:managequestions`) and of information (on *Manage
information*, capability `mod/playerpile:managecards`). When a teacher uses them, the plugin sends a prompt made of
the topic they typed, the number of items requested, the question type (for questions), the interface language and
fixed formatting instructions. No student data and no course content is included. The request goes through the
companion [local_aihub](https://github.com/jeanlucio/moodle-local_aihub) plugin when it is installed and has a key
configured, otherwise through Moodle's own `core_ai` subsystem, so the provider is whichever one the administrator
configured there. If neither is available, or the course has its "Allow AI tools for this course" setting off, the generators are
simply not offered. Generated questions are saved as
pending and never reach a student before the teacher approves them.

Full disclosure:
[Third-party Service Disclosure](https://jeanlucio.github.io/moodle-mod_playerpile/#third-party).

### 📦 Requirements

| Component | Version |
|-----------|---------|
| Moodle    | 4.5 – 5.3 |
| PHP       | 8.1+    |
| PlayerHUD *(optional)* | v1.7.1+ |

### 🛠️ Installation & Configuration

1. Download the `.zip` file or clone this repository.
2. Extract the folder into your Moodle `mod/` directory.
3. Rename the folder to `playerpile` (if necessary).
   Final path:
   `your-moodle/mod/playerpile/`
4. Visit **Site administration > Notifications** to complete installation.
5. Optional: install **[block_playerhud](https://github.com/jeanlucio/moodle-block_playerhud)** for the item
   integration.
6. Add a PlayerPile activity to any course and choose its **Gameplay settings** (and, with a PlayerHUD block in the
   course, its items). Then open **Manage questions** and **Manage information** (in the activity's navigation bar,
   under **More** when they do not fit) to prepare what the "?" and book tiles open.

### 🆘 Support

Found a bug or have a question? Open an issue on the
[issue tracker](https://github.com/jeanlucio/moodle-mod_playerpile/issues).

### 📄 License

This project is licensed under the **GNU General Public License v3 (GPLv3)**.

**Copyright:** 2026 Jean Lúcio

### 🎨 Credits

* **Images:** the tiles and the sceneries were generated with Google Gemini, from original prompts, for PlayerPile and for its sibling PlayerPuzzle. The art direction, the prompts and the review of every image are the author's, who is responsible for the content. The icon is original artwork by the author.
* **Sounds and music:** public domain (CC0). Music: "King's Feast" by [RandomMind](https://opengameart.org/content/medieval-kings-feast), loop version. Effects: "Book place" from [RPG sounds](https://opengameart.org/content/50-rpg-sound-effects) and the confirmation sound from [Interface Sounds](https://opengameart.org/content/interface-sounds), both by [Kenney](https://kenney.nl). Files are converted to MP3 and level-adjusted. See `pix/readme_moodle.txt`.

### 👤 Maintainer

Maintained by [Jean Lúcio](https://github.com/jeanlucio).

[⬆️ Back to top](#english)

---

## Português

O **PlayerPile** é uma atividade de combinar três peças iguais para o Moodle: as peças ficam empilhadas em camadas,
o estudante manda peças livres para uma bandeja de 6 espaços, e três iguais somem. As ajudas que um jogo casual
venderia com anúncios (espaço extra, desfazer, dica, embaralhar, segunda chance) aqui são pagas respondendo a questões
do banco da própria atividade — importadas do Banco de Questões do curso, escritas à mão, ou geradas por IA e
aprovadas pelo professor. Peças "?" fazem uma pergunta na hora, e peças de livro abrem informações curtas escritas pelo
professor, guardadas na estante do estudante. A Campanha tem até 10 níveis de 10 fases, toda distribuição tem solução
e toda jogada é re-simulada no servidor. A nota é a parte das fases vencidas, com regra de conclusão "vencer N fases"
e relatório do professor. O `block_playerhud` companheiro, opcional, pode conceder um item por fase vencida e vender
uma ajuda, a dica de uma questão ou mais uma derrota por um item.

📚 **[Documentação completa](https://jeanlucio.github.io/moodle-mod_playerpile/pt.html)** — como jogar, questões e
informações, Campanha, nota e relatório, a integração com o PlayerHUD, acessibilidade, o desenho anti-trapaça, a suíte
de testes automatizados com cobertura, e a divulgação de serviço de terceiros.

### 🔎 Divulgação de Serviço de Terceiros

O PlayerPile funciona sem nenhum serviço externo. Os únicos recursos que chegam a um são os geradores por IA,
**opcionais**, de questões (em *Gerenciar questões*, capability `mod/playerpile:managequestions`) e de informações (em
*Gerenciar informações*, capability `mod/playerpile:managecards`). Quando o professor os usa, o plugin envia um prompt
composto pelo tema digitado, pela quantidade pedida, pelo tipo de questão (nas questões), pelo idioma da interface e
por instruções fixas de formato. Nenhum dado de estudante nem conteúdo do curso é incluído. O pedido passa pelo plugin
companheiro [local_aihub](https://github.com/jeanlucio/moodle-local_aihub) quando ele está instalado e tem uma chave
configurada, e senão pelo subsistema `core_ai` do próprio Moodle, de modo que o provedor é o que o administrador
configurou ali. Se nenhum dos dois estiver disponível, ou se o curso estiver com a opção "Permitir ferramentas de IA para este curso"
desligada, os geradores simplesmente não são oferecidos. As questões
geradas ficam pendentes e nunca chegam a um estudante antes de o professor aprová-las.

Divulgação completa:
[Divulgação de Serviço de Terceiros](https://jeanlucio.github.io/moodle-mod_playerpile/pt.html#third-party).

### 📦 Requisitos

| Componente | Versão |
|------------|--------|
| Moodle     | 4.5 – 5.3 |
| PHP        | 8.1+   |
| PlayerHUD *(opcional)* | v1.7.1+ |

### 🛠️ Instalação e Configuração

1. Baixe o arquivo `.zip` ou clone este repositório.
2. Extraia na pasta `mod/` do seu Moodle.
3. Renomeie para `playerpile` (se necessário).
   Caminho final:
   `seu-moodle/mod/playerpile/`
4. Acesse **Administração do site > Notificações** para concluir a instalação.
5. Opcional: instale o **[block_playerhud](https://github.com/jeanlucio/moodle-block_playerhud)** para a integração
   com itens.
6. Adicione uma atividade PlayerPile a qualquer curso e escolha as **Configurações de jogabilidade** (e, com um bloco
   PlayerHUD no curso, os itens). Depois abra **Gerenciar questões** e **Gerenciar informações** (na barra de
   navegação da atividade, em **Mais** quando não couberem) para preparar o que as peças "?" e de livro abrem.

### 🆘 Suporte

Encontrou um bug ou tem alguma dúvida? Abra uma issue no
[rastreador de issues](https://github.com/jeanlucio/moodle-mod_playerpile/issues).

### 📄 Licença

Este projeto é licenciado sob a **GNU General Public License v3 (GPLv3)**.

**Copyright:** 2026 Jean Lúcio

### 🎨 Créditos

* **Imagens:** as peças e os cenários foram gerados com o Google Gemini, a partir de prompts originais, para o PlayerPile e para o irmão PlayerPuzzle. A direção de arte, os prompts e a revisão de todas as imagens são do autor, que responde pelo conteúdo. O ícone é arte original do autor.
* **Sons e música:** domínio público (CC0). Música: "King's Feast" de [RandomMind](https://opengameart.org/content/medieval-kings-feast), versão em laço. Efeitos: "Book place" do pacote [RPG sounds](https://opengameart.org/content/50-rpg-sound-effects) e o som de confirmação do [Interface Sounds](https://opengameart.org/content/interface-sounds), ambos de [Kenney](https://kenney.nl). Os arquivos foram convertidos para MP3 e tiveram o volume ajustado. Veja `pix/readme_moodle.txt`.

### 👤 Mantenedor

Mantido por [Jean Lúcio](https://github.com/jeanlucio).

[⬆️ Voltar ao topo](#português)

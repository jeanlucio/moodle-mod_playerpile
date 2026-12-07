# 🔎 Divulgação de Serviço de Terceiros

O PlayerPile funciona sem nenhum serviço externo. O jogo conversa só com o próprio site Moodle.

## Geração opcional por IA

Os únicos recursos que chegam a um serviço externo são os geradores por IA, **opcionais**: de questões, na página
*Gerenciar questões* (capability `mod/playerpile:managequestions`), e de informações, na página *Gerenciar
informações* (capability `mod/playerpile:managecards`). Eles só são oferecidos quando há uma fonte de IA disponível.

* **O que é enviado:** um prompt com o tema digitado pelo professor, a quantidade pedida (no máximo 10), o tipo de
  questão (nas questões), o nome do idioma da interface e instruções fixas de formato. Nenhum dado de estudante nem
  conteúdo do curso é incluído.
* **Para onde vai:** pelo [local_aihub](https://github.com/jeanlucio/moodle-local_aihub) quando ele está instalado e
  tem uma chave configurada, e senão pelo subsistema `core_ai` do próprio Moodle, que respeita a opção "Habilitar
  ferramentas de IA" do curso ou da atividade. O provedor é o que o administrador configurou, com os termos e custos
  dele. A política de IA do Moodle precisa ser aceita antes da primeira geração.
* **O que acontece com a resposta:** ela é tratada como entrada não confiável, validada e escapada. As questões
  geradas ficam *pendentes* e nunca são sorteadas antes de o professor aprová-las; as informações só são salvas quando
  o professor as escolhe.
* **Sem fonte de IA:** os geradores não são oferecidos; todo o resto continua funcionando.
* **Num curso com as ferramentas de IA desligadas:** quando "Permitir ferramentas de IA para este
  curso" (ou "Permitir ferramentas de IA nesta atividade") está desligada (Moodle 5.1+), os geradores não são oferecidos
  e nada é enviado a fonte nenhuma, o AI Hub incluído.

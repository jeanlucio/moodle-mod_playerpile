# 🔐 Segurança e Anti-Trapaça

* **Re-simulação no servidor.** O navegador envia o que o estudante fez — peças pegas e ajudas usadas — e o servidor
  re-simula a fase inteira com as próprias regras, a partir da semente da tentativa, antes de aceitar um checkpoint, uma
  questão, uma informação, uma compra ou o fim da fase. Toque em peça coberta, ajuda que ninguém pagou, ajuda
  bloqueada, uma segunda segunda chance ou uma vitória que não aconteceu são recusados.
* **Questões e informações só quando devidas.** A questão de um trio de "?", ou a informação de um trio de livros, só
  é servida quando a re-simulação mostra o trio formado e ainda não atendido.
* **Questões cegas.** A resposta certa nunca chega ao navegador antes de o estudante responder.
* **Isolamento.** Toda tentativa, questão e informação recebida do navegador é buscada junto da atividade do módulo
  validado e, nas tentativas, do usuário atual; os testes cobrem ids de outra atividade e de outro estudante em todo
  web service.
* **Uma escrita por vez.** Toda escrita roda sob um bloqueio por estudante e atividade, então duas abas não criam duas
  tentativas nem gastam o mesmo item duas vezes.
* **Entrada limitada.** O registro de eventos tem limite explícito por chamada e por fase, e a geração por IA um
  limite por pedido.
* **Saída da IA não é confiável.** Questões e informações geradas são validadas e escapadas, e as questões esperam a
  aprovação do professor.

# 💰 Integração com o PlayerHUD

O [block_playerhud](https://github.com/jeanlucio/moodle-block_playerhud) é um companheiro **opcional**. Quando o curso
tem um bloco PlayerHUD, as configurações da atividade mostram a seção **Integração com o PlayerHUD**, em que o professor
escolhe um item do bloco, e uma quantidade, para cada recurso:

| Recurso | O que acontece |
|---|---|
| Item concedido por fase vencida | Concedido, com o XP dele, na primeira vez que o estudante vence cada fase da faixa de níveis. Fase não se joga de novo, então o prêmio é limitado pelas fases da faixa; o painel de economia do PlayerHUD conta esse total. |
| Item para mais uma derrota permitida | Ao atingir o número máximo de derrotas, o Lobby oferece gastar o item para ganhar mais uma derrota permitida. |
| Item para ver a dica da questão | Com uma questão aberta, o estudante pode gastar o item para ver a dica do professor antes de responder. Pago uma vez por questão sorteada. |
| Item para pagar uma ajuda | Sem ajuda grátis disponível, o jogo oferece pagar a ajuda com o item em vez de responder a uma questão. |

Toda compra é conferida no servidor, contra o estado re-simulado da fase, e o item é gasto pela API do próprio
PlayerHUD na mesma transação que a registra. Os gastos aparecem no relatório e entram no backup, na privacidade e na
redefinição do curso. Um item excluído do bloco desliga o recurso.

Sem o bloco, todos os campos ficam ocultos e a atividade funciona exatamente igual.

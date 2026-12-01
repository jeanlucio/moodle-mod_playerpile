# 💰 PlayerHUD Integration

[block_playerhud](https://github.com/jeanlucio/moodle-block_playerhud) is an **optional** companion. When the course
has a PlayerHUD block, the activity's settings show a **PlayerHUD integration** section where the teacher picks one of
the block's items, and a quantity, for each resource:

| Resource | What happens |
|---|---|
| Item granted for each phase won | Granted, with its XP, the first time the student wins each phase of the level range. A phase is never played again, so the prize is bounded by the phases of the range; the PlayerHUD economy panel counts that total. |
| Item for one more defeat | When the maximum defeats is reached, the Lobby offers to spend the item for one more defeat allowed. |
| Item to see the question hint | With a question open, the student can spend the item to see the teacher's hint before answering. Paid once per question drawn. |
| Item to pay for a help | With no free help left, the game offers to pay the help with the item instead of answering a question. |

Every purchase is checked on the server, against the replayed state of the phase, and the item is spent through
PlayerHUD's own API in the same transaction that records it. The spends are listed in the report and covered by
backup, privacy and course reset. An item deleted from the block turns its resource off.

Without the block, every field is hidden and the activity plays exactly the same.

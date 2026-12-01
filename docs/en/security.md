# 🔐 Security & Anti-Cheat

* **Replay on the server.** The browser sends what the student did — tiles taken and helps used — and the server
  replays the whole phase with its own rules from the attempt's seed before accepting a checkpoint, a question, a card,
  a purchase or the end of the phase. A tap on a covered tile, a help nobody paid for, a blocked help, a second second
  chance or a win that did not happen are refused.
* **Questions and information only when due.** A question for a "?" trio, or a card for a book trio, is served only
  when the replay shows that trio formed and not yet served.
* **Blind questions.** The right answer never reaches the browser before the student answers.
* **Isolation.** Every attempt, question and card received from the browser is looked up together with the activity
  of the validated course module and, for attempts, the current user; tests cover ids from another activity and from
  another student in every web service.
* **One write at a time.** Every write runs under a lock per student and activity, so two tabs cannot create two
  attempts or spend the same item twice.
* **Bounded input.** The event log has an explicit size limit per call and per phase, and AI generation a limit per
  request.
* **AI output is untrusted.** Generated questions and information are validated and escaped, and questions wait for
  the teacher's approval.

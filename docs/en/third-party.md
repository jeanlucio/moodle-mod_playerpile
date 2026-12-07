# 🔎 Third-party Service Disclosure

PlayerPile works without any external service. Gameplay talks only to the Moodle site itself.

## Optional AI generation

The only features that reach an external service are the **optional** AI generators: of questions, on the *Manage
questions* page (capability `mod/playerpile:managequestions`), and of information, on the *Manage information* page
(capability `mod/playerpile:managecards`). They are offered only when an AI source is available.

* **What is sent:** a prompt made of the topic the teacher typed, the number of items requested (at most 10), the
  question type (for questions), the name of the interface language and fixed formatting instructions. No student
  data and no course content is included.
* **Where it goes:** through [local_aihub](https://github.com/jeanlucio/moodle-local_aihub) when it is installed and
  has a key configured, otherwise through Moodle's own `core_ai` subsystem, where the course or activity "Allow AI
  tools for this course" setting is honoured. The provider is whichever one the administrator configured, and its own terms and cost
  apply. Moodle's AI policy must be accepted before the first generation.
* **What happens to the answer:** it is treated as untrusted input, validated and escaped. Generated questions are saved
  as *pending* and are never drawn until the teacher approves them; information is saved only when the teacher picks
  it.
* **Without an AI source:** the generators are not offered; everything else keeps working.
* **In a course with the AI tools turned off:** when "Allow AI tools for this course" (or "Allow AI
  tools in this activity") is off (Moodle 5.1+), the generators are not offered and nothing is sent to
  any source, the AI Hub included.

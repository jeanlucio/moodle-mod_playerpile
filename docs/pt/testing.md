# 🧪 Testes Automatizados

O PlayerPile traz uma suíte PHPUnit que cobre o motor de regras e a re-simulação no servidor, os fluxos de questões e informações, as compras com o PlayerHUD, a nota e a conclusão, o isolamento entre atividades e estudantes, backup/restauração e privacidade. Todo push no CI roda a matriz completa (Moodle 4.5 → 5.3, PHP 8.1 → 8.4, PostgreSQL e MariaDB), com uma combinação sem o block_playerhud.

### PHPUnit — Testes de Unidade e Integração (`tests/`)

| Arquivo de teste | Casos | O que é coberto (descrição do próprio teste) |
|-----------|------:|-----------------|
| `ai_notice_test.php` | 1 | Todo formulário de geração por IA mostra o aviso de privacidade de IA e liga a ele os campos enviados à IA |
| `backup_restore_test.php` | 6 | Tests that backup and restore, and "Duplicate", carry the settings, the question bank, the information cards with their files and links, and the students' attempts with every id remapped (CA15). |
| `cross_instance_security_test.php` | 4 | Isolation between activities and between students, through the real entry points (SCOPE section 13). |
| `lib_grade_test.php` | 4 | Tests for the grade item, the grades sent at the end of a phase and their recompute when a setting changes. |
| `lib_instance_test.php` | 9 | Tests for creating, updating and deleting a playerpile instance through the real course APIs. |
| `lib_supports_test.php` | 2 | Tests for playerpile_supports() — no database access needed. |
| `mod_form_test.php` | 10 | Tests for mod_playerpile_mod_form: validation, the completion rule's names and clearing an unticked rule. |
| `upgrade_test.php` | 1 | Tests for the upgrade steps of mod_playerpile. |
| **Subtotal** | **37** | |

### PHPUnit — Testes de Conclusão (`tests/completion/`)

| Arquivo de teste | Casos | O que é coberto (descrição do próprio teste) |
|-----------|------:|-----------------|
| `custom_completion_test.php` | 2 | Tests for "win N phases": the rule's state, its description and the completion recorded at the end of a phase. |
| **Subtotal** | **2** | |

### PHPUnit — Testes de Eventos (`tests/event/`)

| Arquivo de teste | Casos | O que é coberto (descrição do próprio teste) |
|-----------|------:|-----------------|
| `events_test.php` | 1 | Tests that starting and finishing a phase are logged with the attempt, the student, the phase and the result. |
| `view_events_test.php` | 1 | Tests that viewing an activity and the list of activities are logged in the right context. |
| **Subtotal** | **2** | |

### PHPUnit — Testes dos Web Services (`tests/external/`)

| Arquivo de teste | Casos | O que é coberto (descrição do próprio teste) |
|-----------|------:|-----------------|
| `draw_question_test.php` | 1 | Tests for the draw_question and answer_question web services. |
| `finish_attempt_test.php` | 1 | Tests for the finish_attempt web service. |
| `generate_questions_test.php` | 2 | Tests for the mod_playerpile_generate_questions web service. |
| `hud_purchase_test.php` | 3 | Tests for the web services that offer and sell PlayerHUD resources during a phase. |
| `open_card_test.php` | 2 | Tests for the open_card web service. |
| `save_generated_cards_test.php` | 2 | Tests for generate_cards and save_generated_cards: who may call them, and what is saved (CA23). |
| `save_generated_questions_test.php` | 5 | Tests for the mod_playerpile_save_generated_questions web service. |
| `save_progress_test.php` | 1 | Tests for the save_progress web service. |
| `start_attempt_test.php` | 3 | Tests for the start_attempt web service (CA01). |
| **Subtotal** | **20** | |

### PHPUnit — Testes de Formulários (`tests/form/`)

| Arquivo de teste | Casos | O que é coberto (descrição do próprio teste) |
|-----------|------:|-----------------|
| `card_form_test.php` | 2 | Tests for the information form: its fields and the length and emptiness of the content. |
| `import_form_test.php` | 4 | Tests for the "Import from question bank" category picker. |
| `question_form_test.php` | 13 | Tests for the manual question entry/edit form. |
| **Subtotal** | **19** | |

### PHPUnit — Testes da Lógica de Negócio (`tests/local/`)

| Arquivo de teste | Casos | O que é coberto (descrição do próprio teste) |
|-----------|------:|-----------------|
| `ai_card_generator_test.php` | 3 | Tests for ai_card_generator: the prompt, the shaping of the AI's answer, and the HTML a kept card is stored as. |
| `ai_course_switch_test.php` | 2 | Testes de que, onde o curso desligou as ferramentas de IA, os geradores não são oferecidos e nem o AI Hub nem o core_ai recebem nada. |
| `ai_policy_test.php` | 4 | Tests for the AI usage policy check. |
| `ai_question_generator_test.php` | 23 | Tests for ai_question_generator — no database or network access needed. |
| `attempt_manager_test.php` | 10 | Tests for starting, resuming, checkpointing and finishing attempts (SCOPE sections 4.6 and 4.10, CA18). |
| `card_repository_test.php` | 6 | Tests for the information cards (SCOPE section 4.4, CA08, CA11). |
| `deal_generator_test.php` | 10 | Tests for the deal generator and its PRNG (SCOPE section 4.5, CA04, CA21). |
| `event_log_test.php` | 3 | Tests for the event log of an attempt (SCOPE section 4.10). |
| `grade_calculator_test.php` | 5 | Tests for grade_calculator: progress share, accuracy, level range and the date of the work behind the grade. |
| `hud_shop_test.php` | 10 | Tests for hud_shop and hud_service: the prize of a phase won, and the help, hint and defeat paid with an item (SCOPE section 4.13, CA24). |
| `intro_service_test.php` | 2 | Tests for intro_service and db/uninstall.php. |
| `layout_repository_test.php` | 3 | Tests for the campaign layouts (SCOPE section 4.6, CA10). |
| `level_range_test.php` | 2 | Tests for level_range: the range kept valid, its phases and the first phase not won yet. |
| `pile_rules_test.php` | 7 | Tests for the pile rules (SCOPE section 4.1, CA02, CA03). |
| `question_bank_sync_test.php` | 24 | Tests for question_bank_sync. |
| `question_editor_files_test.php` | 3 | Tests for question_editor_files. |
| `question_list_service_test.php` | 7 | Tests for question_list_service. |
| `question_service_test.php` | 7 | Tests for the questions of a phase (SCOPE sections 4.2 and 4.3, CA05, CA06, CA07, CA11). |
| `questions_repository_test.php` | 33 | Tests for questions_repository. |
| `replay_test.php` | 12 | Tests for the server-side replay (SCOPE sections 4.2 and 4.10, CA03, CA06, CA07, CA11). |
| `report_service_test.php` | 3 | Tests for report_service: each student's progress, attempts, answers, helps and information opened (CA20). |
| **Subtotal** | **179** | |

### PHPUnit — Testes de Privacidade (`tests/privacy/`)

| Arquivo de teste | Casos | O que é coberto (descrição do próprio teste) |
|-----------|------:|-----------------|
| `provider_test.php` | 6 | Tests for the Privacy API provider (CA16). |
| **Subtotal** | **6** | |

| **Total Geral** | **265** |

```bash
vendor/bin/phpunit --testsuite mod_playerpile_testsuite
```

**Cobertura** (`moodle-coverage`, PHPUnit + Xdebug): **94.1%** das linhas de lógica do plugin.

## Behat — Testes de Aceitação

| Arquivo de feature | Cenários |
|--------------|----------:|
| `mod_playerpile_gameplay.feature` | 2 |
| `mod_playerpile_teacher.feature` | 2 |
| **Subtotal** | **4** |

```bash
php admin/tool/behat/cli/init.php
vendor/bin/behat --tags=@mod_playerpile --profile=chrome
```

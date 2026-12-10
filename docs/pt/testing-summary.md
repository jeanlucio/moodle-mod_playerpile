# 🧪 Testes Automatizados

O PlayerPile traz uma suíte PHPUnit que cobre o motor de regras e a re-simulação no servidor, os fluxos de questões e informações, as compras com o PlayerHUD, a nota e a conclusão, o isolamento entre atividades e estudantes, backup/restauração e privacidade. Todo push no CI roda a matriz completa (Moodle 4.5 → 5.3, PHP 8.1 → 8.4, PostgreSQL e MariaDB), com uma combinação sem o block_playerhud.

### PHPUnit — Testes de Unidade e Integração (`tests/`)

| Arquivo de teste | Casos |
|-----------|------:|
| `ai_notice_test.php` | 1 |
| `backup_restore_test.php` | 6 |
| `cross_instance_security_test.php` | 4 |
| `lib_grade_test.php` | 4 |
| `lib_instance_test.php` | 9 |
| `lib_supports_test.php` | 2 |
| `mod_form_test.php` | 10 |
| `upgrade_test.php` | 1 |
| **Subtotal** | **37** |

### PHPUnit — Testes de Conclusão (`tests/completion/`)

| Arquivo de teste | Casos |
|-----------|------:|
| `custom_completion_test.php` | 2 |
| **Subtotal** | **2** |

### PHPUnit — Testes de Eventos (`tests/event/`)

| Arquivo de teste | Casos |
|-----------|------:|
| `events_test.php` | 1 |
| `view_events_test.php` | 1 |
| **Subtotal** | **2** |

### PHPUnit — Testes dos Web Services (`tests/external/`)

| Arquivo de teste | Casos |
|-----------|------:|
| `draw_question_test.php` | 1 |
| `finish_attempt_test.php` | 1 |
| `generate_questions_test.php` | 2 |
| `hud_purchase_test.php` | 3 |
| `open_card_test.php` | 2 |
| `save_generated_cards_test.php` | 2 |
| `save_generated_questions_test.php` | 5 |
| `save_progress_test.php` | 1 |
| `start_attempt_test.php` | 3 |
| **Subtotal** | **20** |

### PHPUnit — Testes de Formulários (`tests/form/`)

| Arquivo de teste | Casos |
|-----------|------:|
| `card_form_test.php` | 2 |
| `import_form_test.php` | 4 |
| `question_form_test.php` | 13 |
| **Subtotal** | **19** |

### PHPUnit — Testes da Lógica de Negócio (`tests/local/`)

| Arquivo de teste | Casos |
|-----------|------:|
| `ai_card_generator_test.php` | 3 |
| `ai_course_switch_test.php` | 2 | Testes de que, onde o curso desligou as ferramentas de IA, os geradores não são oferecidos e nem o AI Hub nem o core_ai recebem nada. |
| `ai_policy_test.php` | 4 |
| `ai_question_generator_test.php` | 23 |
| `attempt_manager_test.php` | 10 |
| `card_repository_test.php` | 6 |
| `deal_generator_test.php` | 10 |
| `event_log_test.php` | 3 |
| `grade_calculator_test.php` | 5 |
| `hud_shop_test.php` | 10 |
| `intro_service_test.php` | 2 |
| `layout_repository_test.php` | 3 |
| `level_range_test.php` | 2 |
| `pile_rules_test.php` | 7 |
| `question_bank_sync_test.php` | 24 |
| `question_editor_files_test.php` | 3 |
| `question_list_service_test.php` | 7 |
| `question_service_test.php` | 7 |
| `questions_repository_test.php` | 33 |
| `replay_test.php` | 12 |
| `report_service_test.php` | 3 |
| **Subtotal** | **179** |

### PHPUnit — Testes de Privacidade (`tests/privacy/`)

| Arquivo de teste | Casos |
|-----------|------:|
| `provider_test.php` | 6 |
| **Subtotal** | **6** |

| **Total Geral** | **265** |

```bash
vendor/bin/phpunit --testsuite mod_playerpile_testsuite
```

**Cobertura** (`moodle-coverage`, PHPUnit + Xdebug): **94.1%** das linhas de lógica do plugin.

[Detalhamento completo, teste por teste →]({{ '/testing-pt.html' | relative_url }})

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

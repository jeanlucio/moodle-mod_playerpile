# 🧪 Automated Tests

PlayerPile ships with a PHPUnit suite covering the rules engine and its server-side replay, the question and information flows, the PlayerHUD purchases, the grade and completion, isolation between activities and students, backup/restore and privacy. Every CI push runs the full matrix (Moodle 4.5 → 5.3, PHP 8.1 → 8.4, PostgreSQL & MariaDB), with one leg without block_playerhud.

### PHPUnit — Unit & Integration Tests (`tests/`)

| Test file | Cases |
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

### PHPUnit — Completion Tests (`tests/completion/`)

| Test file | Cases |
|-----------|------:|
| `custom_completion_test.php` | 2 |
| **Subtotal** | **2** |

### PHPUnit — Event Tests (`tests/event/`)

| Test file | Cases |
|-----------|------:|
| `events_test.php` | 1 |
| `view_events_test.php` | 1 |
| **Subtotal** | **2** |

### PHPUnit — Web Services Tests (`tests/external/`)

| Test file | Cases |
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

### PHPUnit — Form Tests (`tests/form/`)

| Test file | Cases |
|-----------|------:|
| `card_form_test.php` | 2 |
| `import_form_test.php` | 4 |
| `question_form_test.php` | 13 |
| **Subtotal** | **19** |

### PHPUnit — Business-Logic Tests (`tests/local/`)

| Test file | Cases |
|-----------|------:|
| `ai_card_generator_test.php` | 3 |
| `ai_course_switch_test.php` | 2 | Tests that where the course turned the AI tools off, the generators are not offered and neither the AI Hub nor core_ai receives anything. |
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

### PHPUnit — Privacy Tests (`tests/privacy/`)

| Test file | Cases |
|-----------|------:|
| `provider_test.php` | 6 |
| **Subtotal** | **6** |

| **Grand Total** | **265** |

```bash
vendor/bin/phpunit --testsuite mod_playerpile_testsuite
```

**Coverage** (`moodle-coverage`, PHPUnit + Xdebug): **94.1%** of the plugin's logic lines.

[Full test-by-test breakdown →]({{ '/testing.html' | relative_url }})

## Behat — Acceptance Tests

| Feature file | Scenarios |
|--------------|----------:|
| `mod_playerpile_gameplay.feature` | 2 |
| `mod_playerpile_teacher.feature` | 2 |
| **Subtotal** | **4** |

```bash
php admin/tool/behat/cli/init.php
vendor/bin/behat --tags=@mod_playerpile --profile=chrome
```

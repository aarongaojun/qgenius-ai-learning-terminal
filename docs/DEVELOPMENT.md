# Development

## Structure

- `qgenius-ai-learning-terminal.php` plugin bootstrap
- `includes/class-qailt-installer.php` database tables and seed profiles
- `includes/class-qailt-repository.php` terminal and log storage
- `includes/class-qailt-ai-client.php` provider calls and response normalization
- `includes/class-qailt-rest.php` REST endpoint and rate limits
- `includes/class-qailt-shortcode.php` frontend shortcodes
- `includes/class-qailt-admin.php` WordPress admin screens
- `public/` frontend assets
- `admin/` admin assets
- `profiles/` shareable terminal profiles and JSON schema

## REST API

Endpoint:

```text
POST /wp-json/ai-learning-terminal/v1/simulate
```

Request:

```json
{
  "terminal_id": "python_beginner",
  "action": "simulate_run",
  "user_input": "print(\"Hello AI\")",
  "lesson_id": "lesson_001",
  "exercise_id": "exercise_001"
}
```

Supported actions:

- `simulate_run`
- `debug`
- `explain`
- `hint`
- `next_challenge`
- `check_completion`

The action must also be enabled in the Terminal Profile.

## Provider Extension

Provider dispatch currently lives in `QAILT_AI_Client::simulate()`. A new
provider should:

1. Add settings fields if needed.
2. Add a switch branch in `simulate()`.
3. Return normalized data using `normalize_json()`.
4. Avoid exposing credentials to frontend scripts.

## Profile Authoring

Use `profiles/profile.schema.json` as the profile contract. A profile should
include:

- Stable `terminal_id`
- Human-readable `name`
- Terminal `type`
- `system_prompt`
- `settings.enabled_actions`
- Learning context fields when the profile is exercise-oriented

## Checks

Run:

```sh
sh scripts/validate.sh
```

The script checks PHP syntax, JSON syntax and frontend JavaScript syntax when
Node is available.

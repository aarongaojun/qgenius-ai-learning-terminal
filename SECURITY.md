# Security

AI Learning Terminal does not execute user code. It sends user input to a
configured AI provider and asks the model to simulate likely behavior for
learning purposes.

## Security Boundaries

- User code, commands and prompts are not executed by the plugin.
- AI responses are rendered as text, not trusted HTML.
- API keys are used only on the WordPress backend.
- REST requests are rate limited by IP and daily identity limits.
- Logged-in REST requests require a WordPress REST nonce.

## Sensitive Inputs

Students should not paste secrets, credentials, private keys, personal data or
production system commands into the terminal. Site owners can use Stats-only or
No logging mode from plugin settings to reduce stored data.

## API Keys

For production sites, prefer defining API keys in `wp-config.php` constants:

```php
define('QAILT_OPENAI_API_KEY', '...');
define('QAILT_DEEPSEEK_API_KEY', '...');
```

Constants override database-stored options.

## Reporting Issues

Report security issues privately to the site owner or repository maintainer. Do
not publish exploit details before a fix is available.

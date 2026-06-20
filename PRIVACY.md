# Privacy

AI Learning Terminal can store practice logs depending on the configured log
mode.

## Data That May Be Stored

When Full logs are enabled, the plugin may store:

- WordPress user ID, if logged in
- Terminal ID
- Lesson ID and exercise ID from shortcode attributes
- Action name
- User input
- AI response
- Model name
- Token usage when the provider returns it
- Latency
- Hashed IP address
- Created timestamp

When Stats only is enabled, user input and AI response bodies are not stored.
When Do not log is enabled, no practice log row is stored.

## External Providers

The plugin sends terminal input and profile context to the selected AI provider.
Site owners are responsible for choosing providers and documenting their own
data processing policies.

## Retention

Logs are pruned by the configured retention period using WordPress Cron. Site
owners can also manually prune logs from the Logs page.

Logged-in learners can clear their own practice history when the history
shortcode is rendered with `allow_clear="true"`.

## User Guidance

Learners should avoid submitting secrets, credentials, private data or sensitive
personal information.

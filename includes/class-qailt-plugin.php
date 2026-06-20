<?php
if (!defined('ABSPATH')) exit;

class QAILT_Plugin {
    public static function init() {
        add_action('init', ['QAILT_Shortcode', 'register']);
        add_action('rest_api_init', ['QAILT_REST', 'register_routes']);
        add_action('qailt_daily_prune_logs', [__CLASS__, 'prune_logs']);
        if (!wp_next_scheduled('qailt_daily_prune_logs')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'qailt_daily_prune_logs');
        }
        add_action('admin_post_qailt_clear_my_history', [__CLASS__, 'clear_my_history']);
        if (is_admin()) {
            QAILT_Admin::init();
        }
    }

    public static function default_settings() {
        return [
            'openai_api_key' => '',
            'anthropic_api_key' => '',
            'deepseek_api_key' => '',
            'openrouter_api_key' => '',
            'custom_api_key' => '',
            'custom_api_endpoint' => '',
            'ollama_endpoint' => 'http://127.0.0.1:11434',
            'default_provider' => 'openai',
            'default_model' => 'gpt-4.1-mini',
            'default_temperature' => 0.2,
            'default_max_tokens' => 1200,
            'timeout' => 30,
            'allow_guests' => 1,
            'login_url' => function_exists('wp_login_url') ? wp_login_url() : '',
            'register_url' => function_exists('wp_registration_url') ? wp_registration_url() : '',
            'guest_daily_limit' => 30,
            'user_daily_limit' => 100,
            'ip_minute_limit' => 10,
            'max_input_chars' => 8000,
            'save_user_input' => 1,
            'save_ai_response' => 1,
            'log_mode' => 'full',
            'log_retention_days' => 30,
            'privacy_notice' => 1,
        ];
    }

    public static function settings() {
        $saved = get_option('qailt_settings', []);
        $settings = wp_parse_args(is_array($saved) ? $saved : [], self::default_settings());
        $constant_map = [
            'openai_api_key' => 'QAILT_OPENAI_API_KEY',
            'anthropic_api_key' => 'QAILT_ANTHROPIC_API_KEY',
            'deepseek_api_key' => 'QAILT_DEEPSEEK_API_KEY',
            'openrouter_api_key' => 'QAILT_OPENROUTER_API_KEY',
            'custom_api_key' => 'QAILT_CUSTOM_API_KEY',
            'custom_api_endpoint' => 'QAILT_CUSTOM_API_ENDPOINT',
            'ollama_endpoint' => 'QAILT_OLLAMA_ENDPOINT',
        ];
        foreach ($constant_map as $key => $constant) {
            if (defined($constant) && constant($constant) !== '') {
                $settings[$key] = constant($constant);
            }
        }
        return $settings;
    }

    public static function update_settings($settings) {
        update_option('qailt_settings', wp_parse_args($settings, self::default_settings()), false);
    }

    public static function prune_logs() {
        $settings = self::settings();
        $repo = new QAILT_Repository();
        $repo->prune_logs((int) $settings['log_retention_days']);
    }

    public static function clear_my_history() {
        if (!is_user_logged_in()) {
            wp_die('Please log in first.');
        }
        check_admin_referer('qailt_clear_my_history');
        $terminal_id = sanitize_text_field($_POST['terminal_id'] ?? '');
        $redirect_to = esc_url_raw($_POST['redirect_to'] ?? wp_get_referer());
        $repo = new QAILT_Repository();
        $repo->delete_user_logs(get_current_user_id(), $terminal_id);
        wp_safe_redirect($redirect_to ?: home_url('/'));
        exit;
    }

    public static function output_schema() {
        return [
            'mode' => 'simulated_execution',
            'is_likely_runnable' => 'boolean',
            'confidence' => 'high|medium|low',
            'simulated_stdout' => 'string',
            'simulated_stderr' => 'string',
            'summary' => 'string',
            'step_by_step_explanation' => 'array of strings',
            'learning_feedback' => 'string',
            'hint' => 'string',
            'corrected_example' => 'string',
            'next_challenge' => 'string',
            'safety_note' => 'string',
        ];
    }
}
